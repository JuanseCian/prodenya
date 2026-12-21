# QA en Prodenya: herramientas, agentes y skills

Guía del entorno de pruebas, calidad y depuración del proyecto. Configurado el 21/12/2026.

## Stack

| Capa | Versión |
|---|---|
| PHP / Laravel | 8.4 / 13.38 |
| Inertia / React / TypeScript | 3 / 19.2 / 5.7 |
| Vite / Tailwind | 8 / 4 |
| Node / npm | 22.23 / 10.9 |

## Herramientas de testing

| Herramienta | Uso | Estado |
|---|---|---|
| Pest 5.3 (+ plugin Laravel) | Tests PHP unitarios y de integración | Ya estaba |
| Larastan 3.13 (PHPStan, nivel 7) | Análisis estático PHP (`phpstan.neon`) | Ya estaba |
| Laravel Pint 1.32 | Formato PHP | Ya estaba |
| ESLint 9 / Prettier 3 / `tsc` | Lint, formato y tipos de JS/TS | Ya estaba |
| Vitest 5.1 + `@vitest/coverage-v8` | Tests de componentes React | **Nuevo** |
| React Testing Library 16 (`react`, `dom`, `jest-dom`, `user-event`) + jsdom | Render e interacción en tests de componentes | **Nuevo** |
| Playwright 1.66 (`@playwright/test`) + Chromium | E2E en escritorio y mobile | **Nuevo** |
| `@axe-core/playwright` 4.14 | Accesibilidad WCAG 2.1 AA | **Nuevo** |
| k6 2.4 (Homebrew, en el sistema) | Pruebas de carga | **Nuevo** |
| Playwright para Python 1.60 (en el sistema) | Lo usa la skill `webapp-testing` | **Nuevo** |

Todas las dependencias nuevas están en `devDependencies` y no llegan a producción.

### Archivos de configuración

- `vitest.config.ts`: separado de `vite.config.ts` para no cargar los plugins de Laravel ni Wayfinder. Toma los `resources/js/**/*.test.{ts,tsx}` y el setup `resources/js/tests/setup.ts`.
- `playwright.config.ts`: proyectos `escritorio` (Desktop Chrome) y `mobile` (Pixel 7). La base sale de `E2E_BASE_URL`, por defecto `https://prodenya.test`, y **rechaza cualquier host que no sea local**.
- `tests/e2e/`: specs de Playwright.
- `tests/performance/`: scripts de k6. Como Playwright, **rechazan hosts que no sean locales**.
- Los reportes generados (`coverage/`, `test-results/`, `playwright-report/`, `blob-report/`) están en `.gitignore` y en los ignores de ESLint.

## Comandos

| Qué | Comando |
|---|---|
| Tests PHP | `php artisan test --compact` (o un archivo: `php artisan test --compact tests/Feature/X.php`) |
| Análisis estático | `vendor/bin/phpstan analyse --memory-limit=2G` |
| Formato PHP | `vendor/bin/pint --dirty --format agent` |
| Tests de componentes | `npm run test:js` · en modo watch: `npm run test:js:watch` · cobertura: `npm run test:js:coverage` |
| E2E (escritorio y mobile) | `npm run test:e2e` |
| E2E solo mobile | `npm run test:e2e:mobile` |
| Reporte de Playwright | `npm run test:e2e:report` |
| Carga (local) | `npm run test:perf` (variables `BASE_URL`, `VUS`, `DURATION`) |
| Tipos y lint JS | `npm run types:check` · `npm run lint:check` |

## Plugins y MCP de Claude Code

