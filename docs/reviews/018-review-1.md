# PR #18 — Revisión 1: arquitectura y contrato funcional

Fecha: 2026-11-22. Cobertura: SPEC-018.

## Código examinado
- Dominio: `CurriculumService` aplica el contrato estricto course/subject/topic/enrollment, valida UUID y títulos de 1..80 caracteres; `CurriculumRepository` desacopla la persistencia.
- DBAL: `DbalCurriculumRepository` comprueba que el actor tiene guardian activo en la familia, incluso antes de listar. En las creaciones bloquea fila `family`, vuelve a comprobar permisos y escribe en transacción.
- PostgreSQL: tablas `study_course`, `study_subject`, `study_topic` y `study_enrollment`, con `family_id` y referencias foráneas compuestas que impiden mezclar familias.
- La vinculación a alumnos requiere explícitamente que `student_id` aparezca en `demo_student_registration` de la misma familia; no se permite vincular alumnos reales ni cuentas no sintéticas.
- HTTP: rutas Symfony privadas; `GET` obtiene familia desde path, actor siempre de sesión Security. Mutaciones con CSRF dedicado, JSON estricto, status 400/403/404/409 y respuesta privada no-cacheable.
- Disponibilidad: el controlador exige APP_ENV dev/test y `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`. Por tanto, nunca se activa automáticamente al desplegar producción.
- React: formulario de curso, asignatura, tema y vinculación con Demo N; tras cada POST vuelve a cargar la consulta real. No concede roles ni inserta IDs de otras familias.
- Cliente TypeScript: valida tipos de JSON, IDs y roles permitidos del contrato, cookies same-origin, fetch no-store.

## Hallazgo y corrección
- El primer build TypeScript detectó un tipo unión con propiedades opcionales `undefined` en el payload del formulario. Se corrigió mediante asignación explícita `Record<string,string>`, sin aserciones inseguras.
- Se añadió smoke SQL que verifica curso/asignatura/tema, referencia foránea de otra familia denegada, perfil no sintético denegado, asignación repetida y revocación de tutor.

## Evidencia
- GitHub Actions #45032211481: **98 PHPUnit / 160 aserciones, 25 pruebas frontend y 15 Playwright**; todos los jobs SUCCESS; PostgreSQL smoke SUCCESS.
- Los tests anteriores de sesiones, invitaciones y perfiles ficticios permanecen en regresión.

**Resultado primera revisión:** superada para el piloto con datos ficticios; pendiente segunda revisión y auditoría #18.
