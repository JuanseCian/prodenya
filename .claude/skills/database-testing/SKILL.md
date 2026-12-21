---
name: database-testing
description: Pruebas de base de datos: migraciones, factories, relaciones Eloquent, borrado lógico, restricciones, transacciones y consultas N+1. Usar al crear migraciones o cambiar modelos y consultas.
---

# Pruebas de base de datos

## Pasos
1. Revisar la estructura con el MCP `laravel-boost` (`database-schema`) antes de escribir migraciones o tests.
2. Migraciones: que suban y bajen (`down()` coherente) en la base de testing; columnas nuevas nullable o con default si hay datos existentes.
3. Factories: que creen modelos válidos y tengan estados para los casos habituales.
4. Relaciones y scopes: un test por relación crítica (legajo ↔ persona, red familiar, derivaciones, problemáticas).
5. N+1: `Model::preventLazyLoading()` o contar consultas con `DB::enableQueryLog()` en listados.
6. Integridad: borrado lógico, claves únicas (número de legajo, DNI), transacciones ante fallas a mitad de camino.

## Prohibido
- `migrate:fresh`, `migrate:refresh`, `migrate:reset` y `db:wipe` fuera de la base de testing.
- Consultas de escritura en la base local con datos reales para "probar".
- En servidores: migraciones solo con `--path` y después de un backup.

## Límites
- Solo entornos locales o bases de testing. Nunca producción ni datos reales.
- Datos ficticios (factories, Faker, DNIs inventados). APIs externas con `Http::fake()`.
- No desactivar tests, validaciones ni reglas para que algo pase.

## Criterios de aceptación
- Las migraciones nuevas corren en la base de testing de la suite.
- Las consultas de listados tienen una cantidad de consultas acotada y verificada.
