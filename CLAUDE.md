@AGENTS.md

# Reglas permanentes de calidad (Prodenya)

Estas reglas se suman a las de `AGENTS.md` (Laravel Boost) y no las reemplazan.

## Forma de trabajo
- Investigar la causa raíz antes de corregir un error (skill `bug-reporting`, agente `bug-investigator`).
- Ejecutar las pruebas afectadas antes y después de cada modificación, y comparar los resultados.
- Crear una prueba de regresión por cada error corregido.
- No declarar una funcionalidad terminada sin evidencia: comando ejecutado y su resultado.
- Reutilizar los agentes especializados de `.claude/agents/` cuando corresponda (`qa-lead`, `backend-tester`, `frontend-tester`, `security-auditor`, `regression-tester`, `performance-tester`, `code-reviewer`, `bug-investigator`, `qa-prodenya`).

## Datos y seguridad
- No modificar ni utilizar la base de datos de producción. Nunca correr `migrate:fresh`, `migrate:refresh`, `migrate:reset` ni `db:wipe` fuera de la base de testing; en servidores, migraciones solo con `--path` y después de un backup.
- Utilizar exclusivamente datos ficticios para las pruebas (factories, Faker, DNIs inventados). Las APIs de Entramados y Género se simulan con `Http::fake()`.
- No exponer credenciales ni información sensible: nada de claves, `.env`, DNIs o nombres reales en código, tests, commits, logs ni mensajes.
- La marca de IVE hacia Prodenya queda apagada hasta el visto bueno legal (Ley 27.610).

## Límites
- No cambiar la lógica de negocio sin autorización del usuario.
- No desactivar validaciones, pruebas, reglas de lint ni de PHPStan para ocultar errores.
- Pruebas E2E y de carga solo contra el entorno local (`https://prodenya.test`).

## Comandos de QA
- PHP: `php artisan test --compact` · `vendor/bin/phpstan analyse --memory-limit=2G` · `vendor/bin/pint --dirty --format agent`
- JS: `npm run test:js` · `npm run types:check` · `npm run lint:check`
- E2E y accesibilidad: `npm run test:e2e` (escritorio y mobile) · `npm run test:e2e:mobile`
- Carga: `npm run test:perf`

Detalle completo en `docs/QA_SETUP.md`.
