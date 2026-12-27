# SPEC-032 — Revisión 1 (agente desarrollador)

Fecha: 2026-12-27. Rama `agente/claude/issue-55`. Autor: Claude.

## Alcance revisado
Migración `Version202612270018.sql` (`academic_access_log` + *trigger* de solo añadir); dominio `AcademIA\Privacy` (`AccessLog`, `StudentDataRepository`, `StudentDataService`); `DbalAccessLog`, `DbalStudentDataRepository`; `AcademicReadRecorder` (suscriptor); `StudentPrivacyController`, rutas, CSRF `academia.privacy_csrf` y servicios; `demo-student-route-smoke.php`; React (`student-privacy.ts`, `StudentPrivacyControls.tsx`, `main.tsx`); pruebas PHPUnit, Node y Playwright.

## Requisitos frente a criterios de aceptación
| Criterio | Cobertura |
|---|---|
| La exportación contiene todo y nada ajeno | `testExportContainsEverythingOfTheStudentAndNothingOfOthers`: perfil, inscripción, actividad con nota descifrada, ejercicio con respuesta, corrección e historial, uso, cuenta y código (solo fechas), recurso y registro de accesos. El JSON no contiene ids, notas ni títulos del hermano ni de la otra familia, ni `ac1:`, hashes o contraseñas. La lista de tablas con `student_id` se lee del esquema y debe coincidir con la cubierta. |
| La eliminación no deja huérfanas (BD) | `testErasureLeavesNoRowOfTheStudentAndKeepsEveryoneElse`: 0 filas del alumno en cada tabla con `student_id` (del esquema), ni perfil, ni cuenta de código, ni su membresía; hermano y otra familia con las mismas filas que antes; queda solo la fila `erasure` sin alumno; la sesión del alumno deja de funcionar. |
| Registro en cada lectura | `testEveryAcademicReadIsLoggedOnceAndDeniedReadsAreNot`: 13 lecturas (9 de tutor, 4 de alumno) → 13 filas con alumno, actor, rol y recurso correctos; lecturas denegadas, mutaciones y tokens CSRF no escriben. `testEveryAcademicReadRouteIsRecorded` recorre el enrutador. `testAReadThatCannotBeLoggedIsNotServed`: 503 sin datos. *Trigger*: `UPDATE` rechazado. |
| Permisos y CSRF | Tutor ajeno, familia ajena, perfil de otra familia en la ruta propia, alumno: 404 en exportar y borrar. Sin CSRF o falsificado 403; 415; JSON estricto 400; alias distinto 409 sin borrar; piloto desactivado 404; CSRF de un solo uso. `StudentAccessHttpTest`: rutas nuevas denegadas al alumno y tabla nueva en la instantánea. |
| Playwright | El tutor descarga desde React `academia-demo-N.json` y comprueba nota, respuesta y registro; sin CSRF 403; el botón final solo se habilita con el alias exacto; tras borrar desaparecen el perfil, la exportación, la actividad y su nota, y la sesión del alumno da 401. |

## Decisiones de diseño
1. **Registro en un único punto.** Un suscriptor de `kernel.response` con un mapa ruta → recurso evita tocar ocho controladores y olvidar alguno; la prueba del enrutador obliga a registrar las rutas GET nuevas.
2. **Fail-closed.** Si la inserción falla o no escribe exactamente una fila, el cliente recibe 503 en lugar de los datos. El error se registra con `SafeLogger`, sin texto de la excepción.
3. **El rol no lo elige el cliente.** Sale de `family_membership` (tutor) o de `student_access_account` (alumno); en las rutas del alumno, familia y alumno también.
4. **Borrar el alumno borra su registro.** FK compuesta con `ON DELETE CASCADE`: tras la eliminación ninguna fila apunta al alumno. La familia conserva una fila `erasure` con el tutor y la fecha, sin `student_id`, como evidencia. El tutor puede descargar antes la exportación, que incluye el registro.
5. **Confirmación por alias.** Evita borrados por un clic o un CSRF robado de otra pestaña; el servidor compara con `hash_equals` contra el perfil guardado.
6. **Orden del borrado.** Membresías → `user_id` del perfil a `NULL` → cuentas de código → `academic_resource` (FK sin cascada) → perfil (cascada del resto) → fila `erasure`. Todo en una transacción tras bloquear `family`, como el resto de mutaciones.
7. **Exportación mínima en credenciales.** De los códigos solo salen las fechas; ni hashes ni quién los emitió. El correo del actor solo aparece si es tutor.

