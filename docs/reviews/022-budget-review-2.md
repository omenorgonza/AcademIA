# SPEC-022-B — Revisión 2: regresiones, integración y riesgos

Fecha: 2026-11-23. Revisión independiente del diff completo tras la corrección de PDO.

## Verificaciones de regresión
- El adaptador `OfflineDemoTutorProvider` sigue activo por defecto. La reserva nueva no está vinculada a las solicitudes del tutor offline y no puede generar gasto externo.
- Puerto `TutorBudget` está registrado en DI y su implementación DBAL se autoconfigura.
- Migración aditiva, sin cambios de datos anteriores ni de los endpoints. El esquema guarda solo familia, fecha UTC, tokens máximos reservados y céntimos máximos reservados.
- SQL `INSERT ... ON CONFLICT` serializa reservas del mismo día y familia con bloqueo de fila; el predicado vuelve a comprobar guardian activo y ambos límites simultáneamente. No acepta IDs de alumno ni consultas de perfiles.
- Tests cubren denegación a usuario sin acceso, revocación, límite de gasto compartido entre tutores, límite de tokens y sobrepaso de envelope.
- Riesgo encontrado en revisión 1: parámetro PDO repetido. Corregido y cubierto por integración real con PostgreSQL.

## Ejecución completa verificada
- https://github.com/omenorgonza/AcademIA/actions/runs/45206891797
- Commit funcional: `6e42deb35942f212c2fd62bea2f35381cf8fd321`.
- **backend SUCCESS**: lint PHP, migraciones, PHPUnit y smokes HTTP/DB.
- **frontend SUCCESS**: compilación TypeScript/Vite, Node tests y smoke.
- **e2e SUCCESS**: Chromium Playwright y smokes PostgreSQL/HTTP.
- Cambios posteriores al commit funcional: documentación de revisiones únicamente.

## Riesgos restantes — bloqueo de un proveedor de pago
- Los límites son importes hipotéticos y **reservados**, no coste liquidado ni gastos verificados.
- Faltan normalización de tarifas reales por modelo, reconciliación/idempotencia y gestión de reintentos/reembolsos.
- Faltan pruebas de concurrencia entre varias conexiones/instancias, tiempo máximo efectivo, cancelación, circuit breaker y moderación de salida.
- Retención y purga verificadas de los contadores, revisión legal de menores, cifrado de datos académicos del issue #23.
- No habilitar producción con alumnos reales ni invocaciones de LLM hasta resolver las puertas de seguridad.

**Decisión:** segunda revisión superada para infraestructura de reservas sin activación. PR apta para revisión, no certifica finalización completa de SPEC-022.
