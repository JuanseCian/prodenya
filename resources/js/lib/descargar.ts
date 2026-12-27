import { cargaGlobal } from '@/lib/carga-global';

function nombreDesdeCabecera(cabecera: string | null): string | null {
    if (!cabecera) {
        return null;
    }

    const codificado = /filename\*\s*=\s*(?:UTF-8'')?([^;]+)/i.exec(cabecera);

    if (codificado) {
        try {
            return decodeURIComponent(
                codificado[1].trim().replace(/^"|"$/g, ''),
            );
        } catch {
            // Sigue con el nombre simple.
        }
    }

    const simple = /filename\s*=\s*"?([^";]+)"?/i.exec(cabecera);

    return simple ? simple[1].trim() : null;
}

/**
 * Descarga un archivo mostrando la línea de carga del borde superior. Si la respuesta no es un
 * archivo (por ejemplo, una redirección con un aviso del servidor), navega a la URL de forma normal.
 */
export async function descargarConProgreso(url: string): Promise<void> {
    cargaGlobal.iniciar();

    try {
        const respuesta = await fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
        const disposicion = respuesta.headers.get('Content-Disposition');
        const tipo = respuesta.headers.get('Content-Type') ?? '';

        if (
            !respuesta.ok ||
            respuesta.redirected ||
            (!disposicion && tipo.includes('text/html'))
        ) {
            window.location.assign(url);

            return;
        }

        const total = Number(respuesta.headers.get('Content-Length')) || 0;
        let datos: Blob;

        if (respuesta.body && total > 0) {
            const lector = respuesta.body.getReader();
            const partes: Uint8Array[] = [];
            let recibidos = 0;

            for (;;) {
                const { done, value } = await lector.read();

                if (done) {
                    break;
                }

                partes.push(value);
                recibidos += value.length;
                cargaGlobal.progreso((recibidos / total) * 100);
            }

            datos = new Blob(partes as BlobPart[], { type: tipo });
        } else {
            datos = await respuesta.blob();
        }

        const direccion = URL.createObjectURL(datos);
        const enlace = document.createElement('a');
        enlace.href = direccion;
        enlace.download =
            nombreDesdeCabecera(disposicion) ??
            decodeURIComponent(
                new URL(url, window.location.origin).pathname
                    .split('/')
                    .pop() ?? 'documento',
            );
        document.body.appendChild(enlace);
        enlace.click();
        enlace.remove();
        window.setTimeout(() => URL.revokeObjectURL(direccion), 1000);
    } catch {
        window.location.assign(url);
    } finally {
        cargaGlobal.terminar();
    }
}
