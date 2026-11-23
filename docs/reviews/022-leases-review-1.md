# SPEC-022-E — Revisión 1: leasing, seguridad y aislamiento

Fecha: 2026-11-23. Rama `feature/022-provider-concurrency-leases`.

## Alcance del diff
- Migración aditiva de `tutor_provider_lease` con FK a `tutor_provider_circuit`, UUID único y estados con CHECK.
- Puerto `TutorProviderLease` y adaptador DBAL que emplea un lock PostgreSQL `FOR UPDATE` por proveedor durante adquisición.
- Capacidad normal de dos leases activos y, después del cooldown del circuito abierto, máximo uno durante recuperación.
- Lease de 15 segundos, con estado liberado e idempotencia de `release`. ID nunca reutilizado aun si venció.
- Pruebas de PostgreSQL para límites, circuit abierto, recuperación, expiración, otros proveedores e identificadores inválidos.
- Registro DI sin nuevos endpoints ni conexiones externas; no se trata información de menores.

## Riesgos revisados
- El bloqueo de fila serializa adquisiciones y evita superar el cupo en el momento de adjudicar leases, suponiendo que todos los consumidores respetan el puerto.
- La caducidad del lease **no cancela una operación de red**. Se requiere timeout absoluto inferior a 15 segundos para acotar la concurrencia física de un futuro conector.
- Tras liberar un probe de recuperación sin registrar su éxito/fracaso, puede admitirse otro; no se usa el resultado como evidencia de salud. Una integración real debe conectar fin de lease con un estado de probe.
- No hay prueba instrumentada simultánea de procesos/conexiones independientes; la prueba de capacidad es secuencial.
- No purgar UUID de lease sin esquema de tombstones de deduplicación.
- No se almacenan nombres, prompts ni resultados de alumnos.

## Validación y bloqueo CI
- Las ejecuciones 45225665430 a 45225806106 terminan en **failure** en todos los jobs antes de ejecutar ningún step (0 pasos).
- La ejecución de `main` 45225162952, previa a esta rama, presenta la misma falla, mientras 45223624660 en `main` fue success.
- Esto demuestra un problema general de arranque del entorno de GitHub Actions, **no prueba que el código sea correcto ni incorrecto**.
- No se autoriza una PR ni merge hasta disponer de CI real y segunda revisión de regresiones.

**Estado: primera revisión estática completada. Puerta CI bloqueada por fallo de infraestructura.**
