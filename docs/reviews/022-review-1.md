# SPEC-022 — Revisión 1: cuota persistente y seguridad

Fecha: 2026-11-23. Rama: `feature/022-tutor-safety-gates`.

## Cambios inspeccionados
- Migración `Version202611230007.sql`: clave compuesta familia/tutor/día, contador con CHECK y borrado en cascada.
- Puerto `TutorQuota` y adaptador `DbalTutorQuota`: una sentencia PostgreSQL de upsert con comprobación de rol guardian activo, bloqueo atómico de fila y límite 20.
- `TutorService`: autorización familiar previa y reserva antes del adaptador offline; entrada y salida cerradas.
- `TutorController`: error HTTP 429 no cacheable ante agotamiento; frontend con aviso explícito.
- Test DB: 20/21 solicitudes, separación de tutores y familias, acceso alumno, acceso ajeno, revocación.
- Test unitario: ante cuota agotada no se invoca proveedor.
- Test frontend: aviso de agotamiento sin procesar contenido de error del servidor.

## Hallazgos y criterios
- El contador es exclusivamente **solicitudes de demo**, no euros ni tokens. No introducir proveedor de red todavía.
- La comprobación de permisos en el UPSERT protege también contra revocaciones concurrentes; límites por fila/fecha, sin consultas sobre alumno.
- No almacenamos prompts, respuestas, nombres de menores ni PII académica en la tabla. `guardian_id` sigue siendo dato personal y necesita retención/limpieza antes de despliegue público.
- Un error de proveedor posterior a reserva consume cuota de forma conservadora (fail-closed); definir compensaciones con idempotencia antes de facturación real.
- La base usa `CURRENT_DATE` de PostgreSQL (zona horaria de la conexión); documentar/normalizar UTC antes de operación internacional.

## Resultado
Revisión estática primera completada; pruebas de CI en ejecución. Mantener PR en borrador y no integrar hasta verificación de regresión y segunda revisión.
