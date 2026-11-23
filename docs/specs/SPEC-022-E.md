# SPEC-022-E — Exclusión de recuperación y control de concurrencia (infraestructura)

## Objetivo
Preparar una puerta persistente de concurrencia por proveedor para futuros adaptadores remotos, **sin activarlos**.

## Reglas
- Identificación de solicitud mediante lease UUID global. Un ID jamás concede permiso dos veces; incluso cuando vence permanece el registro hasta una purga posterior cuidadosamente diseñada.
- En modo normal se aceptan como máximo **2 operaciones con lease activo y no caducado** por proveedor.
- Circuito abierto bloquea nuevas reservas; tras los 60 segundos de enfriamiento, con 3 fallos, solo puede iniciarse **1 intento semiabierto**.
- El adaptador serializa adquisiciones mediante bloqueo de fila de `tutor_provider_circuit` en la misma transacción que evalúa capacidad e inserta lease.
- `release` es idempotente y no puede liberar un lease de otro proveedor.
- Expiración a los **15 segundos según PostgreSQL**; la reserva no es un timeout de transporte ni cancela una llamada en curso.
- Estado sin IDs de familia, menores, prompts o respuestas. No hay endpoints para consumir leases: solo puerto interno.
- Al fallar PostgreSQL no hay permiso de salida a un servicio remoto: excepción fail-closed.

## Para activar un proveedor real faltan
- **Timeout absoluto y de conexión comprobados** en transporte, cancelación real, control de respuesta y DNS/TLS/allowlist.
- Reintentos con idempotencia garantizada por proveedor y reserva presupuestaria de la llamada.
- Resolver explícitamente los casos en que un lease expira pero el proceso sigue ejecutándose; sin timeout real podría superarse la concurrencia física.
- Purga segura de registros sin permitir volver a usar IDs de operaciones; auditoría y monitorización.
- Pruebas multiconexión reales de adquisición simultánea y fallos.
- Privacidad/retención, cifrado de datos académicos y revisión legal del tratamiento de menores.

## Criterios
Pruebas de límite normal, enfriamiento con un solo probe, liberación, expiración y repetición, aislamiento entre proveedores y entradas inválidas, junto a CI completo y dos revisiones documentadas.
