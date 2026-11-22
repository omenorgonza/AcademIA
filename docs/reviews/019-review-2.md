# PR #19 — Revisión 2: regresión, integración y amenazas

Fecha: 2026-11-22. Segunda lectura diferenciada del primer análisis.

## Criterios y regresión
- Un tutor puede crear deberes y exámenes con un vencimiento válido y asignarlos a un perfil ficticio inscrito. Los estados y fechas son persistentes al recargar la interfaz.
- `GET` y las mutaciones limitan todos los datos a la familia del tutor, verificando rol en el backend. El cliente React nunca selecciona ni altera rol/actor.
- Un alumno autenticado, un tutor de otra familia o una cuenta revocada no pueden leer ni cambiar actividades, aunque conozcan UUID de otros registros.
- Solicitudes sin CSRF se rechazan; JSON extra, fechas como 30 de febrero y títulos HTML se rechazan sin cambiar registros.
- Las fechas de los exámenes no son calificaciones. El cambio a `completed` significa cierre administrativo, no aprobar ni evaluar automáticamente.
- No se modifica el comportamiento de autenticación, invitaciones de tutores, perfiles de alumnos ficticios o catálogo curricular; continúan en regresión.
- Se mantiene la protección de `Cache-Control: private, no-store`, cookies same-origin y un token de sesión para las operaciones mutadoras.
- Las restricciones SQL de `family_id` y `study_enrollment` impiden vínculos cruzados aun si la interfaz se manipula.

## Pruebas comprobadas
- Primera ejecución completa #45052102728: `backend`, `frontend`, `e2e` SUCCESS.
- 115 pruebas de PHP / 198 aserciones, 28 pruebas Node, 17 Playwright Chromium reales.
- Smoke directo PostgreSQL: sin inscripción, acceso entre familias, alumno no guardian, tutor revocado, marcar completo y revertir estado.
- Se requiere un último CI verde sobre el SHA documentado antes de abrir la PR.

## Riesgos abiertos
- El módulo es **solo de desarrollo**, habilitado mediante `APP_ENV=dev/test` y `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`; no autoriza tratamiento de expedientes reales de menores.
- Falta identidad y consentimiento parental verificable, política de retención y borrado, cuotas y registros de auditoría.
- No hay edición/borrado de actividades, recordatorios, calendario de notificaciones ni corrección de exámenes. Se abordarán incrementalmente.
- Los E2E cubren Chromium desktop. Quedan accesibilidad y navegadores adicionales.
- La auditoría intensiva corresponde a #21; #19 incluye las dos revisiones ordinarias.

**Resultado:** segunda revisión favorable dentro de las limitaciones declaradas; pendiente CI final.
