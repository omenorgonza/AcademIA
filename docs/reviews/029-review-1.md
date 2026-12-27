# SPEC-029 — Revisión 1 (agente desarrollador)

Fecha: 2026-12-27. Rama `agente/claude/issue-52`. Autor: Claude.

## Alcance revisado
Migración `Version202612270016.sql`; dominio `AcademIA\Exercises` (puerto `ExerciseProvider`, adaptador `OfflineExerciseProvider`, `ExerciseService`, `ExerciseRepository`, `ExerciseAllowance`); `DbalExerciseRepository`, `DbalExerciseAllowance`; `ProvisionedAcademicCipher`; `ExerciseController` y rutas; validación de temas en `CurriculumService`/`DbalCurriculumRepository`; React (`exercises.ts`, `StudentExercises.tsx`, `StudentHome.tsx`, `curriculum.ts`, `CurriculumEntry.tsx`, `CurriculumPanel.tsx`); pruebas PHPUnit, node y Playwright.

## Requisitos frente a criterios de aceptación
| Criterio | Cobertura |
|---|---|
| Puerto | `ExerciseServiceTest`: adaptador offline sustituible, salida estricta (sin `score`/`grade`, campos extra, control, longitudes, modelo). |
| Entrada estricta | Data providers de petición y respuesta; `ExerciseHttpTest::testMutationsNeedSingleUseCsrfAndStrictJson`. |
| Cuota y presupuesto | Unitarias (el proveedor no se llama) y HTTP con PostgreSQL: 429 `daily_quota_exceeded`, 429 `budget_exhausted` y *rollback* de la cuota cuando falla el presupuesto; también en la corrección. |
| Autorización (solo el alumno o su tutor) | Hermano, tutor ajeno, tutor en rutas de alumno, alumno en ruta de tutor, perfil de otra familia: 404 sin efectos. |
| Respuesta cifrada en BD | `answer_ciphertext`/`feedback_ciphertext` empiezan por `ac1:` y no contienen el texto; `ProvisionedAcademicCipherTest`. |
| Playwright | El tutor valida el tema en React; el alumno pide, responde y ve la corrección; el tema pendiente no aparece y la API devuelve 404. |

