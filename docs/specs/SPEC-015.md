# SPEC-015 — Primer tutor en entorno de desarrollo + roadmap

## Alcance
Añadir una utilidad de aprovisionamiento inicial **solo en entornos dev/test** para que una instalación nueva con DB vacía pueda disponer de una cuenta adulta y una familia, desbloqueando las funciones existentes sin introducir registro público.

## Contrato
- `php backend/bin/bootstrap-guardian.php <email> <alias>` recibe la contraseña **solo por STDIN**, no por argumento ni query HTTP.
- Requiere `APP_ENV=dev|test`, `ACADEMIA_ALLOW_INITIAL_GUARDIAN=yes`, `DATABASE_URL`, nombre de base `academia_dev` o `academia_test` y DB PostgreSQL conectada.
- Únicamente funciona si aún no hay ninguna cuenta guardian, incluso desactivada, para evitar eludir un aprovisionamiento ya completado. Concurrencia protegida por advisory lock transaccional.
- Valida email, contraseña mediante `CredentialHasher` existente (12–72 bytes), alias familiar no identificativo (1–80 ASCII alfanumérico, espacios y guiones).
- Crea `app_user`, `family` y `family_membership` guardian en una sola transacción. UUID aleatorios y contraseña solo hashed.
- Errores no filtran contraseñas ni DSN.
- Test unitarios y smoke CI en base efímera separada; nunca sembrar una DB con datos reales.
- Definir hoja de ruta V1 y módulo de recompensas Kudos Rewards independiente y configurable.

## No objetivos
Alta en producción, verificación real de adultos, gestión de alumnos, consentimiento parental, pagos, canjes reales o despliegue público. Los credenciales de un tutor deben pertenecer al operador verificado que los aprovisione.

## Validaciones
- Crear primer tutor y familia mediante el caso de uso; consulta de acceso devuelve la nueva membresía.
- Rechazar segunda ejecución, email mal formado, contraseña corta, alias HTML, entorno no autorizado y rol enviado desde cliente (no existe interfaz HTTP).
- Mantener CI/backend/frontend/e2e previos sin regresiones.
