# SPEC-022-C — Segunda revisión: integración, regresiones y límites

Fecha: 2026-11-23. Revisión independiente del diff después de la primera revisión.

## Verificación de integridad
- `TutorUsageLedger` es una interfaz nueva que no modifica el contrato `TutorBudget` previo ni el tutor offline. Se registra como servicio mediante el adaptador `DbalTutorUsageLedger`.
- `Version202611230009.sql` es una migración aditiva: las operaciones guardan exclusivamente UUID de operación, IDs internos de familia/guardian, día, reserva, liquidación y timestamps; sin contenido escolar.
- Reserva: comprueba guardian activo; inicializa fila familiar diaria; bloquea con `FOR UPDATE`; valida topes compartidos; inserta UUID único `ON CONFLICT DO NOTHING`; suma una sola vez.
- Liquidación: bloquea fila familiar antes que operación; comprueba UUID, tutor y familia; prohíbe exceder reservas; devuelve solo capacidad no usada; las liquidaciones idénticas son idempotentes; diferencias son rechazadas sin alterar contadores.
- Errores sin mediciones: no se devuelve cuota por timeout ni se asume coste cero. El ledger no expone controlador HTTP ni llama proveedores externos.
- Pruebas PostgreSQL con transacción/rollback para duplicados, liquidaciones, discrepancias, revocación de acceso, límites de familia y entrada inválida. La batería previa permanece compatible.

## CI completo verificado
- GitHub Actions https://github.com/omenorgonza/AcademIA/actions/runs/45222779877
- Commit `a53d64b290413d6c46c0bf4811f35c19567329ff` (todos los cambios funcionales y primera revisión):
  - backend **SUCCESS** (lint, migraciones, PHPUnit, integración PostgreSQL y smokes HTTP).
  - frontend **SUCCESS** (TypeScript, Node tests y build).
  - e2e **SUCCESS** (Chromium/Playwright + REST/PostgreSQL).
- Cambios posteriores al commit validado: solo este documento de segunda revisión.

## Riesgos y alcance
- La reserva y liquidación son contabilidad interna de **estimaciones y métricas suministradas por el futuro adaptador**; todavía no implica verificación independiente de facturación.
- Cualquier coste superior a la reserva requiere conciliación extraordinaria, no resuelta aquí; prohibido activar proveedor real.
- Pendientes: timeouts/cancelación, circuit breaker, contabilidad por proveedor/modelo, precios validados, prueba multiconexión, restauración, observabilidad, limpieza/retención, privacidad de menores y cifrado.
- No se ha introducido almacenamiento o tratamiento de datos reales de menores.

**Conclusión:** apto para PR de infraestructura segura inactiva. No declarar completa la fase integral de conexión a IA.
