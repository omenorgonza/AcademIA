# SPEC-022-G — Feedback de recuperación correlacionado por lease

## Objetivo
Evitar que un resultado tardío, duplicado o correspondiente a otra operación libere el bloqueo de recuperación de un proveedor.

## Reglas
- Nueva interfaz interna `TutorProviderProbeOutcome::resolve(providerKey, leaseId, success): bool`.
- Se bloquea la fila del circuito PostgreSQL con `FOR UPDATE` dentro de una transacción.
- Solo modifica el circuito si `probe_lease_id` coincide **exactamente** con el UUID recibido y existe un lease de ese proveedor. Si no coincide o ya se consumió, devuelve false sin efectos.
- Éxito: reset de fallos, desbloqueo del circuito y limpieza del probe.
- Fracaso: 3 fallos, bloqueo de 60 segundos y limpieza del probe.
- `reportSuccess(providerKey)` y `reportFailure(providerKey)` legacy NO pueden modificar un circuito con probe pendiente. Se conservan únicamente para la ruta previa sin probe.
- `canAttempt` indica false si hay probe pendiente, pero es orientativo: un futuro transporte debe **adquirir lease** antes del envío.
- La operación solo gestiona estado de infraestructura, sin llamadas remotas, nuevos endpoints ni datos académicos.

## Pruebas
- Resultado correlacionado correcto y replay rechazado.
- Resultado con UUID ajeno y clave de proveedor cruzada rechazados.
- Feedback legacy no puede liberar probe pendiente.
- Un fallo reabre el cooldown; feedback viejo no afecta el siguiente ciclo.
- Validación de entradas inválidas, suite backend/React/E2E completa.

## Limitaciones
- No hay transporte remoto con deadline/cancelación; ninguna IA externa activada.
- No hay pruebas interproceso que garanticen concurrencia física o DB interconexión.
- El feedback correlacionado por sí solo no autentica el origen externo; solo servicios internos de confianza podrán invocarlo.
- La resolución llega tras la petición al proveedor en un futuro; aún falta diseñar recuperación supervisada ante pérdidas de respuesta.
- Las políticas de privacidad, cifrado y consentimiento de menores quedan pendientes.
