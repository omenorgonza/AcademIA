# PR #17 — Revisión 1: arquitectura, seguridad y alcance

Fecha: 2026-11-22. Código revisado: SPEC-017.

## Arquitectura
- `DemoStudentService` aplica en dominio la única política de alias admisible, `Demo N` (1..999), sin aceptar nombres de menores, correo, fecha de nacimiento ni identidad.
- `DemoStudentRepository` desacopla el caso de uso de PostgreSQL. El adaptador DBAL filtra siempre por familia y actor guardian activo; transacciones para altas/eliminación, y marcador de registro sintético separado.
- `DemoStudentsController` exige sesión de base de datos, `APP_ENV=dev/test` y `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`. En producción o sin la bandera no se puede acceder, incluso si hay una cuenta guardian.
- Cada mutación requiere CSRF específico de sesión, cuerpo JSON estricto para POST y campo `acknowledged: true`. Esa confirmación es solo una declaración de datos ficticios, **NO consentimiento parental legal**.
- DELETE solo puede tocar perfiles explícitamente incluidos en `demo_student_registration`; se niega borrar perfiles ajenos o con recursos académicos/membresías asociadas. El borrado es físico del perfil ficticio y su marcador.
- Respuestas `Cache-Control: private, no-store`. Sin exposición de alumnos ya existentes: GET consulta solo la tabla de demos.
- La interfaz muestra una advertencia de uso ficticio, solicita confirmación y ofrece creación y eliminación.

## Hallazgo y corrección relevante
- El E2E inicial confirmó creación correcta pero falló al eliminar. Se diagnosticó mediante una prueba de rutas del kernel: las restricciones UUID de `api_delete_demo_student` omitían el tercer segmento de cuatro caracteres. Se corrigió la expresión completa `8-4-4-4-12` y se mantiene la prueba de enrutado en CI.
- Aumentada cobertura SQL con un smoke específico de PostgreSQL: acceso entre familias, eliminación segura con recursos ligados, borrado físico y revocación de guardián.

## Límites y riesgos
- Este flujo no acredita identidad adulta ni responsabilidad parental. No puede pasar a producción y nunca sustituirá verificación de consentimiento real.
- La elección de alias restringidos reduce la posibilidad de identificar menores, pero no permite usar datos personales reales con garantías completas.
- No existe login de alumnos ficticios creados aquí, ni modificaciones de sus notas/centros/cursos.

## Evidencias
- CI #45026288035: tras corregir la ruta, frontend/backend/E2E SUCCESS: 87 pruebas PHP/143 aserciones, 22 frontend, 13 E2E.
- Integración SQL adicional y ruta se verificarán en CI tras la revisión.

**Decisión revisión 1:** superada para prototipo limitado, sin autorización de uso público. Pendiente segunda revisión y última CI.
