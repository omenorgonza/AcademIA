# SPEC-027 · Revisión 1 (agente desarrollador: Claude)

Issue #50 · rama `agente/claude/issue-50` · base `9d1390a`.

## Alcance revisado
Dominio `ActivityRepository`, `ActivityService` (edición/borrado) y `ActivityNoteService` (nuevo); persistencia `DbalActivityRepository` (`update`, `delete`, `hasNote`) y comentarios de `DbalAcademicNoteRepository`/`AcademicNoteRepository`; HTTP `ActivitiesController` (PATCH de edición, DELETE) y `ActivityNoteController` (nuevo, GET/PUT); `routes.yaml`, `services.yaml`; smoke `activity-db-smoke.php`; frontend `activities.ts`, `ActivityPanel.tsx`, `ActivityItem.tsx` (nuevo), `styles.css`; pruebas y `docs/specs/SPEC-027.md`. Sin migraciones: se reutilizan `study_activity` y `study_private_note`.

## Decisiones de diseño
- **Nota en su propio endpoint.** El listado solo devuelve `hasNote` (un `EXISTS`, sin leer el texto cifrado). Así una nota que no se pueda descifrar no tumba el listado, el plan semanal ni el tutor IA, que reutilizan `ActivityService::list`.
- **Edición acotada a título y fecha.** Cambiar asignatura, alumno o tema obligaría a volver a comprobar inscripción, archivado y la FK compuesta de tema; queda fuera, igual que SPEC-026 no permite cambiar de padre. `{"status"}` solo conserva el contrato de SPEC-019; mezclar `status` con la edición da 400.
- **Reutilizar el repositorio de SPEC-023-B** en vez de escribir otro: ya comprueba guardian activo y alumno ficticio *antes* de cifrar o descifrar, bloquea la fila `family` y guarda solo el sobre `ac1:`. Las validaciones de producto (500 caracteres, sin control salvo `\n`, JSON estricto) van en `ActivityNoteService`.
- **Fallo cerrado al descifrar**: `RuntimeException` (clave distinta, ausente o texto alterado) → 503 `note_unavailable` sin eco del contenido.
- **Borrado**: la FK `ON DELETE CASCADE` de `study_private_note` ya elimina la nota. En la interfaz el borrado pide confirmación en dos pasos (sin `window.confirm`, que Playwright descartaría).
- Mutaciones con la fila `family` bloqueada (`FOR UPDATE`) y guardian revalidado, en el mismo orden de bloqueo que el resto del módulo. Columnas del `UPDATE` desde un mapa constante, nunca desde la entrada.
- CSRF de un solo uso `academia.activity_csrf`, compartido con creación y estado.

## Hallazgos y correcciones durante la revisión
1. `ActivityServiceTest` y `TutorServiceTest` tienen clases anónimas que implementan `ActivityRepository`; sin `update`/`delete` habrían dado un error fatal. Añadidos.
2. La validación de título y fecha estaba incrustada en `create`; la extraje a `title()`/`dueDate()` para que edición y creación apliquen exactamente las mismas reglas.
3. `hasNote` se lee como `::int` y se convierte a `bool` en PHP, para no depender de cómo devuelve PDO los booleanos (lección de SPEC-026).
4. `.activity input` fija 20×20 px (pensado para casillas); los campos de edición lo anulan con `.activity-form`.
5. Colisiones con `TestCase`: renombré `state()`→`activityState()` y `activity()`→`activityPath()` por prudencia; el resto (`listed`, `hasNote`, `cipher`, `useKey`, `rebootAndLogin`, `mutate`, `http`, `notes`…) no existe en PHPUnit.
6. La prueba de clave del entorno arranca un kernel nuevo y vuelve a iniciar sesión: `ProvisionedAcademicCipher` guarda la clave resuelta en la instancia del contenedor.
7. Las variables de entorno de clave se restauran en `tearDown` para no afectar a `ExerciseHttpTest`, que usa la clave sintética.

## Seguridad y privacidad
- Solo tutores guardian activos con la cuenta activa leen o escriben notas, y solo de actividades de alumnos `Demo N` registrados. Tutores ajenos, cuentas con rol `student`, IDs de otra familia y actividades inexistentes → 404 indistinguible. Las sesiones de alumno por código → 404 por `StudentSessionBoundary`.
- La nota no aparece en el listado, en logs ni en mensajes de error; `Cache-Control: private, no-store`.
- Sin datos reales: fixtures `example.invalid`, `Demo N`, clave de prueba `str_repeat('k', 32)` evidente y solo en la prueba.

## Pruebas añadidas o actualizadas
- `backend/tests/Activities/ActivityServiceTest.php`: edición (título/fecha), borrado y 10 ediciones inválidas.
- `backend/tests/Activities/ActivityNoteServiceTest.php` (nuevo): recorte, saltos de línea, 500 caracteres multibyte, 8 notas inválidas sin tocar el repositorio.
- `backend/tests/Http/ActivityEditHttpTest.php` (nuevo, HTTP + PostgreSQL): edición y borrado con nota en cascada; nota cifrada (`ac1:<keyId>:`, ni la fila completa contiene el texto); descifrado con la clave del entorno tras reiniciar el kernel; otra clave o la sintética → 503 sin fuga; 403 sin CSRF, falsificado o reutilizado; 400/415; 404 para tutor ajeno, cuenta con rol `student`, sesión de alumno e IDs cruzados; estado intacto tras cada denegación.
- `backend/tests/Http/StudentAccessHttpTest.php`: PATCH de edición, DELETE, GET/PUT de nota en la lista de denegación.
- `backend/bin/activity-db-smoke.php`: edición y borrado con aislamiento, rol y revocación.
- `frontend/tests/activities.test.mjs`: contratos de `editActivity`, `deleteActivity`, `saveActivityNote`, `getActivityNote` y `hasNote`.
- `frontend/e2e/academia.spec.ts`: crear un examen, editar su fecha, ponerle nota y verla tras recargar; 403 sin CSRF, 404 en otra familia; borrado en dos pasos.

## Evidencia de ejecución
**No hay.** Este entorno no tiene PHP, Docker, PostgreSQL ni `node_modules`, y la tarea prohíbe comandos de red, así que no he podido ejecutar `php -l`, PHPUnit, los smokes, `npm run build`, `npm test`, Playwright ni `bash scripts/verify-local.sh`. No afirmo que ninguna prueba pase. La evidencia válida será `checks` (backend, frontend, e2e) sobre el HEAD de la PR o `bash scripts/verify-local.sh` con commit y salida registrados.

## Corrección tras la CI
- `checks` falló solo en `ActivityEditHttpTest::testNoteIsStoredOnlyAsCiphertextAndReadableWithEnvironmentKey`. Con sesión iniciada, el listener de sesión de Symfony añade `max-age=0, must-revalidate` a `Cache-Control`. El controlador era correcto: la prueba comparaba la cabecera exacta. Ahora comprueba las directivas `private` y `no-store`, como `ExerciseHttpTest`. Sin cambios en código de producción.

## Riesgos residuales
- Sin ejecutar: posibles errores de sintaxis o de tipos que solo detectarán `php -l`/`tsc`.
- Las notas se leen una a una (N peticiones por recarga); aceptable para el piloto, no para listas grandes.
- No se puede borrar solo la nota; hay que sustituirla o borrar la actividad.
- Pendientes heredados de SPEC-023-B: custodia real de claves, rotación con recifrado, registro de accesos y borrado en copias.
- Revisión 2 pendiente (otro agente o el TL).
