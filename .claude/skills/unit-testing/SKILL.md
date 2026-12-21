---
name: unit-testing
description: Pruebas unitarias de clases PHP aisladas (servicios, helpers en app/Support, modelos) con Pest y de componentes o funciones de React con Vitest y Testing Library. Usar al crear o cambiar lógica que no depende de HTTP.
---

# Pruebas unitarias

## PHP (Pest)
- `php artisan make:test --pest --unit NombreTest` para lógica pura (por ejemplo `app/Support/UbicacionPorNombre.php` si no toca la base; si la toca, es feature).
- Una conducta por test, nombre en inglés descriptivo, datasets para variantes.
- Correr: `php artisan test --compact tests/Unit/NombreTest.php`.

## React (Vitest + Testing Library)
- Archivo junto al componente: `resources/js/components/x.test.tsx`.
- Consultar por rol, etiqueta o texto (`getByRole`, `getByLabelText`), no por clases.
- Interacción con `@testing-library/user-event`; asserts con `@testing-library/jest-dom`.
- Ejemplo de referencia: `resources/js/components/genero-marcas.test.tsx`.
- Correr: `npm run test:js` (o `npx vitest run ruta`). Cobertura: `npm run test:js:coverage`.

## Guía de diseño
Seguir `testing-best-practices` (Boost) y `test-driven-development` (Superpowers): primero el test que falla.

## Límites
- Solo entornos locales o bases de testing. Nunca producción ni datos reales.
- Datos ficticios (factories, Faker, DNIs inventados). APIs externas con `Http::fake()`.
- No desactivar tests, validaciones ni reglas para que algo pase.

## Criterios de aceptación
- El test nuevo falla sin el cambio y pasa con él.
- Sin dependencias reales de red, reloj ni base (usar fakes, `Carbon::setTestNow`, factories).
