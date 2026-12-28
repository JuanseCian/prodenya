import { expect, test } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

import { sesion } from '../datos';

/**
 * Recorrido completo de un legajo ficticio: alta, intervención, red familiar, derivación
 * con rechazo, cierre con una derivación pendiente (solo lectura) y reapertura.
 *
 * Cada proyecto (escritorio y mobile) crea su propio legajo, con un DNI inventado que empieza
 * con 99, así no se pisan al correr en paralelo. `qa:datos-e2e --limpiar` lo borra al final.
 * Las pruebas comparten ese legajo, así que corren en orden.
 */
test.describe.configure({ mode: 'serial' });

let legajoId = 0;

const dniFicticio = (): string =>
    `99${String(Math.floor(Math.random() * 1_000_000)).padStart(6, '0')}`;

/** Las consultas de alta a Entramados y Género no salen del navegador: responden "sin datos". */
async function simularConsultasExternas(page: Page): Promise<void> {
    await page.route('**/legajos/create/entramados**', (route) =>
        route.fulfill({ json: { estado: 'sin_legajo' } }),
    );
    await page.route('**/legajos/create/genero**', (route) =>
        route.fulfill({ json: { estado: 'sin_registro', persona: null } }),
    );
}

async function elegirOpcion(select: Locator, texto: RegExp): Promise<void> {
    await expect(
        select.locator('option', { hasText: texto }).first(),
    ).toBeAttached();
    const valor = await select
        .locator('option', { hasText: texto })
        .first()
        .getAttribute('value');
    await select.selectOption(valor ?? '');
}

/** Dibuja un trazo en el lienzo de firma, como con el mouse o el dedo. */
async function dibujarFirma(page: Page, lienzo: Locator): Promise<void> {
    await lienzo.scrollIntoViewIfNeeded();
    const caja = await lienzo.boundingBox();

    if (!caja) {
        throw new Error('No se encontró el lienzo de firma.');
    }

    await page.mouse.move(
        caja.x + caja.width * 0.2,
        caja.y + caja.height * 0.6,
    );
    await page.mouse.down();
    await page.mouse.move(
        caja.x + caja.width * 0.4,
        caja.y + caja.height * 0.3,
        { steps: 8 },
    );
    await page.mouse.move(
        caja.x + caja.width * 0.7,
        caja.y + caja.height * 0.7,
        { steps: 8 },
    );
    await page.mouse.up();
}

/** Las secciones del legajo son paneles: solo el activo es visible y accesible. */
async function irASeccion(page: Page, nombre: string): Promise<void> {
    await page
        .getByRole('navigation', { name: 'Secciones del legajo' })
        .getByRole('button', { name: nombre, exact: true })
        .click();
}

async function abrirMenuMas(page: Page): Promise<void> {
    await page.getByRole('button', { name: 'Más', exact: true }).click();
}

async function abrirDerivaciones(page: Page): Promise<Locator> {
    await page
        .getByRole('button', { name: /^(Derivar|Ver derivaciones)/ })
        .first()
        .click();
    const dialogo = page.getByRole('dialog', {
        name: 'Derivaciones y responsables',
    });
    await expect(dialogo).toBeVisible();

    return dialogo;
}

async function derivarAProfesional2(page: Page, motivo: string): Promise<void> {
    await page.goto(`/legajos/${legajoId}`);
    const dialogo = await abrirDerivaciones(page);
    const pestanaNueva = dialogo.getByRole('tab', { name: 'Nueva derivación' });

    if (await pestanaNueva.isVisible()) {
        await pestanaNueva.click();
    }

    await elegirOpcion(dialogo.getByLabel('Destinatario'), /E2E Profesional2/);
    await dialogo.getByLabel('Motivo').fill(motivo);
    await dialogo.getByRole('button', { name: 'Enviar derivación' }).click();
    await expect(dialogo.getByText(motivo).first()).toBeVisible();
}

