import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

/**
 * Pruebas de humo de las páginas públicas: cargan sin errores de JavaScript,
 * no tienen desborde horizontal en mobile y no tienen violaciones de accesibilidad
 * graves o críticas (WCAG 2.1 A/AA). No inician sesión ni modifican datos.
 */
const paginas = [
    { nombre: 'inicio de sesión', ruta: '/login' },
    { nombre: 'términos y condiciones', ruta: '/terminos-y-condiciones' },
    { nombre: 'privacidad', ruta: '/privacidad' },
    { nombre: 'accesibilidad', ruta: '/accesibilidad' },
    { nombre: 'contacto', ruta: '/contacto' },
];

for (const pagina of paginas) {
    test.describe(`Página de ${pagina.nombre}`, () => {
        test('carga sin errores de JavaScript', async ({ page }) => {
            const errores: string[] = [];
            page.on('pageerror', (error) => errores.push(error.message));
            page.on('console', (mensaje) => {
                if (mensaje.type() === 'error') {
                    errores.push(mensaje.text());
                }
            });

            const respuesta = await page.goto(pagina.ruta);

            expect(respuesta?.status()).toBe(200);
            await page.waitForLoadState('networkidle');
            expect(errores).toEqual([]);
        });

        test('no desborda horizontalmente', async ({ page }) => {
            await page.goto(pagina.ruta);
            await page.waitForLoadState('networkidle');

            const desborde = await page.evaluate(
                () =>
                    document.documentElement.scrollWidth -
                    document.documentElement.clientWidth,
            );

            expect(desborde).toBeLessThanOrEqual(1);
        });

        test('no tiene violaciones de accesibilidad graves', async ({
            page,
        }) => {
            await page.goto(pagina.ruta);
            await page.waitForLoadState('networkidle');

            // #herd-ai-host es el distintivo que inyecta Herd en local, no es parte del sistema.
            const resultado = await new AxeBuilder({ page })
                .exclude('#herd-ai-host')
                .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
                .analyze();
            const graves = resultado.violations
                .filter(
                    (v) => v.impact === 'serious' || v.impact === 'critical',
                )
                .map((v) => `${v.id} (${v.nodes.length}): ${v.help}`);

            expect(graves).toEqual([]);
        });
    });
}
