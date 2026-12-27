# SPEC-034 — Observabilidad y documentación de seguridad

El [inventario de controles](../../SECURITY.md) vincula las medidas del piloto con sus especificaciones y describe cómo investigar fallos.

- Conservar el contrato público de GET /api/health con JSON fijo, sin eco de parámetros ni consultas de disponibilidad a dependencias. POST devuelve 405.
- Decorar el servicio logger antes del formateo. Admitir los ocho niveles PSR-3 y sustituir cualquier otro por warning. Descartar mensaje y contexto, incluso objetos Stringable, trazas y parámetros anidados.
- Emitir academia.log o academia.exception. Para excepciones HTTP de 400 a 599 conservar únicamente el código en academia.http.NNN. Estos eventos no permiten contar todas las respuestas HTTP ni identificar usuarios.
- Comprobar el contrato con HealthEndpointTest, AuthFirewallTest y SafeLoggerTest. La revisión de registros externos queda pendiente antes del uso con datos reales.
