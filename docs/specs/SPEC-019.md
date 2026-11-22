# SPEC-019 — Deberes y exámenes (piloto sintético)

## Objetivo
Un tutor con permisos guardian puede añadir deberes y exámenes con fecha y estado a asignaturas de su familia, asignándolos únicamente a perfiles ficticios ya vinculados a esas asignaturas.

## Datos y seguridad
- Solo `APP_ENV=dev|test` con `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`; jamás perfiles reales de menores.
- Cada actividad: UUID, family_id, subject_id, student_id, kind (`assignment|exam`), title (1–100 caracteres permitidos), due_date (ISO `YYYY-MM-DD`, fecha real entre 2020 y 2100), status (`pending|completed`), created_at y completed_at.
- FK compuestas al estudiante y asignatura dentro de familia; FK de `study_enrollment` para exigir que el perfil ya esté vinculado a la asignatura. Prohibición de relaciones cruzadas.
- La entidad no contiene notas ni calificaciones; únicamente clasificación y estado. `completed` de un examen significa marcado administrativamente, no que el alumno lo haya aprobado.

## API
- `GET /api/families/{familyId}/activities`: lista ordenada por fecha, limitada al guardian activo; `{"activities":[...]}`.
- `POST /api/families/{familyId}/activities`: JSON estricto `{"subjectId":"uuid","studentId":"uuid","kind":"assignment|exam","title":"...","dueDate":"YYYY-MM-DD"}`, estado inicial `pending`; 201 `{"id":"uuid"}`.
- `PATCH /api/families/{familyId}/activities/{activityId}`: JSON estricto `{"status":"pending|completed"}`, 200 con id/estado actualizado; idempotente.
- `GET /api/auth/activity-csrf`: token de sesión dedicado; obligatorio y consumido tras cada mutación exitosa.
- 401 para anónimo por firewall, 403 sin CSRF, 400 payload o fechas inválidas, 404 actor/familia/actividad/referencia ajena, 415 JSON requerido.
- Todo actor se obtiene de Security, sin roles ni IDs de actor procedentes del cliente. `Cache-Control: private, no-store`.

## Interfaz React
- Panel de actividades con selector de familia, asignatura y perfil ficticio inscrito, tipo, título, fecha; listado con estado y botón marcar realizado/pendiente.
- Tras mutaciones releer los datos desde la API. No almacenar datos personales, ni emplear datos académicos reales.

## Criterios
- Playwright cubre React→Symfony→PostgreSQL, creación, persistencia tras recarga, completado y revertido, denegación alumno y CSRF.
- Prueba directa PostgreSQL cubre tenant, ausencia de inscripción, revocación, manipulación del ID.
- Unit tests de validación e integración frontend.
- Dos revisiones documentadas antes de PR, CI verde y squash merge. Auditoría intensiva siguiente: PR #21.
