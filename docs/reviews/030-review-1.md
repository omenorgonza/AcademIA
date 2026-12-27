# SPEC-030 — Revisión 1 (agente desarrollador)

Fecha: 2026-12-27. Rama `agente/claude/issue-53`. Autor: Claude.

## Alcance revisado
Migración `Version202612270017.sql`; dominio `AcademIA\Progress` (`ProgressAggregator`, `ProgressRepository`, `ProgressService`, `ReviewLimitReached`); `DbalProgressRepository`; `DbalExerciseRepository` (revisión vigente e historial en los listados, constantes `CURRENT` y `GUARDIAN` reutilizadas); `ProgressController`, rutas y CSRF `academia.progress_csrf`; React (`progress.ts`, `exercises.ts`, `ProgressSummaryView.tsx`, `StudentProgressPanel.tsx`, `StudentExercises.tsx`, `StudentHome.tsx`, `main.tsx`); pruebas PHPUnit, Node y Playwright.

## Requisitos frente a criterios de aceptación
| Criterio | Cobertura |
|---|---|
| Agregación con datos ficticios | `ProgressAggregatorTest`: criterios por tema y por semana ISO, anuladas excluidas de los criterios, ventana de 8 semanas, historial vacío, notas ocultas al alumno. `ProgressHttpTest` comprueba los mismos totales sobre PostgreSQL. |
| Revisión del tutor con trazabilidad | `ProgressHttpTest`: dos tutores revisan (confirmar y anular); historial con revisor, fecha y decisión; comentario solo cifrado (`ac1:`) en BD; `UPDATE` rechazado por el *trigger*; borrar la cuenta del revisor conserva la revisión (`reviewer: null`). |
| Permisos | Tutor ajeno, familia ajena, perfil hermano, perfil de otra familia, ejercicio sin responder, alumno en rutas de tutor, tutor en la ruta de alumno, piloto desactivado: 404 sin filas nuevas. CSRF de un solo uso, JSON estricto (sin `score`, sin `studentId`) y tope de 20 revisiones (409). `StudentAccessHttpTest` añade las tres rutas nuevas y la tabla a la instantánea. |
| Playwright | El alumno responde y ve «Tu progreso»; el tutor abre «Ver progreso de Demo N», anula la corrección con un comentario y ve el historial; el alumno recarga y ve la decisión, el comentario y el progreso actualizado, sin el correo del revisor. |

## Decisiones de diseño
1. **Revisión = nueva fila, nunca edición.** La vigente es la más reciente (`created_at` con `clock_timestamp()`); así hay historial completo sin columnas de auditoría aparte.
2. **«Anular» exige explicación.** Se comprueba en el servicio, en el cliente y con un `CHECK` en BD.
3. **Anular no inventa una nota.** La corrección anulada sale de `criteriaMet/criteriaTotal` y se cuenta en `overridden`; no hay campo de calificación en ningún sitio (el cliente rechaza claves desconocidas en el primer nivel del resumen).
4. **Aislamiento por FK compuesta.** `(family_id, student_id, exercise_id)` → `study_exercise`: la BD no admite una revisión del ejercicio de otro alumno aunque el código fallara.
5. **Privacidad.** El alumno recibe solo la revisión vigente, sin revisor ni historial, y no sabe si hay notas privadas (`withNote` solo para el tutor). La retroalimentación se descifra únicamente para contar criterios y no sale del repositorio.
6. **Bloqueo.** `saveReview` bloquea la fila `family` y vuelve a comprobar el tutor dentro de la transacción (mismo orden que el resto de mutaciones); el tope de 20 no tiene carrera.

## Hallazgos y correcciones durante el desarrollo
1. El *trigger* de solo añadir habría roto el `ON DELETE SET NULL` del revisor (la acción referencial es un `UPDATE`). Se permite solo ese cambio exacto; prueba `testReviewHistoryIsAppendOnlyAndSurvivesTheReviewerAccount`.
2. La FK compuesta necesitaba una clave única en `study_exercise`: se añade `uq_study_exercise_owner` con un bloque `DO` idempotente, como en la migración 015.
3. El formulario de revisión borraba el comentario aunque la petición fallara: `run()` devuelve ahora si tuvo éxito.
4. El listado del tutor podría mostrar una revisión vigente sin historial: el cliente exige que `review` y `reviews` sean coherentes.
5. Colisiones con `TestCase` (PHPUnit 13): auxiliares `review`, `propose`, `answeredExercise`, `studentPath`, `rows`, `http`, `guardianJar`, `studentJar`, `csrfHeader`, `decoded`, `calls`, `service`, `fact`, `invalidReviews`, `seedFixtures`, `removeFixtures`. Ninguno coincide con métodos de `TestCase`. Se evitó una propiedad promovida por referencia en el repositorio falso (se usa `ArrayObject`).
6. Node carga cada `.ts` por separado (sin resolver imports): `progress.ts` no importa nada en tiempo de ejecución.

## Compatibilidad
- Los listados de ejercicios de SPEC-029 ganan `review` (y `reviews` para el tutor); no se quita ni cambia ningún campo. Los fixtures de `tests/exercises.test.mjs` se actualizan con `review: null`.
- El artículo de cada perfil ficticio gana la clase `activity-managed` (solo `flex-wrap`) y un botón; ningún localizador existente coincide con «Ver progreso de…» ni hay nuevos `role="status"` dentro.
- Borrar familia o perfil sigue en cascada (perfil → inscripción → ejercicio → revisión).

## Evidencia de pruebas
**No se ha ejecutado ninguna prueba en este entorno**: no hay PHP, PostgreSQL ni Docker, y `node --test` requería una aprobación no disponible en esta sesión. La revisión es estática (lectura del diff, firmas, tipos, SQL, nombres y localizadores). La evidencia válida debe ser `checks` sobre el HEAD de la PR o `bash scripts/verify-local.sh`.

## Riesgos residuales
- La clave `synthetic_dev_only` es pública en dev/test: el cifrado del comentario solo demuestra el flujo.
- Si una retroalimentación no se puede descifrar (otra clave), el progreso da 500, igual que el listado de SPEC-029.
- El tutor ve el correo de la cuenta del otro tutor de la familia en el historial (dato de adulto, misma familia).
- El progreso recorre todos los ejercicios del alumno (máx. 10 nuevos al día); sin paginación.
- Las semanas se calculan en UTC.

Pendiente: revisión 2 por otro agente y `checks` en verde.
