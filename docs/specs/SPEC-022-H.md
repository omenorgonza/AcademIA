# SPEC-022-H — Concurrencia real de circuit breaker entre dos conexiones

## Objetivo
Verificar con PostgreSQL real, sin mocks y con dos conexiones distintas, que la contención sobre la fila por proveedor impide saltarse cupos y estado half-open.

## Criterios de aceptación
- Con una conexión reteniendo la transacción de adquisición, un segundo intento no puede adjudicarse el lease: PostgreSQL alcanza `lock_timeout` (SQLSTATE `55P03`).
- Tras confirmar el primer lease, la segunda conexión puede adquirir otro, pero nunca un tercero que exceda la cuota.
- En half-open, una segunda conexión no puede adquirir mientras se adjudica el probe, ni tras liberarlo antes de recibir resultado correlacionado.
- Un feedback correlacionado no puede actualizar el estado mientras otra conexión bloquea la fila del circuito; después se resuelve una vez y el replay se rechaza.
- Los datos de tests son proveedores aleatorios sin información personal; limpieza explícita tras finalizar.
- No se incorporan llamadas remotas ni nuevos endpoints.

## Riesgos no resueltos
- Estas pruebas reproducen **contención real de conexiones**, no simultaneidad de peticiones HTTP/red con procesos workers distintos. No equivalen a pruebas de carga.
- No hay deadline/cancelación de red ni mecanismo controlado de recuperación por ausencia de feedback. IA externa desactivada.
