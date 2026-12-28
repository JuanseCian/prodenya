import { expect, test } from '@playwright/test';

import { sesion } from '../datos';

/**
 * Panel «Distribución territorial» del resumen: mapa por barrio (si los barrios tienen
 * coordenadas) y rankings por barrio y por zona.
 */
test.describe('Estadísticas territoriales', () => {
    test.use({ storageState: sesion('admin') });

    test('muestra el mapa por barrio y el ranking por zona sin errores', async ({
        page,
    }, testInfo) => {
        const errores: string[] = [];
        page.on('pageerror', (error) => errores.push(error.message));

        const respuesta = await page.goto('/estadisticas?preset=anio_actual');
        expect(respuesta?.status()).toBe(200);

        const vistas = page.getByRole('tablist', { name: 'Vista territorial' });
        const pestanaMapa = vistas.getByRole('tab', { name: 'Mapa' });

        if (await pestanaMapa.isVisible()) {
            await pestanaMapa.click();
            await expect(
                page.getByRole('radiogroup', { name: 'Medir por' }),
            ).toBeVisible();

            if (process.env.CAPTURA_MAPA) {
                await page
                    .getByRole('img', { name: /Mapa de San Nicolás/ })
                    .locator('..')
                    .locator('..')
                    .screenshot({
                        path: `${process.env.CAPTURA_MAPA}/${testInfo.project.name}.png`,
                    });
            }

            await page.getByRole('radio', { name: 'Intervenciones' }).click();
            await expect(
                page.getByRole('radio', {
                    name: 'Intervenciones',
                    checked: true,
                }),
            ).toBeVisible();
        }

        await vistas.getByRole('tab', { name: 'Zonas' }).click();
        await expect(
            vistas.getByRole('tab', { name: 'Zonas', selected: true }),
        ).toBeVisible();
        await expect(page.getByText('Legajos por zona')).toBeVisible();

        expect(errores).toEqual([]);
    });
});