| Herramienta | Qué aporta | Instalación |
|---|---|---|
| **Laravel Boost** 2.10 | MCP `laravel-boost` (esquema de base, logs, errores del navegador, docs) y 9 skills de Laravel | Ya estaba (`.mcp.json`, `boost.json`) |
| **Superpowers** 7.1 (obra) | 15 skills: TDD, depuración sistemática, verificación antes de terminar, planes, revisión de código | Plugin de proyecto, marketplace `obra/superpowers-marketplace` |
| **Laravel Claude Agents** 0.1 (iSerter) | 10 agentes y 15 skills de Laravel (arquitectura, Eloquent, API, seguridad, rendimiento, debugging, TDD) | Plugin de proyecto, marketplace `iSerter/laravel-claude-agents` |
| **Playwright MCP** | Navegar el sistema, hacer clics y sacar capturas desde Claude | `.mcp.json` (`npx @playwright/mcp@latest`) |
| **Webapp Testing** (anthropics/skills) | Scripts de Python para inspeccionar la web local | Copiada en `.claude/skills/webapp-testing` (licencia Apache 2.0) |
| **Code Review** | Revisión del diff | **No se instaló el plugin**: Claude Code ya trae `/code-review`, que hace lo mismo |

Los plugins quedaron declarados en `.claude/settings.json`, así que Claude Code se los ofrece a quien abra el proyecto.

**Sobre Superpowers:** instala un hook `SessionStart` que solo lee un archivo local de la skill y lo carga como contexto. No hace llamadas de red.

## Agentes (`.claude/agents/`)

| Agente | Para qué | Herramientas |
|---|---|---|
| `qa-lead` | Planificar y coordinar pruebas, matriz de riesgos, veredicto de despliegue | Lectura y Bash |
| `backend-tester` | Pest, APIs, Form Requests, Eloquent, permisos por rol y sección | Lectura, Bash, edición |
| `frontend-tester` | Vitest + Testing Library, Playwright, responsive y mobile, axe | Lectura, Bash, edición |
| `security-auditor` | Autorización, IDOR, datos sensibles, APIs con clave, OWASP | Lectura y Bash |
| `regression-tester` | Comparar antes y después; un test por cada error corregido | Lectura, Bash, edición |
| `performance-tester` | N+1, tiempos, props diferidas, bundle, k6 en local | Lectura y Bash |
| `code-reviewer` | Calidad, arquitectura y convenciones del diff | Lectura y Bash |
| `bug-investigator` | Reproducir, encontrar la causa raíz, proponer el arreglo mínimo y su test | Lectura y Bash |
| `qa-prodenya` | Auditoría general antes del despliegue (ya existía) | Lectura y Bash |

Todos comparten las mismas reglas de seguridad: nada de producción, datos ficticios, APIs simuladas, sin credenciales y sin ocultar errores. Un subagente no puede lanzar otros: `qa-lead` devuelve el plan y la sesión principal ejecuta cada agente.

## Skills del proyecto (`.claude/skills/`)

| Skill | Cuándo usarla |
|---|---|
| `qa-audit` | Auditoría completa de un cambio antes de desplegar (orquesta las demás) |
| `unit-testing` | Lógica PHP aislada (Pest) y componentes React (Vitest) |
| `integration-testing` | Flujos que cruzan controlador, base, Inertia, notificaciones e integraciones |
| `e2e-testing` | Flujos en el navegador, escritorio y mobile |
| `api-testing` | Endpoints JSON y clientes de Entramados y Género |
| `database-testing` | Migraciones, factories, relaciones, N+1 |
| `security-testing` | Rutas, roles, secciones, IDOR, datos sensibles, APIs |
| `regression-testing` | Línea base, comparación y registro de fallas conocidas |
| `performance-testing` | Consultas, tiempos, bundle y carga |
| `accessibility-testing` | WCAG 2.1 AA automático y manual |
| `bug-reporting` | Formato y escala de severidad para reportar errores |

No repiten las skills ya instaladas: las invocan. Por ejemplo, `testing-best-practices` (Boost), `test-driven-development` y `systematic-debugging` (Superpowers), y `laravel-authorization-patterns` (laravel-claude-agents).

## Reglas permanentes

