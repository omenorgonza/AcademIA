# SPEC-027 — Actividades: editar y borrar deberes y exámenes, y nota cifrada del tutor

## Objetivo
SPEC-019 permite crear, listar y marcar deberes y exámenes, pero sin edición, borrado ni notas. SPEC-023-A/B dejaron preparados el cifrado autenticado y la persistencia cifrada de notas (`study_private_note`). Esta especificación lo conecta para que el tutor gestione sus actividades. Sigue siendo un piloto con perfiles ficticios (`Demo N`), solo con `APP_ENV=dev|test` y `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`.

## Modelo
- Sin migraciones nuevas. Se reutilizan `study_activity` (SPEC-019/026) y `study_private_note` (SPEC-023-B, migración `013`).
- La nota es texto libre del tutor (calificación o comentario), una por actividad, de 1 a 500 caracteres. Se permiten saltos de línea; se rechazan otros caracteres de control y `\r`.
- Solo se guarda el sobre `ac1:<keyId>:<base64>` de `SodiumAcademicFieldCipher` (XChaCha20-Poly1305), con contexto familia/alumno/campo `private_note`. El texto en claro no llega a la base de datos.
- Borrar una actividad borra su nota por la FK `ON DELETE CASCADE` ya existente.

## API
- `GET /api/families/{familyId}/activities`: cada actividad incluye `hasNote: bool`. El listado nunca descifra ni devuelve notas.
- `PATCH /api/families/{familyId}/activities/{activityId}`:
  - `{"status":"pending|completed"}`: contrato de SPEC-019 sin cambios (respuesta `{"id","status"}`).
  - Cualquier otro cuerpo es una edición: subconjunto no vacío de `{"title":"…","dueDate":"YYYY-MM-DD"}`, con las mismas reglas que la creación. No se pueden cambiar tipo, asignatura, alumno, tema ni mezclar `status` con la edición → 400. Respuesta `{"id"}`.
- `DELETE /api/families/{familyId}/activities/{activityId}` sin cuerpo → 200 `{"id"}`.
- `GET /api/families/{familyId}/activities/{activityId}/note` → 200 `{"note":"…"}`; 404 si no hay nota o no es accesible.
- `PUT /api/families/{familyId}/activities/{activityId}/note` con exactamente `{"note":"…"}` → 200 `{"id"}`. Sustituye la nota anterior.
- Códigos: 400 payload inválido, 403 sin CSRF o token reutilizado, 404 para alumnos (sesión de código o cuenta con rol `student`), tutores ajenos, IDs de otra familia o actividades inexistentes, 415 si no es JSON (PATCH/PUT), 503 `note_unavailable` si la nota no puede descifrarse (clave distinta, ausente o texto alterado) sin revelar nada.
- CSRF de sesión `academia.activity_csrf` de un solo uso, compartido con la creación y el cambio de estado. `Cache-Control: private, no-store`.

## Claves
- `ProvisionedAcademicCipher` resuelve la clave al primer uso: si existe `ACADEMIA_ACADEMIC_KEYS_JSON` (+ `ACADEMIA_ACADEMIC_ACTIVE_KEY_ID`) se usa esa y solo esa; en `dev|test` con el piloto sintético y sin claves configuradas se usa la clave pública `synthetic_dev_only`, válida únicamente para datos ficticios.
- Una nota cifrada con una clave solo se descifra con esa clave: cambiar la clave del entorno o caer en la clave sintética da 503.

## Interfaz
- Cada actividad guardada tiene «Editar» (título y fecha), «Poner nota»/«Cambiar nota» y «Eliminar» con confirmación en dos pasos («Confirmar borrado»).
- Las actividades con nota muestran «Nota del tutor: …», leída de su endpoint tras cada carga o mutación. Si no se puede leer, se muestra «no disponible» sin romper el panel.

## Aceptación y pruebas
- Unitarias: `ActivityServiceTest` (edición y borrado, campos prohibidos) y `ActivityNoteServiceTest` (longitud, control, campos extra).
- HTTP + PostgreSQL: `ActivityEditHttpTest` cubre edición, borrado con nota en cascada, nota cifrada en BD (ni la fila completa contiene el texto), descifrado solo con la clave del entorno (otra clave o la sintética → 503), 403 sin CSRF o reutilizado, 400/415, 404 para tutor ajeno, cuenta con rol `student`, sesión de alumno e IDs cruzados, sin efectos secundarios. `StudentAccessHttpTest` añade las rutas nuevas a la denegación de sesiones de alumno.
- Smoke PostgreSQL: `activity-db-smoke.php` cubre edición y borrado con aislamiento, rol y revocación.
- Node: contratos de `activities.ts`.
- Playwright React→Symfony→PostgreSQL: crear un examen, editar su fecha, ponerle nota, recargar y verlos; la nota exige CSRF y familia propia; el borrado la elimina.

## Límites
Sin borrar la nota sin borrar la actividad, sin historial de notas, sin acceso del alumno a la nota, sin cambiar tipo/asignatura/alumno/tema, sin datos reales de menores. Siguen pendientes (SPEC-023-B) la custodia real de claves, la rotación con recifrado, el registro de accesos y el borrado en copias de seguridad.
