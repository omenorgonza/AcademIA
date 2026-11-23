# SPEC-022-D — Circuit breaker persistente del proveedor

## Alcance
- Puerto `TutorCircuitBreaker` y adaptador DBAL para identificar proveedores por ID validado.
- Tras 3 fallos consecutivos, bloquear llamadas durante 60 segundos según reloj PostgreSQL; un éxito limpia los fallos.
- Estado compartido por procesos, sin IDs familiares, datos de alumnado, prompts ni respuestas.
- Sin integrar en `TutorService` offline; ningún proveedor remoto activo.
- Pruebas DB de umbral, recuperación tras enfriamiento, reset por éxito, persistencia y claves no válidas.

## Limitaciones explícitas
- La comprobación `canAttempt` es una puerta consultiva: no limita a un único intento en el estado semiabierto. Un adaptador remoto deberá incorporar un lease atómico para un solo probe y un límite de concurrencia.
- **No es un timeout de red**. Antes de conectar un proveedor externo: configurar tiempo máximo real de conexión/respuesta, cancelación, tamaño máximo, TLS, allowlist, límites de gasto y conciliación segura; pruebas adversariales.
- Una caída de PostgreSQL debe hacer fallar el futuro servicio remoto de modo seguro: no continuar enviando llamadas a terceros.
- La disponibilidad del adaptador no autoriza usar datos reales de menores ni activar IA externa.