test.describe('Flujo del legajo como admin', () => {
    test.use({ storageState: sesion('admin') });

    test('crea un legajo y llega a su página', async ({ page }) => {
        await simularConsultasExternas(page);
        await page.goto('/legajos/create');

        await page.locator('#nombre').fill('Flujo');
        await page.locator('#apellido').fill('Prueba E2E');
        await page.locator('#dni').fill(dniFicticio());
        await page.locator('#fecha_nacimiento').fill('2015-03-10');
        await page.locator('#genero').selectOption('F');
        await elegirOpcion(page.locator('#provincia_id'), /^Buenos Aires$/);
        await expect(
            page.locator('#localidad_id option').nth(1),
        ).toBeAttached();
        await page.locator('#localidad_id').selectOption({ index: 1 });

        await page
            .getByRole('combobox', { name: 'Buscar problemática' })
            .click();
        await page
            .getByRole('listbox', { name: 'Opciones de problemática' })
            .getByRole('option')
            .first()
            .click();
        const sub = page.getByRole('combobox', {
            name: /^Buscar subproblemática de/,
        });

        if (await sub.isVisible()) {
            await sub.click();
            await page
                .getByRole('listbox', { name: /^Opciones de subproblemática/ })
                .getByRole('option')
                .first()
                .click();
        }

        await page.locator('#legajo_nivel_riesgo').selectOption('Bajo');
        await page.locator('#legajo_origen_derivacion').fill('Escuela E2E');
        // Regresión: al completar la última sección, la etiqueta oculta "(completa)" del
        // panel de progreso ensanchaba la página en el celular y tapaba el botón.
        const anchoPantalla = page.viewportSize()?.width ?? 0;
        expect(await page.evaluate(() => window.innerWidth)).toBe(
            anchoPantalla,
        );

        await page.getByRole('button', { name: 'Crear legajo' }).click();

        const responsable = page.getByRole('dialog', {
            name: 'Vincular responsable',
        });

        await Promise.race([
            responsable.waitFor({ state: 'visible' }),
            page.waitForURL(/\/legajos\/\d+$/),
        ]);

        if (await responsable.isVisible()) {
            await elegirOpcion(
                responsable.locator('#legajo_profesional_id'),
                /^E2E Profesional ·/,
            );
            await responsable
                .getByRole('button', { name: 'Vincular y crear' })
                .click();
        }

        await page.waitForURL(/\/legajos\/\d+$/);
        legajoId = Number(new URL(page.url()).pathname.split('/').pop());
        expect(legajoId).toBeGreaterThan(0);
        await expect(
            page.getByRole('heading', { level: 1, name: /Prueba E2E/ }),
        ).toBeVisible();
    });

    test('registra una intervención', async ({ page }) => {
        await page.goto(`/legajos/${legajoId}/intervenciones/create`);

        await elegirOpcion(page.locator('#tipo_intervencion_id'), /^Mail$/);
        await elegirOpcion(
            page.locator('#profesional_id'),
            /^E2E Profesional\b(?!2)/,
        );
        await page.locator('#detalle').fill('Intervención de prueba E2E.');
        await page.locator('#firma_nombre').fill('E2E Admin');
        await page.locator('#firma_aclaracion').fill('Prueba E2E');
        await dibujarFirma(
            page,
            page
                .getByRole('img', { name: 'Dibujar firma' })
                .or(page.locator('canvas[aria-label="Dibujar firma"]'))
                .first(),
        );
        await expect(
            page.getByText('Firma dibujada lista para guardar.').first(),
        ).toBeVisible();
        await page
            .getByRole('button', { name: 'Registrar intervención' })
            .click();

        await page.waitForURL(new RegExp(`/legajos/${legajoId}$`));
        await expect(
            page.getByText('Intervención registrada correctamente.'),
        ).toBeVisible();
        await irASeccion(page, 'Intervenciones');
        await expect(
            page.getByText(/Historial de intervenciones\s*\(1\)/),
        ).toBeVisible();
    });

    test('agrega un familiar externo y lo desvincula', async ({ page }) => {
        await page.goto(`/legajos/${legajoId}`);
        await irASeccion(page, 'Red familiar');

        await page
            .getByRole('button', { name: 'Agregar familiar' })
            .first()
            .click();
        const dialogo = page.getByRole('dialog', { name: 'Agregar familiar' });
        await dialogo.getByRole('button', { name: /^Madre$/i }).click();
        await dialogo.getByRole('tab', { name: 'Registrar externo' }).click();
        await dialogo.locator('#familiar-nuevo-apellido').fill('Familiar E2E');
        await dialogo.locator('#familiar-nuevo-nombre').fill('Ana');
        await dialogo.locator('#familiar-nuevo-dni').fill(dniFicticio());
        await dialogo
            .getByRole('button', { name: 'Registrar y vincular' })
            .click();
        await expect(dialogo).toBeHidden();

        const desvincular = page.getByRole('button', {
            name: /^Desvincular a .*Familiar E2E/,
        });
        await expect(desvincular).toBeVisible();

        page.once('dialog', (aviso) => aviso.accept());
        await desvincular.click();
        await expect(desvincular).toBeHidden();
    });

    test('deriva el legajo a otro profesional', async ({ page }) => {
        await derivarAProfesional2(page, 'Derivación E2E a rechazar');
    });
});

