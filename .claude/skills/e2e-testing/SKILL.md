---
name: e2e-testing
description: Pruebas de extremo a extremo con Playwright en escritorio y mobile contra el entorno local de Herd. Usar para validar flujos completos en el navegador, regresiones visuales o problemas de responsive.
---

# Pruebas E2E (Playwright)

## Configuración
- `playwright.config.ts`: proyectos `escritorio` (Desktop Chrome) y `mobile` (Pixel 7). Base `E2E_BASE_URL` (por defecto `https://prodenya.test`); rechaza hosts que no sean locales.
- Specs en `tests/e2e/*.spec.ts`. Ejemplo: `tests/e2e/paginas-publicas.spec.ts`.

## Pasos
1. Verificar que el sitio local responde y que hay un build actualizado (`npm run build` o `npm run dev`).
2. Para flujos con sesión: crear un usuario de prueba con datos ficticios (seeder o factory en la base local) y pasar sus credenciales por variables de entorno `E2E_EMAIL` / `E2E_PASSWORD`. Nunca credenciales reales.
3. Usar localizadores por rol y texto (`getByRole`, `getByLabel`). Esperar con `expect(...).toBeVisible()`, no con `waitForTimeout`.
4. En cada flujo verificar: sin errores de consola, sin desborde horizontal en mobile y objetivos táctiles usables.
5. Correr: `npm run test:e2e`, solo mobile `npm run test:e2e:mobile`, reporte `npm run test:e2e:report`.

## Herramientas complementarias
- MCP `playwright` para explorar el sistema y sacar capturas mientras se diseña el test.
- `webapp-testing` (scripts de Python) para inspecciones puntuales.

## Límites
- Solo entornos locales o bases de testing. Nunca producción ni datos reales.
- Datos ficticios (factories, Faker, DNIs inventados). APIs externas con `Http::fake()`.
- No desactivar tests, validaciones ni reglas para que algo pase.

## Criterios de aceptación
- El spec pasa en `escritorio` y `mobile`.
- Las fallas dejan captura y traza en `test-results/`.
- El test no depende de datos reales ni del orden de ejecución.
