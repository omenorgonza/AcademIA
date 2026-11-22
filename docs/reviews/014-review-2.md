# PR #14 — Segunda revisión: integración, límites y regresiones

**Fecha:** 2026-11-22. Segunda lectura del código tras la primera revisión.

## Contratos y compatibilidad
- `GET /api/auth/me` y `GET /api/auth/families` no cambian; `POST /api/families` es una ruta nueva protegida.
- `GET /api/auth/family-creation-token` es de solo lectura de datos de negocio; el token de sesión no se cachea ni se graba en localStorage.
- Todas las peticiones nuevas usan cookies same-origin; la cookie tiene restricciones de sesión existentes.
- Ningún ID de actor, rol o familia puede seleccionarse desde el cuerpo JSON; el backend resuelve siempre la identidad desde Symfony Security.
- Tras crear, la lista de roles se vuelve a pedir al backend (la vista no inventa permisos).
- El repositorio utiliza la transacción DBAL y genera UUID v4 aleatorio; ante error del segundo INSERT se revierte el primero.
- No se modifican recursos académicos, estudiantes, permisos previos ni migraciones.

## Casos adversariales verificados
- Sin CSRF: 403 aun con sesión de tutor.
- Estudiante con token CSRF válido: 403; el botón tampoco se muestra.
- Alias con HTML/script: 400.
- Reutilizar token consumido por un POST satisfactorio: 403.
- Campos de asignación masiva `role` y `userId`: 400.
- El tutor ve una segunda familia únicamente tras persistencia real, no por optimismo del cliente.
- Anónimo y denegación entre familias siguen cubiertos por el smoke y Playwright anteriores.
- El primer tutor no se puede autoproclamar: la API exige una membresía guardian ya existente.

## Comprobación de regresión
En GitHub Actions #45022666679, sobre los cambios funcionales:
- 64 PHPUnit / 96 aserciones; smoke de autenticación, revocación, permisos entre familias y proxy Vite completos.
- 15 tests frontend y compilación TypeScript/React.
- 7 Playwright E2E con Chromium real, HTTP real y PostgreSQL efímero (sin stubs).
- Todas las suites finalizaron **SUCCESS**.
La última reejecución debe finalizar verde tras la documentación de las revisiones antes de abrir PR.

## Límites operativos
- No hay autoservicio de alta de tutores ni confirmación documental de guardian; tampoco registro de menores.
- Sin despliegue público, consentimiento parental, controles completos de producción o auditoría de datos.
- Considerar cuotas/rate limiting de creación y registro auditado antes de habilitar tráfico real.
- El alias familiar solo admite caracteres ASCII por ahora; puede ampliarse con política de privacidad acordada.
- La suite Playwright actual sigue limitada a Chromium desktop.

**Resultado:** revisión 2 satisfactoria, condicionada a reejecución final de CI de la rama.
