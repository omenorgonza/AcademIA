# SPEC-030 — Progreso del alumno y revisión del tutor

## Objetivo
Criterio V1: «Registro de avances, posibilidad de revisión por tutor». Con los ejercicios (SPEC-029) y las notas (SPEC-027), el tutor ve la evolución del alumno ficticio y puede confirmar o anular cada corrección automática; el alumno ve su progreso y la decisión del tutor. Sigue siendo un piloto con perfiles `Demo N`, solo con `APP_ENV=dev|test` y `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`. **Nunca hay nota automática**: el progreso cuenta criterios conseguidos.

## Modelo
- Migración `Version202612270017.sql`, idempotente.
- `study_exercise_review` (solo se añaden filas): `decision` `confirmed|overridden`, `comment_ciphertext` (cifrado autenticado, contexto familia + alumno + campo `exercise_review`), `reviewer_id` y `created_at`. La revisión más reciente es la vigente; las anteriores forman el historial.
- FK compuesta `(family_id, student_id, exercise_id)` → `study_exercise` con `ON DELETE CASCADE` (restricción única nueva `uq_study_exercise_owner`): la revisión no puede apuntar al ejercicio de otro alumno ni de otra familia.
- `reviewer_id` → `app_user` con `ON DELETE SET NULL`: si se borra la cuenta, la revisión, su decisión y su fecha se conservan.
- Un *trigger* impide reescribir revisiones (`UPDATE` → error), salvo el `SET NULL` del revisor.
- `CHECK`: anular (`overridden`) exige comentario.
- Máximo 20 revisiones por ejercicio (409 `review_limit_reached`).

## Agregación (`ProgressAggregator`, pura)
- `exercises`: `proposed`, `answered`, `voided`, `reviewed`, `overridden`, `criteriaMet`, `criteriaTotal`.
- `topics`: lo mismo por tema con ejercicios, ordenado por asignatura y tema.
- `weeks`: respondidos y criterios por semana ISO (lunes, UTC); las 8 más recientes con datos.
- `activities`: deberes y exámenes `completed/total`. Solo el tutor recibe `withNote` (actividades con nota SPEC-027); el alumno no sabe ni cuántas notas hay.
- Una corrección **anulada** por el tutor cuenta como revisada y anulada, y sus criterios automáticos dejan de contar.

## API
- `GET /api/student/progress`: progreso propio; familia y alumno salen de la sesión.
- `GET /api/families/{f}/demo-students/{s}/progress`: solo un tutor activo de la familia y perfil demo.
- `POST /api/families/{f}/demo-students/{s}/exercises/{id}/review` con `{"decision":"confirmed"}` o `{"decision":"confirmed|overridden","comment":"1–500"}` → 201 `{id}`. El comentario sigue las reglas de la nota de SPEC-027 (saltos de línea sí; `\r` y otros caracteres de control no).
- CSRF de sesión `academia.progress_csrf` (`GET /api/auth/progress-csrf`), de un solo uso.
- Listados de ejercicios (SPEC-029): cada ejercicio incluye `review` (`{decision, comment, reviewedAt}` o `null`). Solo en la ruta del tutor, `reviews`: historial completo, el más reciente primero, con `reviewer` (correo de la cuenta del tutor o `null` si se borró). El alumno nunca ve quién revisó.
- Códigos: 400 JSON o entrada inválidos; 403 sin CSRF o reutilizado; 404 ejercicio sin responder, ajeno, de otro perfil o familia, tutor ajeno, alumno en rutas de tutor o tutor en la ruta de alumno, piloto desactivado; 409 tope de revisiones; 415 sin JSON o cuerpo > 8 KiB. Siempre `private, no-store`.

## Interfaz
- Tutor: en cada perfil ficticio, «Ver progreso de Demo N» abre el resumen, el progreso por tema y por semana y los ejercicios respondidos con su corrección. Cada uno tiene «Decisión de la revisión» (Confirmar / Anular la corrección), «Comentario para el alumno (se guarda cifrado)», «Guardar revisión» y el «Historial de revisiones».
- Alumno: sección «Tu progreso», que se recarga al responder o marcar deberes; en cada ejercicio revisado, nota «Revisión del tutor» con la decisión y el comentario.

## Pruebas
- Unitarias: `ProgressAggregatorTest` (datos ficticios: criterios por tema y semana, anuladas excluidas, ventana de 8 semanas, notas ocultas al alumno) y `ProgressServiceTest` (entrada estricta, comentario obligatorio al anular, ids, denegación sin tocar el almacenamiento).
- HTTP + PostgreSQL: `ProgressHttpTest` (dos tutores revisan y queda la trazabilidad; comentario cifrado en BD; el alumno ve el progreso actualizado sin el revisor ni el historial; *trigger* de solo añadir; borrar la cuenta del revisor conserva la revisión; permisos entre familias, hermanos y perfiles; ejercicio sin responder; piloto desactivado; CSRF de un solo uso, JSON estricto y tope de 20). `StudentAccessHttpTest` añade las rutas nuevas a la denegación del alumno y la tabla a la instantánea.
- Node: `tests/progress.test.mjs` y casos SPEC-030 en `tests/exercises.test.mjs`.
- Playwright: el alumno responde y ve su progreso; el tutor abre el progreso en React, anula la corrección con un comentario y ve el historial; el alumno recarga y ve la decisión y el progreso actualizado; rutas de tutor denegadas al alumno, familia ajena y CSRF.

## Fuera de alcance
Notas o calificaciones automáticas, edición o borrado de revisiones, revisión de ejercicios sin responder, exportes, datos reales de menores. Siguen pendientes la custodia real de claves y el registro de accesos (SPEC-023-B).
