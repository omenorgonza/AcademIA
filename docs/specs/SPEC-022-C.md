# SPEC-022-C — Conciliación atómica y reintentos seguros

## Alcance del incremento
- Añadir `TutorUsageLedger` y `DbalTutorUsageLedger` como puerto/adaptador internos. **No** conectar proveedores ni exponer un endpoint.
- Reserva por identificador UUID único de operación, vinculada a tutor y familia. Solo una primera reserva devuelve `true`; cualquier intento duplicado devuelve `false` y no debe reenviar una invocación externa.
- Cuotas compartidas por familia/día UTC: 100000 tokens y 1000 céntimos, con máximos por solicitud 8192 tokens y 100 céntimos.
- Una liquidación con mediciones **verificadas** libera capacidad no utilizada, guardando el consumo final. Repetir la liquidación con idénticos datos es idempotente; un resultado contradictorio se rechaza.
- Transacción de PostgreSQL con un bloqueo de fila diario por familia y una tabla de operaciones. La tabla existente de presupuestos mantiene la capacidad actualmente comprometida (consumida + reservada pendiente).
- No se almacenan mensajes, respuestas, perfiles o identificadores de menores. No se actualiza el tutor offline existente.

## Semántica de fallos y pendientes
- En errores inciertos (timeouts, desconexión después de enviar la petición, ausencia de métricas fiables), **no liquidar ni liberar**: conservar la reserva máxima hasta una reconciliación segura y verificable.
- No se devuelve una reserva tras revocación de permisos; un proceso interno de conciliación debidamente autorizado podría cerrar una operación ya creada, con coincidencia exacta de familia/tutor. No hay API pública para liquidarla.
- No representa todavía un importe real facturado: tarifas por modelo, reconciliación con facturas, reintentos de red y control de respuesta quedan pendientes.
- Hay que definir plazos de retención, purga y recuperación de operaciones pendientes, aplicar cifrado a datos sensibles del alumnado y superar revisión de privacidad antes del despliegue público.
- Falta probar concurrencia con varias conexiones PostgreSQL; el diseño serializa mediante `FOR UPDATE` en fila familiar.
- Falta timeout/circuit breaker y moderación: no se habilitan proveedores externos hasta tenerlos.

## Aceptación
PHPUnit con PostgreSQL: límites, duplicados, idempotencia, liquidación parcial, errores, familias cruzadas. Todo el CI de backend/frontend/Playwright verde. Dos revisiones documentadas antes de abrir PR; auditoría adicional en el hito correspondiente.