test.describe('El destinatario rechaza con motivo', () => {
    test.use({ storageState: sesion('profesional2') });

    test('rechaza la derivación', async ({ page }) => {
        await page.goto(`/legajos/${legajoId}`);
        const dialogo = await abrirDerivaciones(page);

        await dialogo
            .getByRole('button', { name: 'Rechazar', exact: true })
            .click();
        await dialogo.getByRole('radio').first().check();
        await dialogo
            .getByRole('button', { name: 'Confirmar rechazo' })
            .click();
        await expect(dialogo.getByText(/Rechazada/i).first()).toBeVisible();
    });
});

test.describe('Cierre con pendientes', () => {
    test.use({ storageState: sesion('admin') });

    test('avisa lo pendiente, cancela la derivación y queda en solo lectura', async ({
        page,
    }) => {
        await derivarAProfesional2(page, 'Derivación E2E pendiente');
        await page.goto(`/legajos/${legajoId}`);

        await abrirMenuMas(page);
        await page.getByRole('menuitem', { name: 'Cerrar legajo' }).click();
        const dialogo = page.getByRole('dialog');
        await expect(dialogo.getByText('Sigue pendiente')).toBeVisible();
        await expect(
            dialogo.getByText('1 derivación sin responder'),
        ).toBeVisible();
        await dialogo.locator('#motivo-cierre').fill('Cierre de prueba E2E.');
        await dialogo.getByRole('button', { name: 'Cerrar igual' }).click();

        await expect(page.getByText(/Legajo cerrado el/)).toBeVisible();
        await expect(page.getByText('· Solo lectura')).toBeVisible();
        await expect(
            page.getByRole('button', { name: 'Editar legajo' }),
        ).toHaveCount(0);

        await irASeccion(page, 'Intervenciones');
        await expect(
            page.getByText(/Historial de intervenciones\s*\(1\)/),
        ).toBeVisible();
        await expect(
            page.getByRole('link', { name: 'Registrar intervención' }),
        ).toHaveCount(0);

        await irASeccion(page, 'Red familiar');
        await expect(
            page.getByRole('button', { name: 'Agregar familiar' }),
        ).toHaveCount(0);
    });
});

test.describe('Un profesional no puede reabrir', () => {
    test.use({ storageState: sesion('profesional') });

    test('no ve Reabrir y el servidor responde 403', async ({ page }) => {
        await page.goto(`/legajos/${legajoId}`);
        await expect(page.getByText(/Legajo cerrado el/)).toBeVisible();
        await expect(page.getByRole('button', { name: 'Reabrir' })).toHaveCount(
            0,
        );

        const estado = await page.evaluate(async (id) => {
            const xsrf = document.cookie
                .split('; ')
                .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
                ?.split('=')[1];
            const respuesta = await fetch(`/legajos/${id}/reabrir`, {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(xsrf ?? ''),
                },
            });

            return respuesta.status;
        }, legajoId);

        expect(estado).toBe(403);
    });
});

test.describe('Reapertura', () => {
    test.use({ storageState: sesion('admin') });

    test('el admin reabre el legajo y vuelven las acciones', async ({
        page,
    }) => {
        await page.goto(`/legajos/${legajoId}`);

        page.once('dialog', (aviso) => aviso.accept());
        await page.getByRole('button', { name: 'Reabrir' }).click();

        await expect(page.getByText(/Legajo cerrado el/)).toBeHidden();
        await expect(
            page.getByRole('button', { name: 'Editar legajo' }),
        ).toBeVisible();
        await irASeccion(page, 'Intervenciones');
        await expect(
            page.getByRole('link', { name: 'Registrar intervención' }),
        ).toBeVisible();
    });
});
