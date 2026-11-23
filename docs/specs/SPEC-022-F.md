# SPEC-022-F — Un solo intento de recuperación persistente por ciclo (infraestructura)

## Problema
SPEC-022-E limita a uno los leases **simultáneos** tras enfriamiento del circuito. Si el primero se libera antes de registrar el resultado, el siguiente puede entrar: no se garantiza un solo probe por ciclo.

## Solución
- Añadir `probe_lease_id` a `tutor_provider_circuit`, ligado al proveedor y persistente.
- Bajo el mismo bloqueo `FOR UPDATE` usado para adquirir un lease, si el circuito está enfriado tras tres fallos:
  - Rechazar si ya existe `probe_lease_id` sin resolver.
  - Si se concede el lease, almacenar su UUID en `probe_lease_id` antes de confirmar transacción.
- `release` y la expiración NO eliminan `probe_lease_id`. Por diseño, si no llega feedback, la seguridad prima sobre la disponibilidad: queda bloqueado hasta intervención/resultado explícito.
- `reportSuccess` limpia el marcador y resetea el circuito.
- `reportFailure` con probe pendiente reinicia el bloqueo a 60 segundos y limpia marcador; un nuevo probe solo podrá iniciarse tras enfriamiento.
- Se mantiene el circuito y cuota normal existentes: como máximo dos leases vivos en estado normal, UUID no reutilizable.
- Migración aditiva `Version202611230012.sql`; sin información de menores, familia, prompts ni respuestas.

## Límites / pendiente antes de IA externa
- La interfaz existente `TutorCircuitBreaker::reportSuccess/reportFailure(providerKey)` NO identifica el UUID cuyo resultado se comunica; un transporte futuro debe proporcionar feedback correlacionado, idempotente y autenticado con el lease, no aceptar reportes genéricos de otra solicitud.
- `canAttempt` es orientativo, no la autorización a despachar: únicamente `acquire` concede lease real.
- No se cancelan operaciones de red, no se impone timeout absoluto, no se conservan tombstones con purga segura y faltan pruebas multiconexión frente a carreras reales.
- Los datos reales de menores y los proveedores de IA externa continúan desactivados; la protección de datos y consentimiento se desarrollan por separado.

## Aceptación
- Test de lease liberado sin feedback sigue bloqueando nuevos probes.
- Test de lease expirado sigue bloqueando nuevos probes.
- Test de éxito desbloquea y restablece cuota normal.
- Test de fallo reabre circuito por 60 segundos.
- Suite local integral, doble revisión y auditoría intensiva antes de merge si corresponde al hito de PR.
