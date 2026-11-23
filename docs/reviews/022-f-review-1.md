# SPEC-022-F — Revisión 1: seguridad y regresiones previsibles

Fecha: 2026-11-23. Rama `feature/022-f-half-open-probe-guard`.

## Cambio
Se revisaron `DbalTutorProviderLease`, `DbalTutorCircuitBreaker`, migración aditiva y tests DB. Todas las adjudicaciones del primer probe quedan dentro de transacción con `FOR UPDATE` por proveedor. La persistencia del UUID evita que `release` o una caducidad de lease habiliten otro probe antes de recibir respuesta del circuito.

## Riesgos / decisiones
- **Fail-closed** si falta feedback: un probe sin resolver impide sucesores, incluso si expiró su lease. Requiere procedimiento de recuperación operativa futuro.
- `reportSuccess/Failure` aún recibe solo clave de proveedor: una integración de transporte real requiere correlación a UUID; actualmente es una infraestructura interna pasiva.
- Un fallo durante probe vuelve a abrir el circuito por 60 segundos; fallo durante cooldown mantiene el bloqueo.
- El comportamiento existente de `reportFailure` después del cooldown **sin un lease probe registrado** se conserva para los clientes legacy y sus tests.
- No hay endpoint público, datos académicos ni llamadas de red.
- La prueba de concurrencia multiconexión aún no demuestra ausencia de carreras interproceso; el bloqueo de fila se razona estáticamente.
- La ejecución local no está disponible en este agente; **pruebas pendientes de ejecutar en Codespaces**. No se afirma que los tests pasen.

**Estado:** primera revisión estática completada, segunda pendiente de ejecución de batería completa y contraste final.
