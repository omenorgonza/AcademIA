# SPEC-022-D — Revisión 1: diseño, concurrencia y seguridad

Fecha: 2026-11-23.

## Alcance inspeccionado
- Puerto `TutorCircuitBreaker`, DBAL `DbalTutorCircuitBreaker`, migración `Version202611230010.sql`, registro DI, pruebas PostgreSQL.
- Identificador de proveedor con vocabulario estricto; tabla sin IDs de familia, alumnado, prompts ni contenido educativo.
- Tres errores consecutivos bloquean 60 segundos usando reloj del servidor PostgreSQL. Éxito limpia fallos y bloqueo. Estado compartido entre instancias.
- `reportFailure` usa `INSERT ... ON CONFLICT DO UPDATE` atómico para incrementar el contador.
- El tutor offline sigue conectado a `OfflineDemoTutorProvider` y no consulta este circuito.

## Revisión de amenazas
- Aislamiento: breaker por proveedor, no datos identificativos de menores.
- Concurrencia en contador: UPSERT serializa actualizaciones en fila PostgreSQL; `canAttempt` es lectura y **NO** reserva un único intento semiabierto.
- Si PostgreSQL no responde, lanzará error: el futuro conector remoto debe impedir continuar en modo abierto.
- Riesgo: la salida del enfriamiento permite más de un intento simultáneo; requerirá exclusividad de probe y límite de concurrencia antes de conectar proveedor real.
- **No es un timeout**; no evita una llamada bloqueada en red. Transportes remotos deberán usar timeout total, de conexión, cancelación y límites de tamaño.
- Corregida normalización del booleano PostgreSQL de `canAttempt` para devolver consistentemente verdadero/falso.

## Pruebas
PHPUnit DB: tres fallos, éxito tras bloqueo, recuperación del cooldown, independencia entre proveedores, nombres inválidos.
Revisión estática completa; ejecución de CI pendiente de cierre antes de siguiente revisión.
