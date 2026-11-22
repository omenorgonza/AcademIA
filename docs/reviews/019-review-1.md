# PR #19 — Revisión 1: diseño, arquitectura y seguridad

Fecha: 2026-11-22. Especificación: SPEC-019.

## Revisión de implementación
- `ActivityService` valida entradas estrictas en el dominio: campos exactos, UUID para referencia de alumno y asignatura, tipo `assignment|exam`, título 1–100 caracteres y fecha calendario real 2020–2100.
- `ActivityRepository` mantiene el contrato de aplicación desacoplado del framework, con un adaptador DBAL por separado para PostgreSQL.
- El repositorio exige un guardian activo dentro de la familia antes de leer, crear o cambiar estados; en escrituras revalida permisos dentro de una transacción y adquiere un bloqueo de familia.
- La creación solo permite alumnos `Demo N` de la misma familia previamente inscritos en la asignatura. PostgreSQL refuerza el invariante con FK compuesta `(family_id, subject_id, student_id)` a la tabla de inscripciones.
- `PATCH` cambia el estado exclusivamente entre `pending` y `completed`; gestiona `completed_at` de forma atómica, conservándolo al repetir el estado completado y borrándolo al revertir. No introduce notas académicas.
- El controlador Symfony valida sesión autenticada, `APP_ENV=dev|test`, bandera explícita de alumnos sintéticos, CSRF de sesión dedicado y cuerpo JSON estricto. No acepta actores o roles suministrados por el cliente.
- React filtra alumnos por vínculo de asignatura, muestra la fecha y los estados, y vuelve a consultar PostgreSQL vía API después de cada cambio. No se almacena información real de menores.

## Observaciones y correcciones
- Se sustituyó la reutilización del mismo parámetro preparado `:status` por nombres distintos para compatibilidad con el controlador DBAL/PostgreSQL.
- Se corrigió el rango de años del validador de PHP y React para incluir el año 2100, de acuerdo con la especificación.
- Se incorporaron pruebas de dominio, cliente frontend, E2E y smoke SQL de permisos, vínculo, estados y revocación.
- Se evitó un flujo de creación de actividad sobre estudiante no inscrito, tanto en lógica del adaptador como en restricción relacional.

## Evidencia preliminar
GitHub Actions #45052102728: backend 115 pruebas, 198 aserciones; frontend 28 pruebas; Chromium 17 E2E; integración PostgreSQL de actividades PASS. Los tres jobs finalizaron SUCCESS sobre la versión previa al ajuste del rango de años.

**Resultado:** primera revisión favorable para piloto sintético, condicionada a validación final tras documentación. No apto para datos reales de menores.
