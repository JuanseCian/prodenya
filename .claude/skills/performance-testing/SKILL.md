---
name: performance-testing
description: Pruebas de rendimiento: consultas N+1, tiempos de respuesta, props pesadas de Inertia, integraciones lentas, tamaño del bundle y carga con k6 en local. Usar cuando una pantalla es lenta o antes de cambios en listados, estadísticas o exportaciones.
---

# Pruebas de rendimiento

## Pasos
1. **Medir primero:** cantidad de consultas y tiempo de la ruta (`DB::enableQueryLog()`, `microtime` en un test, o Laravel Pail en local).
2. **N+1:** `Model::preventLazyLoading()` en el test de la ruta; corregir con `with()` / `withCount()`.
3. **Inertia:** props grandes o que dependen de APIs externas, diferidas con `Inertia::defer` y con esqueleto de carga.
4. **Integraciones:** timeouts cortos y caché (Entramados y Género ya usan 3 s y caché de 10 min).
5. **Frontend:** `npm run build` y revisar los chunks más grandes.
6. **Carga (solo local):** `npm run test:perf` (k6, `tests/performance/paginas-publicas.js`). Variables: `BASE_URL`, `VUS`, `DURATION`. Umbrales: menos de 1 % de errores y p95 < 800 ms.

## Prohibido
- Correr k6 contra servidores compartidos, de dev o de producción (el script rechaza hosts no locales).

## Límites
- Solo entornos locales o bases de testing. Nunca producción ni datos reales.
- Datos ficticios (factories, Faker, DNIs inventados). APIs externas con `Http::fake()`.
- No desactivar tests, validaciones ni reglas para que algo pase.

## Criterios de aceptación
- Medición antes y después con el mismo método.
- Las mejoras no cambian el resultado funcional (los tests siguen pasando).
