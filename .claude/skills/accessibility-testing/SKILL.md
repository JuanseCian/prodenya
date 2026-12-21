---
name: accessibility-testing
description: Pruebas de accesibilidad WCAG 2.1 AA: axe-core con Playwright, contraste, teclado, foco, etiquetas, lectores de pantalla y uso en mobile. Usar al crear o cambiar pantallas, formularios o modales.
---

# Pruebas de accesibilidad

## Automático
- `@axe-core/playwright` con tags `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`. Fallan las violaciones `serious` y `critical`.
- Excluir `#herd-ai-host` (distintivo de Herd en local).
- Referencia: `tests/e2e/paginas-publicas.spec.ts`. Correr con `npm run test:e2e`.

## Manual (lo que axe no detecta)
1. **Teclado:** todo se puede usar con Tab, Shift+Tab, Enter, Espacio y Escape; el foco es visible y no queda atrapado (salvo dentro de modales, que deben devolverlo al cerrar).
2. **Contraste:** texto normal ≥ 4.5:1, texto grande y bordes de controles ≥ 3:1. Atención con los grises de texto secundario.
3. **Formularios:** cada campo con `<label>`, errores asociados (`aria-describedby`) y anunciados.
4. **Mobile:** objetivos táctiles ≥ 44×44 px, zoom permitido, sin desborde horizontal a 360 px.
5. **Contenido:** títulos jerárquicos, textos de enlaces que se entienden solos, imágenes con `alt`.

## Límites
- Solo entornos locales o bases de testing. Nunca producción ni datos reales.
- Datos ficticios (factories, Faker, DNIs inventados). APIs externas con `Http::fake()`.
- No desactivar tests, validaciones ni reglas para que algo pase.

## Criterios de aceptación
- Sin violaciones graves o críticas en las pantallas probadas.
- Lo verificado a mano figura en el informe con el resultado.
