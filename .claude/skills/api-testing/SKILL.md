---
name: api-testing
description: Pruebas de APIs: endpoints JSON internos de Prodenya y contratos con las APIs de Entramados y Género (clave API-KEY, códigos HTTP, validación, límites, formato). Usar al crear o cambiar endpoints o clientes de API.
---

# Pruebas de API

## Endpoints propios (Pest)
- Por cada endpoint: éxito, sin sesión o sin clave (401), sin permiso (403), no encontrado (404), validación (422) y límite de consultas (429).
- Verificar la estructura con `assertJsonPath` / `assertJsonStructure` y que no salgan campos de más (datos sensibles).

## Clientes de APIs externas (`EntramadosLookupService`, `GeneroLookupService`)
- `Http::fake()` con respuestas reales en forma (copiadas del contrato, con datos ficticios).
- Casos: encontrado, sin registro, sin configurar (no hace requests), error 5xx, timeout, respuesta mal formada.
- `Http::assertSent` para confirmar el encabezado `API-KEY` cuando corresponde y su ausencia cuando no (autocompletado de Género).

## Contra servidores reales (solo diagnóstico)
- Solo con DNIs inventados (`11111111`) y solo lectura. Nunca escribir ni vincular legajos reales desde una prueba.

## Límites
- Solo entornos locales o bases de testing. Nunca producción ni datos reales.
- Datos ficticios (factories, Faker, DNIs inventados). APIs externas con `Http::fake()`.
- No desactivar tests, validaciones ni reglas para que algo pase.

## Criterios de aceptación
- Cada código de estado relevante tiene su test.
- Ningún test hace requests reales.
