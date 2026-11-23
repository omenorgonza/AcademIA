# SPEC-022-B — Reserva atómica de presupuesto familiar (solo infraestructura)

## Objetivo
Preparar un guardarraíl para un eventual LLM de pago **sin** habilitar llamadas externas. Se implementa un puerto TutorBudget y un adaptador DBAL, desacoplados del proveedor educativo offline existente.

## Contrato
- `reserve(actorId, familyId, maxTokens, maxCents)` recibe estimaciones máximas **previas** a ejecutar cualquier proveedor.
- Autorización desde BD: guardian activo y usuario activo en la familia solicitada.
- Entrada acotada: entre 1 y 8192 tokens máximos; entre 1 y 100 céntimos reservados por operación.
- Límite familiar global UTC, compartido entre tutores: hasta **100.000 tokens y 1.000 céntimos reservados por día**.
- Operación SQL atómica `INSERT ... ON CONFLICT DO UPDATE ... WHERE` para evitar exceder límites bajo carreras concurrentes.
- Los contadores guardan solo `family_id`, día y cantidades; no guardan IDs de alumnos, prompts ni respuestas.
- El adaptador **no se conecta aún al tutor offline**, pues este no consume API remota ni dinero. No afirmar que limita consumos reales del proveedor.

## Pendiente antes de LLM
- Tarificación verificada por modelo, presupuesto configurable, reservas de salida + entrada, reconciliación entre reserva y coste confirmado e idempotencia.
- Timeout real/cancelación, límite por llamada, circuit breaker y control de concurrencia.
- Moderación, auditoría sin PII, retención y limpieza, revisiones legales y privacidad de menores.
- Pruebas adversariales multi-conexión (la implementación usa bloqueo de fila PostgreSQL), pruebas E2E HTTP y proveedor fake.

## Aceptación de este incremento
Pruebas reales PostgreSQL de límites independientes (tokens/céntimos), concurrencia controlada por la operación atómica, aislamiento entre tutores/familias y revocación. CI backend/frontend/E2E verde. Dos revisiones escritas antes de PR. No autoriza el uso con menores reales.
