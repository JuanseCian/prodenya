---
name: qa-audit
description: Auditoría de QA completa de una funcionalidad o un diff de Prodenya antes de desplegar: riesgos, matriz de pruebas, ejecución de todas las suites e informe con veredicto. Usar cuando se pida auditar, revisar calidad o preparar un despliegue.
---

# Auditoría de QA

Orquesta las demás skills. No repite su contenido: lo invoca.

## Pasos
1. **Alcance:** `git status`, `git diff --stat` y `git log` del cambio. Listar archivos PHP, JS/TSX, Blade, migraciones y rutas afectadas.
2. **Riesgos:** permisos (rol y sección), datos sensibles, integraciones, mobile, accesibilidad, rendimiento.
3. **Línea base:** correr y anotar los totales de `php artisan test --compact`, `npm run test:js` y los specs E2E afectados.
4. **Pruebas por tipo**, según el cambio: `unit-testing`, `integration-testing`, `api-testing`, `database-testing`, `e2e-testing`, `security-testing`, `accessibility-testing`, `performance-testing`.
5. **Estático:** `vendor/bin/pint --test`, `vendor/bin/phpstan analyse` (solo errores nuevos), `npm run types:check`, `npm run lint:check`, `npm run build`.
6. **Regresión:** `regression-testing` para comparar con la línea base.
7. **Informe** con `bug-reporting`.

## Informe obligatorio
- Funcionalidad evaluada y alcance.
- Casos ejecutados, aprobados y fallidos (con el comando).
- Hallazgos con archivo, línea, severidad y pasos para reproducir.
- Riesgos pendientes y recomendación: desplegar, no desplegar o desplegar con condiciones.

## Límites
- Solo entornos locales o bases de testing. Nunca producción ni datos reales.
- Datos ficticios (factories, Faker, DNIs inventados). APIs externas con `Http::fake()`.
- No desactivar tests, validaciones ni reglas para que algo pase.

## Criterios de aceptación
- Todas las suites del paso 3 se corrieron antes y después.
- Ningún resultado se informa sin su evidencia.
- Las fallas conocidas previas están separadas de las nuevas.
