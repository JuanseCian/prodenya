import { mkdirSync, writeFileSync } from 'node:fs';

import { chromium } from '@playwright/test';
import type { Browser, FullConfig } from '@playwright/test';

import { ARCHIVO_DATOS, CARPETA_AUTH, artisanDatosE2e, sesion } from './datos';
import type { DatosE2e, RolE2e } from './datos';

/**
 * Crea los datos ficticios (usuarios @e2e.prodenya.test y un legajo con DNI 99…)
 * e inicia sesión una vez por rol, guardando la sesión para las pruebas.
 */
export default async function globalSetup(config: FullConfig): Promise<void> {
    const baseURL = config.projects[0]?.use.baseURL ?? 'https://prodenya.test';
    const salida = artisanDatosE2e();
    const datos = JSON.parse(
        salida.trim().split('\n').pop() ?? '{}',
    ) as DatosE2e;

    mkdirSync(CARPETA_AUTH, { recursive: true });
    writeFileSync(ARCHIVO_DATOS, JSON.stringify(datos));

    const browser = await chromium.launch();

    try {
        await iniciarSesiones(browser, baseURL, datos);
    } catch (error) {
        // Si no se pudo iniciar sesión, no deja datos ficticios en la base local.
        artisanDatosE2e(true);

        throw error;
    } finally {
        await browser.close();
    }
}

async function iniciarSesiones(
    browser: Browser,
    baseURL: string,
    datos: DatosE2e,
): Promise<void> {
    for (const rol of Object.keys(datos.usuarios) as RolE2e[]) {
        const contexto = await browser.newContext({
            baseURL,
            ignoreHTTPSErrors: true,
        });
        const page = await contexto.newPage();
        await page.goto('/login');
        await page.locator('#login-email').fill(datos.usuarios[rol].email);
        await page.locator('#login-password').fill(datos.password);

        try {
            await Promise.all([
                page.waitForURL((url) => !url.pathname.startsWith('/login'), {
                    timeout: 20_000,
                }),
                page
                    .locator('#login-password')
                    .locator('xpath=ancestor::form')
                    .locator('button[type=submit]')
                    .click(),
            ]);
        } catch (error) {
            const aviso = await page
                .locator('[role=alert], .invalid-feedback, .text-danger')
                .allInnerTexts()
                .catch(() => []);

            throw new Error(
                `No se pudo iniciar sesión como ${rol} (${page.url()}): ${aviso.join(' · ') || String(error)}`,
            );
        }

        await contexto.storageState({ path: sesion(rol) });
        await contexto.close();
    }
}
