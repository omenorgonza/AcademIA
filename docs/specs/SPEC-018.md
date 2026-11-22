# SPEC-018 — Catálogo educativo familiar (piloto con datos sintéticos)

## Alcance
Un tutor autenticado administra cursos, asignaturas y temas en una familia, y puede asociar asignaturas exclusivamente a perfiles de alumno ficticios (Demo N). Sin cuentas reales de menores ni consentimiento parental legal.

## API
- `GET /api/families/{familyId}/curriculum`: lista cursos, asignaturas, temas y asignaciones de alumnos ficticios (200, 404 para no guardian).
- `GET /api/auth/curriculum-csrf`: token CSRF de sesión.
- `POST /api/families/{familyId}/curriculum/{kind}` (`kind=course|subject|topic|enrollment`): creación con JSON exacto:
  - course: `{"name":"2 ESO"}`
  - subject: `{"courseId":"uuid","name":"Matematicas"}`
  - topic: `{"subjectId":"uuid","name":"Fracciones"}`
  - enrollment: `{"subjectId":"uuid","studentId":"uuid"}`.
- El nombre debe tener 1..80 caracteres ASCII alfanuméricos, espacios, paréntesis, guiones, puntos, comas; se admiten tildes con letras Unicode; se rechazan HTML, controles y saltos de línea.
- Se valida CSRF de sesión, JSON estricto, referencias UUID correctas y guardian activo en la familia en cada operación. No se puede vincular una asignatura a un perfil que no esté en `demo_student_registration`.
- Códigos: 201 para creación, 400 para payload inválido, 403 para token ausente, 404 para accesos/referencias ajenas, 409 para asignación duplicada.
- Datos almacenados bajo `family_id` con claves compuestas, índices y restricciones. No se exponen emails o datos personales.
- **Deshabilitado en producción**. Requiere simultáneamente `APP_ENV=dev|test` y `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`.

## Aceptación y pruebas
- Un tutor crea curso, asignatura, tema, asigna asignatura a perfil Demo N y consulta la jerarquía persistida después de refrescar.
- Sin CSRF o enviando campos extra no se crea nada.
- Otro tutor ajeno y alumnos reciben 404 incluso con CSRF.
- Referencias de otra familia producen 404, no se producen cruces.
- La misma asignación solo se puede realizar una vez.
- Pruebas de dominio (validación), Node (contratos), integración PostgreSQL y Playwright (React→Symfony→PostgreSQL).
- Dos revisiones documentadas y tercera auditoría intensiva (#18); CI totalmente verde antes de merge.

## Límites
No editar ni borrar cursos/temarios en esta fase, no notas/deberes/exámenes reales, no consentimiento legal ni IA. La siguiente fase implementará las tareas educativas, manteniendo el aislamiento.
