import { defineConfig, devices } from '@playwright/test';

/**
 * Pruebas E2E contra el entorno local (Herd). Nunca apuntar a producción:
 * E2E_BASE_URL solo admite hosts locales (.test, localhost, 127.0.0.1).
 */
const baseURL = process.env.E2E_BASE_URL ?? 'https://prodenya.test';
const host = new URL(baseURL).hostname;

if (!/(\.test|^localhost|^127\.0\.0\.1)$/.test(host)) {
    throw new Error(
        `E2E_BASE_URL apunta a "${host}". Solo se permiten entornos locales.`,
    );
}

export default defineConfig({
    testDir: 'tests/e2e',
    globalSetup: './tests/e2e/global-setup.ts',
    globalTeardown: './tests/e2e/global-teardown.ts',
    outputDir: 'test-results',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: [
        ['list'],
        ['html', { open: 'never', outputFolder: 'playwright-report' }],
    ],
    use: {
        baseURL,
        ignoreHTTPSErrors: true,
        locale: 'es-AR',
        timezoneId: 'America/Argentina/Buenos_Aires',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'escritorio', use: { ...devices['Desktop Chrome'] } },
        { name: 'mobile', use: { ...devices['Pixel 7'] } },
    ],
});
