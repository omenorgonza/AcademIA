# SPEC-022-D — Segunda revisión: integración y regresiones

Fecha: 2026-11-23. Revisión posterior a la primera.

## Cambios completos revisados
- `TutorCircuitBreaker` define tres acciones: consultar permiso, registrar fallo y registrar éxito; adaptador `DbalTutorCircuitBreaker` con validación de identificador.
- Migración aditiva: una fila por proveedor y estado, sin datos de alumnos ni familias. CHECK mantiene consistencia de umbral/bloqueo.
- Estado compartido entre procesos mediante PostgreSQL; `reportFailure` usa UPSERT que actualiza atómicamente el contador. Con tres fallos abre 60 segundos; al terminar la ventana un nuevo fallo empieza secuencia de cero.
- `reportSuccess` cierra y reinicia. Estados de proveedores independientes. El adaptador offline existente no consulta ni reporta.
- DI registra solo puerto interno; sin endpoint HTTP, secrets, cliente de red ni cambios funcionales de la API actual.
- Probado `canAttempt` con booleanos posibles de PostgreSQL; corrección incluida tras la primera inspección.

## Evidencia completa
GitHub Actions https://github.com/omenorgonza/AcademIA/actions/runs/45224364548 en commit `20bdb94cb7e26f42974db9eba49060e7e869922d`:
- backend: **SUCCESS** lint PHP, migraciones, PHPUnit sobre PostgreSQL, regresiones HTTP y seguridad por familia.
- frontend: **SUCCESS** compilación, pruebas Node.
- e2e: **SUCCESS** Playwright, React→Symfony→PostgreSQL.
- El commit posterior solo añade esta documentación de revisión y la primera.

## Riesgos restantes bloqueantes
- No existe exclusividad de intento de recuperación/half-open: varias solicitudes podrían intentar después de cooldown. Falta lease atómico.
- No existe timeout efectivo de conexión ni respuesta: debe imponerse en transporte y medirse en pruebas.
- Costes reales, reconciliación con proveedor, moderación de contenido, privacidad/cifrado, gestión de incidentes, retención, datos reales de menores y seguridad de despliegue siguen pendientes.
- No confundir una puerta consultiva con garantía de disponibilidad ni con un cortacircuitos operativo completo.

**Resultado:** apto para PR como infraestructura interna inactiva, no para habilitar un proveedor remoto.
