# SPEC-026 · Revisión 1 (agente desarrollador: Claude)

Issue #49 · rama `agente/claude/issue-49` · base `7e21606`.

## Alcance revisado
Migración `Version202612270015.sql`; dominio `CurriculumService`, `CurriculumRepository`, `CurriculumHasDependencies`; `ActivityService`/`ActivityRepository`; persistencia `DbalCurriculumRepository`, `DbalActivityRepository`; `CurriculumController` y `routes.yaml`; frontend `curriculum.ts`, `activities.ts`, `CurriculumPanel.tsx`, `CurriculumEntry.tsx` (nuevo), `ActivityPanel.tsx`, `styles.css`; pruebas y `docs/specs/SPEC-026.md`.

## Decisiones de diseño
- **Archivar en vez de borrar** (`archived_at`). Borrar solo sin dependencias: las FK `ON DELETE CASCADE` existentes (asignatura → inscripción → actividad) borrarían deberes y exámenes en silencio, así que el repositorio lo comprueba antes, con la fila `family` bloqueada (`FOR UPDATE`), en el mismo orden de bloqueo que el resto de mutaciones.
- **Criterio de aceptación «desaparece del selector de actividades»**: las actividades no tenían tema, así que se añade `topic_id` opcional. La FK compuesta incluye `subject_id`, de modo que un tema de otra asignatura o familia se rechaza también en la base de datos. Es `NO ACTION` y no `RESTRICT` porque `RESTRICT` rompería el borrado en cascada de una familia.
- **Compatibilidad**: `topicId` es opcional y va al final; los clientes antiguos (pruebas, smokes, SPEC-028) siguen enviando el payload de siempre. `getCurriculum` trata la ausencia de `archived` como `false`.
- **Estado efectivo**: un elemento es activo si ni él ni sus antecesores están archivados. Se aplica en backend (creación de hijos y actividades → 404) y en los selectores del frontend.
- Para entradas archivadas o inexistentes se responde 404, igual que para referencias ajenas, para no revelar si existe algo.

## Hallazgos y correcciones durante la revisión
1. `UPDATE … CASE WHEN :archived` dependía de cómo infiere PostgreSQL el tipo de un parámetro de texto. Lo cambié por dos `SET` fijos (`COALESCE(archived_at, NOW())` / `NULL`).
2. `snapshot()` usaba `foreach` por referencia; lo cambié por `array_map` para evitar el clásico problema de la referencia que sobrevive.
3. El `archived` de PostgreSQL se lee como `(archived_at IS NOT NULL)::int` y se convierte a `bool` en PHP; así no depende de cómo devuelve PDO los booleanos (`'f'` sería *truthy*).
4. Prueba Node: los arrays creados dentro de `vm` tienen otro prototipo y `deepStrictEqual` fallaría. Los copio con *spread* antes de compararlos.
5. Playwright: nombres aleatorios (`Tema ${n}`, sin «Fracciones», «2 ESO» ni «Matemáticas») para no provocar violaciones de *strict mode* en las pruebas existentes, que comparten `FAMILY_A`; la alerta 409 se busca dentro de la región del catálogo y las opciones del `<select>` con `locator('option')`.
6. Colisiones con `TestCase` revisadas (`recorder`, `untouchable`, `entry`, `mutate`, `catalog`, `catalogState`, `http`, `studentJar`…): ninguna.
7. `StudentAccessHttpTest`: las rutas PATCH/DELETE nuevas entran en la lista de denegación de sesiones de alumno, y la instantánea incluye nombre y estado de archivado de las asignaturas.

## Seguridad y privacidad
- Cada mutación vuelve a comprobar que el tutor es guardian activo de la familia. Los nombres de tabla salen de una lista blanca constante, nunca de la entrada.
- CSRF de un solo uso (`academia.curriculum_csrf`), con JSON estricto y un único cambio por PATCH (sin reasignar padres ni *mass assignment*).
- Los alumnos con sesión de código reciben 404 por `StudentSessionBoundary`; los alumnos con contraseña y los tutores ajenos, 404 en el repositorio.
- Sin datos personales nuevos; fixtures solo con `example.invalid` y `Demo N`.

## Pruebas añadidas o actualizadas
- `backend/tests/Curriculum/CurriculumServiceTest.php`: editar, archivar, restaurar, borrar, propagar conflicto y 10 cambios inválidos.
- `backend/tests/Activities/ActivityServiceTest.php`: `topicId` opcional, `null` o UUID; rechaza formato o posición inválidos.
- `backend/tests/Http/CurriculumEditHttpTest.php` (nuevo, HTTP + PostgreSQL): editar/archivar un tema con la actividad antigua intacta, padres archivados que rechazan hijos, 409 con dependencias y 200 sin ellas, CSRF ausente/falsificado/reutilizado, 400/415, 404 para tutor ajeno, alumno e IDs cruzados, sin efectos secundarios.
- `backend/bin/curriculum-db-smoke.php`: renombrar, archivar, restaurar, 409 y aislamiento.
- `frontend/tests/curriculum.test.mjs` y `activities.test.mjs`: contratos nuevos.
- `frontend/e2e/academia.spec.ts`: el flujo del criterio de aceptación.

## Corrección tras la revisión entre agentes
- **Bloqueante:** `ActivityPanel` tenía su propia copia del catálogo, que se quedaba desactualizada al archivar desde `CurriculumPanel`, así que seguía ofreciendo el tema archivado.
- **Corrección:** `CurriculumPanel` llama a `onCatalogChange` después de cada mutación correcta; `main.tsx` incrementa `catalogVersion` y `ActivityPanel` recarga el catálogo de la familia abierta. Las selecciones de asignatura o tema que ya no están activas se vacían, y se descartan las respuestas de una familia que ya no está seleccionada.
- **Playwright:** ahora se abre Actividades con el tema seleccionado *antes* de archivarlo y se comprueba, sin volver a elegir la familia, que el tema desaparece y la selección vuelve a «Sin tema concreto».

## Evidencia de ejecución
**No hay.** Este entorno no tiene PHP, Docker ni `node_modules`, y la tarea prohíbe comandos de red, así que no he podido ejecutar `php -l`, PHPUnit, `npm run build`, `npm test`, Playwright ni `bash scripts/verify-local.sh`. No afirmo que ninguna prueba pase. La evidencia válida será la ejecución de `checks` (backend, frontend, e2e) sobre el HEAD de la PR o `bash scripts/verify-local.sh` con el commit y la salida registrados.

## Riesgos residuales
- Sin ejecutar: posibles errores de sintaxis o de tipos que solo detectarán `php -l`/`tsc`.
- Borrar una asignatura con inscripciones pero sin actividades también da 409 (decisión conservadora y documentada).
- Restaurar un hijo bajo un padre archivado se permite, pero sigue inactivo hasta restaurar el padre.
- Revisión 2 pendiente (otro agente o el TL).
