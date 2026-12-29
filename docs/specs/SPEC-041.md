# SPEC-041 — Tutor: recuperación del circuit breaker sin señal y retención de leases

Issue #94 · Cierra los hallazgos A-05 (medio) y A-12 (bajo) de la [auditoría V1](../security/V1-audit.md).

## Problema
- **A-05.** Tras el enfriamiento, el circuito concede un único *probe* y queda bloqueado hasta recibir su resultado con el mismo lease (`TutorProviderProbeOutcome`). Si la señal no llegaba (proceso muerto, excepción no capturada, reinicio), el circuito quedaba bloqueado para siempre.
- **A-12.** `tutor_provider_lease` crecía sin límite: las filas se guardaban para detectar UUID duplicados.

## Contrato
### A-05 · Plazo de señal del probe
- El resultado de un probe debe llegar antes de **60 s** desde su adquisición (`DbalTutorProviderLease::PROBE_SIGNAL_DEADLINE`, 4 veces la caducidad del lease de 15 s).
- Pasado el plazo, el probe cuenta como **fallido**: `consecutive_failures = 3`, `probe_lease_id = NULL` y `blocked_until = adquisición + 120 s` (plazo + enfriamiento de 60 s). Después se concede un probe nuevo.
- Lo aplica `acquire()` con el bloqueo de la fila del circuito. Primero bloquea y después actualiza, para que la consulta vea un probe recién confirmado por otra conexión.
- `canAttempt()` calcula lo mismo sin escribir: bloquea mientras `adquisición + 120 s > NOW()`.
- `resolve()` rechaza (`false`) un resultado que llega pasado el plazo. No cambia el circuito. El adaptador de Ollama recurre entonces a `reportSuccess/reportFailure`, que no hacen nada mientras haya un probe pendiente.
- Si la fila del lease del probe no existe, el probe se trata como vencido: no puede bloquear para siempre.
- Recuperación sin intervención manual y sin señal externa. El reloj es el de PostgreSQL (`NOW()`).

### A-12 · Retención de leases sin reutilizar UUID
- Nueva tabla `tutor_provider_lease_id (lease_id PK, provider_key)`: registro de todos los UUID concedidos. La migración `Version202612290019.sql` copia los existentes. Solo guarda el UUID y la clave del proveedor; no guarda datos de familias ni de alumnos.
- `acquire()` inserta el UUID en el registro (`ON CONFLICT DO NOTHING`). Si ya existe, devuelve `false`. La clave primaria serializa dos conexiones que usan el mismo UUID, aunque sean de proveedores distintos.
- `TutorProviderLeaseRetention::purgeOlderThan(días)` (1–365; `DbalTutorProviderLeaseRetention`) borra, en una sola sentencia, los leases adquiridos hace más de N días y ya caducados. Conserva el lease de un probe pendiente y registra cada UUID borrado (cubre las filas anteriores al registro).
- Idempotente: una segunda ejecución borra 0 filas. Dos purgas simultáneas se serializan por los bloqueos de fila.
- Script: `php bin/tutor-lease-purge.php [días]` (30 por defecto). Para programarlo una vez al día cuando se active un proveedor real.

## Aceptación
1. Sin señal, el circuito se recupera: `DbalTutorProbeSignalDeadlineTest` (reloj simulado: `NOW()` fijo en la transacción de prueba y marcas de tiempo desplazadas).
2. Un resultado tardío no cambia el circuito; uno dentro del plazo sí (`testOutcomeIsAcceptedUpToTheDeadlineOnly`).
3. Concurrencia con dos conexiones: la recuperación concede un solo probe nuevo, un mismo UUID no se concede a dos proveedores y dos purgas simultáneas se serializan (`DbalTutorProviderConcurrencyTest`).
4. La purga es idempotente y el UUID purgado no se reutiliza (`DbalTutorProviderLeaseRetentionTest`).
5. CI `checks` en verde.

## Compatibilidad
- Mientras el probe está dentro de su plazo, el comportamiento no cambia. Las pruebas existentes de 022-E, 022-F, 022-G y 022-H siguen siendo válidas (la más cercana desplaza el probe 30 s).
- Migración aditiva e idempotente. Sin cambios de API, permisos entre familias ni datos de menores.

## Fuera de alcance y riesgos residuales
- El registro de UUID crece unas decenas de bytes por petición y no se purga. Para acotarlo harían falta UUID ordenados por tiempo (v7) con una ventana de aceptación.
- No hay recuperación administrativa manual: la automática la hace innecesaria para A-05. La revisión de los registros externos (proxy, servidor web, PHP) sigue pendiente antes de cualquier despliegue.
- La purga no se programa sola: queda documentado el script.
