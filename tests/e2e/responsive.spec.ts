import { expect, test } from '@playwright/test';

import { sesion } from './datos';

/**
 * En tablet (768px), la tabla con scroll propio de los listados (min-w-[960px]
 * dentro de un contenedor overflow-x-auto) arrastraba un desborde horizontal a toda
 * la página: un gesto de scroll horizontal (rueda, trackpad, swipe) corría el
 * contenido 127px y dejaba recortados el logo y el título a la izquierda, con el
 * menú lateral (position: fixed) superpuesto. El arreglo fija `overflow-x: hidden`
 * en `<html>` (resources/views/layouts/frontend.blade.php) para que la página en sí
 * nunca se desplace horizontalmente; el scroll de la tabla sigue funcionando dentro
 * de su propio contenedor.
 */
test.describe('Responsive: la página no se desplaza horizontalmente', () => {
    test.use({ storageState: sesion('admin') });

    for (const ruta of ['/legajos', '/personas']) {
        test(`${ruta} no se corre con un gesto de scroll horizontal en tablet`, async ({
            page,
        }) => {
            await page.setViewportSize({ width: 768, height: 1024 });
            await page.goto(ruta, { waitUntil: 'networkidle' });

            await page.mouse.move(400, 400);
            await page.mouse.wheel(300, 0);
            await page.waitForTimeout(200);

            expect(await page.evaluate(() => window.scrollX)).toBe(0);
        });
    }
});
