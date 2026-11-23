# SPEC-022-F — Auditoría intensiva de seguridad (hito PR #30)

Fecha: 2026-11-23. Tercera revisión independiente de las revisiones 1 y 2. Alcance: infraestructura pasiva del circuit breaker/lease, SQL migratorio, dependencias, entorno de pruebas, rutas y frontera de datos de menores.

## Modelo de amenazas
- **Carrera en adjudicación:** adquisiciones simultáneas compiten por la misma fila `tutor_provider_circuit FOR UPDATE`. Las decisiones del cupo y la asignación de `probe_lease_id` se hacen en una transacción; la segunda transacción deberá ver el marcador persistido. No hay test con dos conexiones/procesos realmente paralelos: verificación **estructural**, no experimental.
- **Reintento tras liberación/expiración:** el marcador solo se resuelve por feedback del circuito, nunca por `release` o vencimiento. Pruebas añadidas para esas transiciones.
- **Spoofing de señal de salud:** las funciones actuales `reportSuccess(providerKey)` / `reportFailure(providerKey)` **no identifican el lease** y pueden aceptar señales tardías ajenas al probe, invalidando la garantía. No integrar proveedor externo hasta una API de resultado correlacionada por UUID y resolución atómica; bloquear esa activación.
- **Denegación de servicio:** pérdida de feedback bloquea indefinidamente nuevos probes. Es fail-closed deliberado, pero exige un procedimiento de recuperación supervisado con logs, métricas y permisos.
- **Concurrencia física:** un lease de 15 segundos no cancela trabajo real; un transporte que exceda TTL puede superar el límite. Exigir deadline comprobado, cancelación y pruebas de timeout.
- **Inyección y acceso cruzado:** claves de proveedor con patrón estricto, UUID validado, valores DBAL parametrizados; no hay APIs ni permisos de usuario expuestos. La tabla de lease se asocia exclusivamente al proveedor.
- **Repetición/retención:** UUID de lease permanece en BD para evitar reuso. Política de tombstones, tamaño de tabla y purga segura sin reutilización de IDs siguen pendientes.
- **Datos de menores / GDPR:** migración almacena solo UUID y clave de proveedor, sin datos familiares, prompts ni respuestas. No hay nuevos endpoints ni conexión a terceros; IA remota y perfiles reales de menores permanecen bloqueados. El módulo de cifrado y retención necesita auditoría separada.
- **Dependencias y secretos:** sin nuevas dependencias; no se introducen tokens API, URLs externas ni claves de aplicación. Los secrets de la suite de pruebas local son desechables. No se auditó exhaustivamente el árbol transitivo de dependencias en esta PR.

## Evidencia y limitaciones
- El usuario confirmó que `bash scripts/verify-local.sh --local-postgres` terminó correctamente en Codespaces con PHP 8.4, PostgreSQL efímero y React/Playwright. La salida detallada y el SHA de test no se adjuntaron en este turno: **no afirmar conteos concretos**.
- Inspeccionado diff respecto a `main`; migración `Version202611230012.sql` es aditiva y no destructiva.
- La auditoría no incluye pentest de servicio desplegado, pruebas paralelas reales con dos conexiones ni prueba de carga. No aprobar despliegue público ni conexión de modelos remotos.

## Hallazgos y decisión
1. **Alto para despliegue con IA externa:** reporte de salud sin correlación por lease; acción futura obligatoria antes de habilitar llamadas.
2. **Alto para despliegue externo:** ausencia de timeout real/cancelación; acción futura obligatoria.
3. **Medio:** falta test de concurrencia multiconexión; ampliar antes de declarar garantía robusta.
4. **Medio:** riesgo de bloqueo indefinido si falta resultado; diseñar recuperación administrativa auditada.
5. **Medio:** política de retención/limpieza pendiente y cifrado de datos académicos no implementado.

**Dictamen: aprobada la auditoría únicamente para integración de infraestructura pasiva, con controles de activación expresamente bloqueados. No se declara listo para producción ni para tratar datos reales de menores.**
