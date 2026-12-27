# SPEC-029 — Ejercicios formativos: el tutor IA propone, el alumno responde y recibe corrección explicable

## Objetivo
Roadmap V1 #22. El alumno ficticio (sesión SPEC-028) practica **solo** temas impartidos y validados por su tutor y recibe *feedback* formativo que explica cada criterio. **Nunca hay nota automática.** Sigue siendo un piloto con perfiles `Demo N`, detrás de `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes` y `APP_ENV` dev/test.

## Modelo
- `study_topic.validated_at TIMESTAMPTZ NULL`: el tutor marca el tema como «impartido y validado». Validar dos veces conserva la primera fecha; retirar la validación la borra. **Renombrar un tema** con otro nombre también la borra: es contenido nuevo y hay que volver a validarlo.
- Un ejercicio pendiente solo se puede responder si el tema sigue siendo practicable (validado, activo hasta el curso, alumno inscrito) **y** el ejercicio se propuso con la validación vigente (`created_at >= validated_at`). Si se retira la validación, se archiva o se renombra el tema, los ejercicios pendientes se anulan aunque luego se vuelva a validar. **Archivar** un tema, o la asignatura o el curso que lo contienen, también borra `validated_at`: al restaurarlo hay que volver a validarlo y los ejercicios anteriores siguen anulados.
- Estado de cada ejercicio en los listados: `answered`, `proposed` (pendiente y respondible) o `voided` (pendiente pero anulado; sin respuesta ni corrección y sin formulario en la interfaz).
- `study_exercise`: enunciado, pista y modelo en claro (vienen del catálogo y de plantillas fijas); **respuesta y corrección solo como cifrado autenticado** (`SodiumAcademicFieldCipher`, contexto familia + alumno + campo `exercise_answer` / `exercise_feedback`). FK compuesta al tema (misma familia y asignatura, `NO ACTION`) y a la inscripción (`CASCADE`). Una respuesta por ejercicio.
- `tutor_exercise_usage`: cuota diaria por alumno (máx. 10 ejercicios nuevos/día UTC).
- Presupuesto: cada propuesta y cada corrección reservan un sobre de 2048 tokens y 5 céntimos en `tutor_daily_budget` (tope familiar compartido con SPEC-022: 100 000 tokens y 1000 céntimos/día). Cuota y presupuesto se reservan en **una transacción** (fila `family` bloqueada primero); si uno falla, no se consume nada.
- Migración `Version202612270016.sql`, idempotente.

## Puerto
`ExerciseProvider::propose(topicName)` → `{prompt, hint, model}` y `review(topicName, prompt, answer)` → `{criteria:[{criterion, met, explanation}], nextStep, model}`. El adaptador actual `OfflineExerciseProvider` **no es un LLM**: plantillas fijas y tres criterios transparentes (desarrollo ≥ 12 palabras, ejemplo, relación con el tema). Las explicaciones no repiten la respuesta del alumno. `ExerciseService` rechaza cualquier salida con campos extra (p. ej. `score`/`grade`), vacía, larga, con caracteres de control o con identificador de modelo raro.

## API
- `PATCH /api/families/{f}/curriculum/topic/{id}` `{"validated":true|false}` (CSRF de catálogo). Solo temas; en cursos o asignaturas → 400. El catálogo devuelve `validated` en cada tema.
- `GET /api/student/exercises` → `{topics:[{id,name,subjectName}], exercises:[…]}`. Temas: validados, no archivados (ni tema, ni asignatura, ni curso) y de asignaturas en las que el alumno está inscrito.
- `POST /api/student/exercises` `{"topicId": uuid}` exacto → 201 `{id}`.
- `POST /api/student/exercises/{id}/answer` `{"answer": "1–1000 caracteres"}` exacto → 200 `{id}`.
- `GET /api/families/{f}/demo-students/{s}/exercises` → solo un tutor activo de esa familia y perfil demo.
- Familia y alumno siempre se derivan de la cuenta en servidor. CSRF de alumno `academia.student_csrf` de un solo uso. Siempre `private, no-store`.
- Códigos: 400 JSON/entrada inválidos; 403 sin CSRF o reutilizado; 404 tema no validado/archivado/ajeno/no inscrito, ejercicio ajeno, ya respondido o anulado por un cambio en la validación del tema, tutor en rutas de alumno o alumno en rutas de tutor; 415 sin JSON o cuerpo > 8 KiB; 429 `daily_quota_exceeded` / `budget_exhausted`.
- Un tema con ejercicios no se puede eliminar (409), solo archivar.

## Cifrado
`ProvisionedAcademicCipher` resuelve la clave al primer uso: si hay `ACADEMIA_ACADEMIC_KEYS_JSON`, se usa siempre. Si no, **solo** en dev/test con el piloto sintético activo, usa una clave pública marcada `synthetic_dev_only` (protege únicamente datos ficticios). Fuera de ese caso falla cerrado.

## Interfaz
- Catálogo: botón «Impartido y validado» / «Quitar validación» en cada tema y marca «(validado)».
- Sesión de alumno: sección «Practicar» con selector «Tema para practicar», «Pedir ejercicio», campo «Tu respuesta» y «Corrección formativa» con cada criterio (✔ Conseguido / ✎ Por mejorar) y el siguiente paso.

## Pruebas
- Unitarias: `ExerciseServiceTest` (puerto offline, entrada estricta, cuota, presupuesto, denegación, salida maliciosa), `ProvisionedAcademicCipherTest`, casos `validated` en `CurriculumServiceTest`.
- HTTP + PostgreSQL: `ExerciseHttpTest` (flujo completo, cifrado en BD, temas no elegibles, alumno hermano, tutor ajeno, tutor en rutas de alumno, cuota y presupuesto con rollback, CSRF y JSON estricto, 409 al borrar tema usado, respuesta pendiente rechazada tras retirar la validación, archivar o renombrar el tema, también tras restaurar el tema o su asignatura; estado `voided` en el listado del alumno y del tutor). `StudentAccessHttpTest` añade las rutas nuevas de tutor a la denegación del alumno.
- Node: `tests/exercises.test.mjs` y caso SPEC-029 en `tests/curriculum.test.mjs`.
- Playwright: el tutor valida un tema en React; el alumno lo pide, responde y ve la corrección; un tema no validado no aparece y la API lo rechaza (404); tras retirar la validación, el ejercicio pendiente se muestra anulado y sin formulario.

## Fuera de alcance
Proveedor LLM real (sigue la puerta de SPEC-021), vista del tutor en React (hay API), reintentos o edición de respuestas, notas o calificaciones, datos reales.
