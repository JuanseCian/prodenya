---
name: integration-testing
description: Pruebas de integración de Laravel con Pest: flujos completos de controlador, Form Request, base de datos, Inertia, notificaciones, colas y servicios externos simulados (Entramados, Género). Usar cuando un cambio cruza varias capas.
---

# Pruebas de integración

## Pasos
1. `php artisan make:test --pest NombreTest` (feature).
2. Preparar datos con factories y sus estados. Usuarios por rol con `User::factory()->create(['rol_id' => …])`.
3. Simular lo externo:
   - `Http::fake([...])` y `Http::preventStrayRequests()` para Entramados y Género (en `phpunit.xml` sus URLs y claves están vacías a propósito).
   - `Notification::fake()`, `Event::fake()`, `Queue::fake()`, `Storage::fake()` según corresponda.
4. Ejecutar la acción HTTP y verificar respuesta, base (`assertDatabaseHas`), Inertia (`assertInertia`, `loadDeferredProps`) y efectos (notificaciones, auditoría).
5. Probar la degradación: API externa caída o sin configurar.

## Correr
`php artisan test --compact tests/Feature/NombreTest.php`

## Límites
- Solo entornos locales o bases de testing. Nunca producción ni datos reales.
- Datos ficticios (factories, Faker, DNIs inventados). APIs externas con `Http::fake()`.
- No desactivar tests, validaciones ni reglas para que algo pase.

## Criterios de aceptación
- Se verifica el resultado visible y el efecto persistido, no solo el código HTTP.
- Cada integración externa tiene su caso de falla.