## Hallazgos y correcciones durante el desarrollo
1. **No había «tema validado» en BD.** `TeachingStatus` solo existía en el dominio. Se añade `study_topic.validated_at`, que el tutor gestiona con `PATCH {validated}` (solo temas; un cambio por petición, como en SPEC-026).
2. **Cifrado sin provisión en CI.** `AcademicFieldCipher` no estaba cableado y la CI no define claves (no podemos tocar `checks.yml`). `ProvisionedAcademicCipher` es perezoso (las rutas que no cifran no fallan), prioriza las claves configuradas y, solo en dev/test con el piloto sintético, usa una clave pública marcada `synthetic_dev_only`. Fuera de ese caso falla cerrado (probado).
3. **Borrado silencioso.** Con `CASCADE` al tema, borrar un tema eliminaría ejercicios. FK `NO ACTION` y nueva dependencia en `DbalCurriculumRepository` → 409 (probado en HTTP).
4. **TOCTOU de elegibilidad.** Se comprueba antes de gastar cuota y se vuelve a comprobar en el `INSERT … SELECT` dentro de la transacción con la fila `family` bloqueada.
5. **Tipos de PostgreSQL.** En `INSERT … SELECT`, un parámetro sin tipo se resuelve como `text` y no entraría en `uuid`. Se añade `CAST(:id AS uuid)`.
6. **Cuota y presupuesto atómicos.** Ambos en una transacción: si el presupuesto falla se revierte la unidad de cuota (probado).
7. **Fugas en la corrección.** Las explicaciones son textos fijos con recuentos; nunca repiten la respuesta del alumno (probado). El cliente rechaza filas con campos inesperados.
8. **Colisiones con TestCase.** Auxiliares: `service`, `explodingProvider`, `stubProvider`, `http`, `guardianJar`, `studentJar`, `csrfHeader`, `decoded`, `propose`, `validate`, `rows`, `assertLimit`, `seedFixtures`, `removeFixtures`. No hay `name`, `run`, `count`, `getName` ni `setUp` sin `parent` problemático.
9. **Regresión SPEC-028.** La lista de denegación del alumno incluye `PATCH … topic {validated}` y `GET …/demo-students/{s}/exercises`; la instantánea de filas incluye `study_exercise`.
10. **Fallo de CI en el primer intento (`ExerciseHttpTest`).** (a) El listener de sesión de Symfony añade `max-age=0, must-revalidate` a las respuestas con sesión, así que la prueba exigía la cadena exacta `private, no-store`. Ahora comprueba las directivas `private` y `no-store` con `hasCacheControlDirective`; el controlador no cambia. (b) En la línea 140 se pasaba el resultado de `studentJar()` por referencia a `propose()` (aviso «Only variables should be passed by reference»); ahora se guarda antes en `$owner`.
11. **Hallazgos de la revisión entre agentes (bloqueantes).** (a) `pendingExercise()`/`saveAnswer()` no volvían a comprobar el tema: tras retirar la validación o archivarlo se podía responder y recibir corrección. Ahora ambos usan la condición `ANSWERABLE` (mismo `PRACTICE` que al proponer y además `x.created_at >= t.validated_at`), también en el `UPDATE` con la familia bloqueada. (b) Renombrar un tema conservaba `validated_at`: ahora `DbalCurriculumRepository::update` lo borra si el nombre cambia (igual tras recortar espacios, se conserva). Como la nueva validación tiene fecha posterior, un ejercicio de «Fracciones» no se corrige contra «Geometría». Pruebas: `testRetiredOrArchivedValidationVoidsPendingExercises` y `testRenamingATopicRequiresValidatingItAgain`. Interfaz: al renombrar un tema validado se avisa de que hay que volver a validarlo.
12. **Segunda ronda de la revisión entre agentes (bloqueantes).** (a) Archivar un tema conservaba `validated_at`, así que restaurarlo reactivaba sus ejercicios pendientes (200 en vez de 404). Ahora archivar un tema borra `validated_at`, y archivar una asignatura o un curso borra la de sus temas (`CLEAR_VALIDATION`); tras restaurar hay que validar de nuevo y la nueva fecha es posterior a los ejercicios antiguos. (b) `exercises()` devolvía `proposed` para ejercicios anulados y la interfaz mostraba un formulario que la API siempre rechazaba. El listado usa la misma condición `CURRENT` que `ANSWERABLE` y devuelve `voided`; el cliente lo acepta (sin respuesta ni corrección) y `StudentExercises` muestra «Ejercicio anulado» sin formulario. Pruebas: `testRetiredOrArchivedValidationVoidsPendingExercises` (archivar y restaurar tema y asignatura), `testListingMarksOnlyCurrentPendingExercisesAsAnswerable` (alumno y tutor), casos `voided` en `tests/exercises.test.mjs` y Playwright (ejercicio anulado sin «Enviar respuesta»). Interfaz: al restaurar se avisa de que hay que volver a validar.

## Privacidad de menores
Solo perfiles `Demo N`; respuesta y corrección cifradas con contexto familia+alumno+campo; `no-store`; nada en logs; familia y alumno derivados de la cuenta; todo tras `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`. Fixtures con `example.invalid`.

## Evidencia de pruebas
**No se ha ejecutado ninguna prueba en este entorno**: no hay PHP, PostgreSQL, Docker ni `node_modules`, y la ejecución de `node --test` necesitaba una aprobación que no estaba disponible. La revisión es estática (lectura del diff, comprobación de firmas, tipos, SQL y nombres). La evidencia válida debe ser `checks` sobre el HEAD de la PR o `bash scripts/verify-local.sh`.

## Riesgos residuales
- La clave `synthetic_dev_only` es pública: en dev/test el cifrado solo demuestra el flujo. Antes de datos reales hay que provisionar claves y auditar.
- Dos respuestas concurrentes al mismo ejercicio reservan presupuesto dos veces (solo una se guarda). Una carrera con la retirada de validación puede consumir una unidad de cuota sin crear ejercicio.
- Si la validación se retira entre la comprobación previa y el `UPDATE` de la respuesta, se reserva un sobre de presupuesto y no se guarda nada (404); el fallo es cerrado.
- El listado muestra los 50 ejercicios más recientes.
- El tutor solo ve los ejercicios por API (sin vista React todavía).
- Las reservas de presupuesto no se liquidan (el adaptador offline no gasta); un proveedor real necesitará el *ledger* de SPEC-022-C.

Pendiente: revisión 2 por otro agente y `checks` en verde.
