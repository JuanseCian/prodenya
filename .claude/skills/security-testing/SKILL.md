---
name: security-testing
description: Pruebas de seguridad y control de acceso de Prodenya: rutas sin auth, roles y secciones del legajo, IDOR, datos sensibles, APIs con clave, validación, XSS y configuración. Usar antes de desplegar cambios en permisos, datos personales o integraciones.
---

# Pruebas de seguridad

## Checklist
1. **Rutas:** `php artisan route:list -v` y verificar que toda ruta interna tenga `auth` (y `verified` donde corresponde). Un test que recorra las rutas, como el de Género, ayuda a que no aparezcan rutas abiertas.
2. **Roles y secciones:** para cada acción sensible, un test con el rol permitido (200) y uno con el rol que no debe entrar (403). Recordar que admin pasa todas las restricciones: probar con profesional u operador.
3. **IDOR:** pedir legajos, adjuntos y descargas de otro equipo o sin permiso.
4. **Datos sensibles:** que no salgan en JSON de más, logs ni mensajes de error. IVE solo si `PRODENYA_COMPARTIR_IVE`/`compartir_ive` está habilitado y para admin o coordinación.
5. **APIs:** clave obligatoria donde corresponde, falla cerrada (503) sin clave configurada, `hash_equals`, límites por minuto.
6. **Entradas:** archivos (mimes, tamaño), `{!! !!}` en Blade y `dangerouslySetInnerHTML` en React (`grep -rn`).
7. **Auditoría:** accesos y descargas sensibles quedan en `AuditoriaEvento`.
8. **Configuración:** sin claves en el repositorio ni en el HTML; `APP_DEBUG=false` en producción.

## Herramientas
- `/security-review` de Claude Code sobre el diff.
- `laravel-authorization-patterns` (laravel-claude-agents).

## Límites
- Solo entornos locales o bases de testing. Nunca producción ni datos reales.
- Datos ficticios (factories, Faker, DNIs inventados). APIs externas con `Http::fake()`.
- No desactivar tests, validaciones ni reglas para que algo pase.

## Criterios de aceptación
- Cada control declarado tiene un test que demuestra el rechazo.
- Los hallazgos se reportan con `bug-reporting` y severidad.
