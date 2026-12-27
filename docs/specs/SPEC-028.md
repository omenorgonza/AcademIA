# SPEC-028 — Acceso del alumno ficticio con su propia sesión

## Problema
El criterio de la V1 pide que tutor y alumno trabajen cada uno con sus permisos. Hasta ahora el alumno era un perfil «Demo N» que solo manejaba el tutor.

## Diseño
- **Código de un solo uso.** El tutor activo de la familia pulsa «Activar acceso del alumno» sobre un perfil registrado como demo (`demo_student_registration`). El servidor genera 16 símbolos de un alfabeto sin ambigüedades (80 bits, formato `XXXX-XXXX-XXXX-XXXX`), guarda **solo su SHA-256** en `student_access_code` y lo muestra una vez. Caduca a los 15 minutos. Emitir otro invalida el pendiente.
- **Canje.** `POST /api/auth/student-access` (público, solo `application/json`, cuerpo `{code}` exacto). En una transacción bloquea familia y código (`FOR UPDATE`), exige código sin usar, no caducado, tutor emisor todavía activo y perfil aún demo; lo marca usado, **borra la cuenta de alumno anterior** (sus sesiones mueren) y crea una nueva: `app_user` en el dominio reservado `@student-access.example.invalid` con hash inutilizable, `student_profile.user_id`, `family_membership` rol `student` y `student_access_account`. Inicia sesión con `Security::login` (migración del ID de sesión). Respuesta genérica 401 para código desconocido, usado, caducado o revocado; 409 si ya hay sesión.
- **Sin contraseña.** `DbalUserProvider` nunca carga por email una cuenta del dominio reservado; solo por ID (refresco de sesión). Esas cuentas llevan `ROLE_STUDENT`.
- **Denegación por defecto.** `StudentSessionBoundary` (tras el firewall) responde 404 a toda ruta que no sea `/api/student/*`, `/api/auth/me`, `/api/auth/logout`, `/api/auth/student-csrf` o `/api/health` cuando la sesión tiene `ROLE_STUDENT`. Además, todos los repositorios de tutor exigen rol `guardian` en BD.
- **API del alumno.** Familia y alumno se derivan siempre de la cuenta en servidor (nunca de la petición):
  - `GET /api/student/overview` → alias y actividades propias.
  - `GET /api/student/weekly-plan?weekStart=` → plan con `WeeklyPlanner` (60 min/día).
  - `PATCH /api/student/activities/{id}` `{status}` con CSRF de un uso (`/api/auth/student-csrf`); solo deberes (`assignment`) propios. Los exámenes los gestiona el tutor.
- **Revocación inmediata.** `DELETE /api/families/{f}/demo-students/{s}/access` (CSRF de tutor `/api/auth/student-access-csrf`) borra códigos y cuenta; la siguiente petición del alumno recibe 401 porque `refreshUser` ya no encuentra el usuario.
- Todo sigue tras `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes` y `APP_ENV` dev/test.

## Migración
`Version202612270014.sql`: tablas `student_access_account` y `student_access_code` (idempotentes, sin tocar datos previos).

## Pruebas
- PHPUnit `tests/Http/StudentAccessHttpTest.php` (kernel `phpunit` con sesiones mock, PostgreSQL real): alumno contra hermano, contra otra familia y contra examen; todas las acciones de tutor (404); un solo uso; caducidad; reemisión y rotación; revocación inmediata; CSRF ausente, falso y reutilizado (tutor y alumno); login por contraseña imposible.
- Unitarias: `StudentAccessServiceTest`, `StudentSessionServiceTest`, `StudentSessionBoundaryTest`, caso nuevo en `DbalUserProviderTest`.
- Frontend: `tests/student-access.test.mjs`. Playwright: el tutor activa, el alumno entra con otro contexto, ve su plan, marca el deber, el tutor lo ve «Realizada», el código no se reutiliza y la revocación cierra la sesión.

## Fuera de alcance
Datos reales, consentimiento parental, limitación de intentos específica del canje (el código tiene 80 bits y 15 min), cuentas de alumno con contraseña, despliegue público. Al ser autenticación, cuenta para la próxima auditoría intensiva.
