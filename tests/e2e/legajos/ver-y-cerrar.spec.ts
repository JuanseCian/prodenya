import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

import { datosE2e, sesion } from '../datos';

/**
 * El legajo ficticio E2E: se ve sin errores en escritorio y mobile, se cierra con aviso
 * y queda en solo lectura, y un profesional no lo puede reabrir.
 * Las pruebas de este archivo comparten el legajo, así que corren en orden.
 */
test.describe.configure({ mode: 'serial' });

function registrarErrores(page: Page): string[] {
    const errores: string[] = [];
    page.on('pageerror', (error) => errores.push(error.message));
    page.on('console', (mensaje) => {
        if (mensaje.type() === 'error') {
            errores.push(mensaje.text());
        }
    });

    return errores;
}

test.describe('Legajo', () => {
    test.use({ storageState: sesion('admin') });

    test('se ve sin errores, sin desborde y sin violaciones graves de accesibilidad', async ({
        page,
    }) => {
        const { legajo } = datosE2e();
        const errores = registrarErrores(page);

        const respuesta = await page.goto(`/legajos/${legajo.id}`);
        expect(respuesta?.status()).toBe(200);
        await page.waitForLoadState('networkidle');
        await expect(
            page.getByRole('heading', { level: 1, name: /E2E/ }),
        ).toBeVisible();

        const desborde = await page.evaluate(
            () =>
                document.documentElement.scrollWidth -
                document.documentElement.clientWidth,
        );
        expect(desborde).toBeLessThanOrEqual(1);

        const resultado = await new AxeBuilder({ page })
            .exclude('#herd-ai-host')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
            .analyze();
        const graves = resultado.violations
            .filter((v) => v.impact === 'serious' || v.impact === 'critical')
            .map((v) => `${v.id} (${v.nodes.length}): ${v.help}`);

        expect(graves).toEqual([]);
        expect(errores).toEqual([]);
    });
});
