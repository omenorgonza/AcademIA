# SPEC-022-G — Revisión 1 de diseño, seguridad y privacidad

Fecha: 2026-11-23. Rama `feature/022-g-correlated-provider-feedback`.

## Alcance
- Puerto y adaptador DBAL para correlación de señales de recuperación con `probe_lease_id`.
- Cambio en circuit breaker legacy para no resolver un probe en curso; `canAttempt` también señala el latch como indisponible.
- Configuración de inyección de dependencias y tests PostgreSQL de replay, desajuste de proveedor, señal tardía, señal legacy e identificadores inválidos.
- Adaptación de las pruebas anteriores de lease para usar el nuevo mecanismo correlacionado.

## Revisión estática
- La transacción `FOR UPDATE` serializa resoluciones, adquisiciones y reintentos del mismo proveedor.
- Un UUID de lease de otro proveedor no puede completar un probe ni cambiar su estado.
- Sin nuevas dependencias, secretos, API pública, datos de familia ni información de menores.
- Respuestas duplicadas dejan de tener efecto después de limpiar el marcador.
- Fallo durante actualización DB provoca rollback, no autorización para un proveedor remoto.

## Riesgos residuales
- Validación **en Codespaces pendiente**: no se han ejecutado PHPUnit, smokes, compilación React ni Playwright de esta rama; **no abrir PR todavía**.
- El puerto no constituye autenticación del proveedor ni timeout/cancelación de red.
- Aún faltan tests de carrera reales con conexiones simultáneas, recuperación si se pierde feedback, monitoreo y conservación de IDs.
- Esta fase no activa modelos externos ni permite procesar datos reales de menores.

## Dictamen
Primera revisión estática completada. Segunda revisión y batería integral pendientes del test local de la rama.
