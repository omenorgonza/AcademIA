# SPEC-026 — Catálogo: editar y archivar cursos, asignaturas y temas

## Objetivo
SPEC-018 dejó el catálogo en modo crear/leer. El tutor necesita corregir nombres y retirar cursos, asignaturas y temas sin romper deberes, exámenes ni la planificación semanal que dependen de ellos. Sigue siendo un piloto con perfiles ficticios (`Demo N`), deshabilitado en producción igual que SPEC-018.

## Modelo
- `study_course`, `study_subject` y `study_topic` ganan `archived_at TIMESTAMPTZ NULL`. Archivar es reversible y no borra nada.
- `study_activity` gana `topic_id UUID NULL`, con FK compuesta `(family_id, subject_id, topic_id) → study_topic(family_id, subject_id, id)`: el tema debe ser de la misma familia **y** de la misma asignatura que la actividad. La FK es `NO ACTION` (no `RESTRICT`) para que borrar una familia en cascada siga funcionando en una sola sentencia.
- Migración `Version202612270015.sql`, idempotente (se reaplica en cada `migrate.php`).

## API
- `GET /api/families/{familyId}/curriculum`: cada curso, asignatura y tema incluye `archived: bool`. Los archivados siguen apareciendo para que el historial sea legible.
- `PATCH /api/families/{familyId}/curriculum/{kind}/{id}` (`kind=course|subject|topic`), JSON con **exactamente un** cambio:
  - `{"name":"Nuevo nombre"}`: mismas reglas de nombre que SPEC-018.
  - `{"archived":true}` / `{"archived":false}`: archivar / restaurar. Archivar dos veces conserva la primera fecha.
  - No se puede cambiar de padre (`courseId`/`subjectId`) ni enviar campos extra → 400.
- `DELETE /api/families/{familyId}/curriculum/{kind}/{id}` sin cuerpo: solo si no hay dependencias.
  - Curso: ninguna asignatura (activa o archivada).
  - Asignatura: ningún tema, inscripción ni actividad.
  - Tema: ninguna actividad que lo referencie.
  - Si hay dependencias → **409** `{"error":"has_dependencies"}` y no se borra nada (las FK en cascada borrarían actividades en silencio; por eso se comprueba antes, con la fila de familia bloqueada).
- `POST /api/families/{familyId}/activities` admite un `topicId` opcional al final (UUID o `null`). Los clientes antiguos que no lo envían siguen funcionando. La lista de actividades del tutor devuelve `topicId` (o `null`).
- Códigos: 200 en edición/borrado, 400 payload inválido, 403 sin CSRF o token reutilizado, 404 para alumnos, tutores ajenos, referencias de otra familia o elementos inexistentes, 409 con dependencias, 415 si no es JSON (PATCH).
- CSRF de sesión `academia.curriculum_csrf` de un solo uso, igual que la creación.

## Reglas de archivado
- Un elemento está **activo** si ni él ni sus antecesores están archivados (tema → asignatura → curso).
- No se pueden crear asignaturas bajo un curso archivado, ni temas o inscripciones bajo una asignatura inactiva (404).
- No se pueden crear actividades en una asignatura inactiva ni con un tema inactivo (404).
- Las actividades ya existentes no cambian: siguen listadas para el tutor y el alumno, siguen en el plan semanal y se pueden marcar como hechas.

## Interfaz
- En «Cursos y temarios guardados», cada curso, asignatura y tema tiene «Editar», «Archivar»/«Restaurar» y «Eliminar». Los archivados se muestran con «(archivado)».
- Los selectores de creación (catálogo y actividades) solo ofrecen elementos activos. El formulario de actividades tiene un selector «Tema (opcional)».
- Las actividades guardadas muestran «Tema: …», con «(archivado)» si procede.

## Aceptación y pruebas
- Unitarias: `CurriculumServiceTest` (editar, archivar, borrar, conflicto, payloads inválidos) y `ActivityServiceTest` (`topicId`).
- Funcionales HTTP + PostgreSQL: `CurriculumEditHttpTest` (editar, archivar, borrar sin dependencias, 409 con dependencias, 403/404 entre roles y familias, CSRF de un solo uso, JSON estricto). `StudentAccessHttpTest` añade las rutas nuevas a la lista de denegación de alumnos.
- Smoke PostgreSQL: `curriculum-db-smoke.php` cubre renombrar, archivar, restaurar y borrar con aislamiento.
- Node: contratos de `curriculum.ts` y `activities.ts`.
- Playwright React→Symfony→PostgreSQL: editar un tema, archivarlo, comprobar que desaparece del selector de actividades y que la actividad antigua sigue visible; el borrado con dependencias se rechaza.

## Límites
Sin borrado en cascada, sin mover elementos entre padres, sin edición de inscripciones (se gestionan como en SPEC-018). Sin datos reales de menores.
