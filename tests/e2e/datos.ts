import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const CARPETA = path.dirname(fileURLToPath(import.meta.url));

export type RolE2e =
    'admin' | 'profesional' | 'profesional2' | 'administrativo';

export type DatosE2e = {
    password: string;
    usuarios: Record<RolE2e, { id: number; email: string; nombre: string }>;
    legajo: { id: number; numero: string };
};

export const CARPETA_AUTH = path.join(CARPETA, '.auth');
export const ARCHIVO_DATOS = path.join(CARPETA_AUTH, 'datos.json');

export const sesion = (rol: RolE2e): string =>
    path.join(CARPETA_AUTH, `${rol}.json`);

/** Corre el comando de datos E2E de Laravel. Solo funciona en el entorno local. */
export function artisanDatosE2e(limpiar = false): string {
    return execFileSync(
        'php',
        ['artisan', 'qa:datos-e2e', ...(limpiar ? ['--limpiar'] : [])],
        { cwd: path.join(CARPETA, '..', '..'), encoding: 'utf8' },
    );
}

export function datosE2e(): DatosE2e {
    if (!existsSync(ARCHIVO_DATOS)) {
        throw new Error(
            'Faltan los datos E2E: corré las pruebas con npm run test:e2e.',
        );
    }

    return JSON.parse(readFileSync(ARCHIVO_DATOS, 'utf8')) as DatosE2e;
}
