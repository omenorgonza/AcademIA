# SPEC-032 — Privacidad: exportar y eliminar los datos de un alumno ficticio, y registro de accesos

## Objetivo
SPEC-023-B dejó pendientes la exportación, la eliminación y el registro de accesos (issue #23, roadmap V1). Esta SPEC los cubre para perfiles `Demo N`, solo con `APP_ENV=dev|test` y `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`. Sigue sin haber datos reales de menores.

## Registro de accesos
- Migración `Version202612270018.sql`, idempotente: `academic_access_log` (`family_id`, `student_id` o `NULL` en lecturas de toda la familia, `actor_id`, `actor_role` `guardian|student`, `resource`, `accessed_at`). **Nunca** guarda contenido, consultas, respuestas ni notas.
- Solo se añaden filas: un *trigger* impide reescribirlas, salvo el `ON DELETE SET NULL` del actor (cuenta borrada o código rotado).
- `AcademicReadRecorder` (suscriptor `kernel.response`) escribe una fila por cada lectura correcta (GET 2xx) de las rutas académicas: perfiles ficticios, catálogo, actividades, nota, plan semanal, acceso a recurso, ejercicios, progreso, exportación y las cuatro rutas del alumno. El rol sale de la membresía o de la cuenta de código, nunca de la petición. El alumno de una nota o de un recurso es siempre el dueño de esa actividad o recurso, aunque la consulta traiga otro `studentId`.
- *Fail-closed*: si no se puede escribir, la respuesta se sustituye por 503 `access_log_unavailable` y los datos no salen.
- Una prueba recorre el enrutador: toda ruta GET bajo `/api/families/` o `/api/student/` debe estar en `AcademicReadRecorder::ROUTES`.

## Exportación
- `GET /api/families/{f}/demo-students/{s}/export`: solo un tutor activo de la familia y perfil demo. JSON `academia-student-export/1` como adjunto, `private, no-store`.
- Contiene, descifrado: perfil y fecha de registro, cuenta y códigos de acceso (solo fechas; nunca hashes ni el emisor), inscripciones, actividades con su nota, ejercicios con respuesta, corrección e historial de revisiones (con el correo del tutor revisor), uso diario de ejercicios, recursos académicos y el registro de accesos del alumno (correo del tutor; el alumno sin dirección).
- Cada consulta va atada a `(familia, alumno)` tras comprobar al tutor; no aparece nada de hermanos ni de otras familias.

## Eliminación
- `POST /api/families/{f}/demo-students/{s}/erasure` con `{"confirm":"Demo N"}` (el alias escrito por el tutor) y CSRF de un solo uso `academia.privacy_csrf` (`GET /api/auth/privacy-csrf`). 200 `{erased:true}`.
- En una transacción que bloquea primero la fila `family`: borra las membresías del alumno y sus cuentas de código, sus recursos académicos y el perfil; la cascada elimina registro demo, inscripciones, actividades, notas, ejercicios, revisiones, uso, códigos y registro de accesos del alumno.
- La familia conserva una fila `erasure` (tutor y fecha) **sin** referencia al alumno.
- El `DELETE` de SPEC-017 no cambia (sigue respondiendo 409 si hay datos asociados).
- Códigos: 400 JSON o confirmación inválidos; 403 sin CSRF o reutilizado; 404 alumno, tutor ajeno, familia o perfil ajenos, piloto desactivado; 409 `confirmation_mismatch`; 415 sin JSON o cuerpo > 1 KiB.

## Interfaz
En cada perfil ficticio, grupo «Privacidad de Demo N»: «Exportar datos de Demo N» descarga `academia-demo-n.json`; «Eliminar todos los datos de Demo N» pide escribir «Demo N» y solo entonces habilita «Eliminar definitivamente».

## Pruebas
- Unitarias: `StudentDataServiceTest` (ids, confirmación estricta, nada llega al almacenamiento si la entrada es inválida).
- HTTP + PostgreSQL: `StudentPrivacyHttpTest` (exportación completa sin datos ajenos ni cifrados; tras borrar, ninguna tabla con `student_id` conserva filas del alumno, ni su cuenta, comprobado en BD y con la lista de tablas sacada del esquema; hermano y otra familia intactos; permisos, CSRF, JSON estricto, piloto; una fila por lectura y ninguna en lecturas denegadas; *trigger*; 503 si el registro falla; cobertura de rutas). `StudentAccessHttpTest` añade las rutas nuevas y la tabla a la instantánea.
- Node: `tests/student-privacy.test.mjs`. Playwright: el tutor exporta desde React, comprueba el fichero y borra con la confirmación; después nada es accesible y la sesión del alumno termina.

## Fuera de alcance y pendientes
Borrado en copias de seguridad, retención automática y purga del registro, exportación de la familia completa, consulta del registro desde la interfaz, custodia real de claves y consentimiento verificable. Cierra la parte de exportación, eliminación y registro de accesos de la issue #23.