Están en `CLAUDE.md`, que importa `AGENTS.md` (Boost) sin modificarlo:
- Causa raíz antes del arreglo.
- Pruebas antes y después de cada cambio.
- Un test de regresión por cada error corregido.
- Evidencia antes de dar algo por terminado.
- Uso de los agentes del proyecto.
- Nada de producción; solo datos ficticios.
- Sin credenciales expuestas.
- Sin cambios de lógica de negocio no autorizados.
- No desactivar validaciones ni pruebas.

## Cómo usarlo

- **Antes de desplegar:** "Usá `qa-lead` para planificar las pruebas de este cambio" y después cada agente del plan, o directamente `/qa-audit`.
- **Ante un error:** "Usá `bug-investigator` con este error: …".
- **Antes de commitear:** `/code-review`, y `security-auditor` si el cambio toca permisos o datos personales.
- **Mobile y accesibilidad:** `frontend-tester` con `npm run test:e2e:mobile` y la skill `accessibility-testing`.

## Resultado de las verificaciones (21/12/2026)

| Verificación | Resultado |
|---|---|
| `php artisan test --compact` | 420 tests: **416 pasan, 4 fallan, 53 risky**. Los 4 son fallas conocidas: páginas legales que esperan "Última actualización" |
| `npm run test:js` | 3 de 3 pasan (`genero-marcas.test.tsx`) |
| `npm run test:e2e` | 30 tests: **20 pasan, 10 fallan**. Pasan carga sin errores de JS y sin desborde horizontal en las 5 páginas públicas (escritorio y mobile). Fallan por **contraste de color insuficiente** en esas 5 páginas: los grises `#667a83`, `#6b7c83` y `#80908c` dan entre 3.3:1 y 4.3:1, y el mínimo es 4.5:1. En `/login` además falla el enlace de la marca: su texto visible no coincide con su nombre accesible. Son problemas reales de la interfaz, no de la configuración |
| `npm run test:perf` (2 VUs, 5 s, local) | 100 % de respuestas 200, p95 = 141 ms |
| Protección de host local | Playwright y k6 rechazan un host no local, verificado |
| Playwright para Python | Abre `https://prodenya.test/login` (200) |
| MCP `playwright` | Conectado |
| MCP `laravel-boost` | Configurado; aparece "pendiente de aprobación" en la CLI hasta aprobarlo al abrir `claude` en la terminal. En la extensión de VS Code ya funciona |
| Plugins | `superpowers` y `laravel-claude-agents` instalados y habilitados (scope proyecto) |
| `npm run lint:check` / `npm run types:check` / `npm run build` | Sin errores |
| `vendor/bin/phpstan analyse` (nivel 7) | **1183 errores previos**: deuda técnica, no se agregó un baseline para ocultarlos. Bloqueaba el análisis un espacio antes de `<?php` en `PersonaController.php`, que PHP además imprimía en cada respuesta. Ya está corregido |

## Pendientes

1. **Contraste de color** en las páginas públicas (y probablemente en todo el sistema, porque son los grises del tema). Se corrige en la revisión de la interfaz.
2. **Deuda de PHPStan:** 1183 errores en nivel 7. Conviene bajarlos por módulo o acordar un baseline explícito para que no aparezcan errores nuevos.
3. **53 tests "risky"** (buffers de salida sin cerrar): hay que investigar la causa con `bug-investigator`.
4. **E2E con sesión:** falta un usuario de prueba con datos ficticios (seeder) y las variables `E2E_EMAIL` / `E2E_PASSWORD` para probar pantallas internas.
5. **Aprobar `laravel-boost` en la CLI:** la primera vez que se abre `claude` en la terminal del proyecto.
6. **`npm audit`** marca vulnerabilidades en dependencias. No se corrió `npm audit fix` para no actualizar paquetes sin revisión.
7. **Los demás integrantes del equipo** tienen que correr `npm install`, `npx playwright install chromium` y, si quieren usar k6 y `webapp-testing`, `brew install k6` y `pip install playwright` (+ `python3 -m playwright install chromium`).