## Hallazgos y correcciones durante el desarrollo
1. El test existente «guardian creates and deletes synthetic student» usaba `getByRole('button', { name: 'Eliminar' })`, que por subcadena coincidiría también con «Eliminar todos los datos de Demo 17»: se añade `exact: true`.
2. El *trigger* de solo añadir habría roto el `SET NULL` del actor al borrar o rotar cuentas: se permite solo ese cambio exacto (como en SPEC-030).
3. `information_schema` puede ordenar según la intercalación del servidor: la lista de tablas se ordena en PHP.
4. El `DELETE` de SPEC-017 se mantiene (409 con datos asociados) para no romper `demo-student-db-smoke.php` ni el contrato existente; la eliminación completa es una ruta nueva y explícita.
5. Colisiones con `TestCase`: auxiliares `prepareStudentData`, `saveNote`, `studentTables`, `studentRows`, `logRows`, `unblockAccessLog`, `studentPath`, `http`, `guardianJar`, `studentJar`, `csrfHeader`, `decoded`, `seedFixtures`, `removeFixtures`, `privacyService`, `invalidConfirmations`; ninguno coincide. El repositorio falso usa `ArrayObject` (sin propiedades promovidas por referencia).
6. El *trigger* de prueba que bloquea el registro se elimina también en `tearDown`, por si la prueba falla a mitad.

## Correcciones tras la revisión 2 (primera ronda)
1. **Bloqueante — `?studentId` falseaba el alumno de una nota.** `COALESCE` daba prioridad al `studentId` de la consulta sobre el dueño de la actividad. Ahora `DbalAccessLog` elige una sola fuente: dueño de la actividad de la ruta, si no del recurso de la ruta, y solo si no hay ninguna, el perfil indicado. Un id ajeno o desconocido sigue quedando `NULL`.
2. **Bloqueante — `resource_access` sin alumno.** `AcademicReadRecorder` pasa `resourceId` y el alumno se toma de `academic_resource.student_id` en la misma familia. Así la lectura sale en la exportación y se borra con el alumno (FK con cascada).
3. Pruebas: la fila `resource_access` del recorrido de 13 lecturas espera ahora `S1`; nueva `testOwnerOfTheReadActivityOrResourceWinsOverAQueryStudentId` lee la nota y el recurso de Demo 1 con `?studentId=<Demo 2>`, comprueba en BD que ambas filas son de Demo 1 y que aparecen en su exportación y no en la del hermano.

## Compatibilidad
- Todas las lecturas académicas existentes escriben ahora una fila; su respuesta no cambia salvo si el registro falla (503). Borrar familia, perfil o cuenta sigue funcionando (cascada y `SET NULL`), así que la limpieza de las demás pruebas no cambia.
- El artículo de cada perfil gana un grupo con dos botones; el `role="status"` nuevo solo aparece tras exportar o al fallar el borrado.
- Rutas nuevas con su patrón UUID; ninguna existente cambia de método ni de respuesta.

## Evidencia de pruebas
**No se ha ejecutado ninguna prueba en este entorno**: no hay PHP, PostgreSQL ni Docker, y `node --test` y `git` requerían aprobaciones no disponibles en esta sesión. La revisión es estática (lectura del diff, firmas, tipos, SQL, nombres y localizadores). La evidencia válida debe ser `checks` sobre el HEAD de la PR o `bash scripts/verify-local.sh`.

## Riesgos residuales
- Las copias de seguridad no se borran y el registro no tiene purga automática (retención pendiente).
- Las lecturas de toda la familia (lista de alumnos, catálogo, lista de actividades, plan sin filtro) se registran sin alumno y no salen en su exportación.
- El registro añade una escritura por lectura; sin paginación ni límites en la exportación.
- Clave `synthetic_dev_only` pública en dev/test: el cifrado solo demuestra el flujo; si una nota no se puede descifrar, la exportación da 500.

Pendiente: revisión 2 por otro agente y `checks` en verde.
