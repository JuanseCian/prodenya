---
name: regression-testing
description: Pruebas de regresión: línea base antes del cambio, comparación después, test que fija cada error corregido y registro de fallas conocidas. Usar después de cualquier corrección y antes de commitear o mergear.
---

# Pruebas de regresión

## Pasos
1. **Antes del cambio**, correr y guardar totales:
   - `php artisan test --compact` (pasan, fallan, risky)
   - `npm run test:js`
   - `npm run test:e2e` si el cambio toca la interfaz
2. **Por cada error a corregir**, escribir primero el test que lo reproduce y verlo fallar.
3. Aplicar el arreglo y ver el test en verde.
4. **Después del cambio**, repetir el paso 1 con los mismos comandos y comparar.
5. Si aparece una falla nueva, es una regresión: se arregla o se revierte, nunca se desactiva el test.

## Fallas conocidas (revisar si siguen vigentes)
- `tests/Feature/InstitutionalHeaderTest.php`: 4 tests de páginas legales esperan "Última actualización", que se sacó de las vistas.
- 53 tests marcados "risky" por buffers de salida sin cerrar (pendiente de investigar).
- `tests/e2e/paginas-publicas.spec.ts`: contraste de color insuficiente en páginas públicas (pendiente de corregir en la interfaz).

## Límites
- Solo entornos locales o bases de testing. Nunca producción ni datos reales.
- Datos ficticios (factories, Faker, DNIs inventados). APIs externas con `Http::fake()`.
- No desactivar tests, validaciones ni reglas para que algo pase.

## Criterios de aceptación
- Tabla antes/después con los mismos comandos.
- Cada corrección tiene su test de regresión.
- Ninguna falla nueva sin explicación.
