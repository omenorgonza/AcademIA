# SPEC-022-B — Revisión 1: diseño, seguridad y pruebas nuevas

Fecha: 2026-11-23.

## Diseño
- Nuevo puerto `TutorBudget` y adaptador DBAL independiente: ningún cambio de `TutorProvider` ni de flujo del tutor offline.
- Solo se almacena la identidad pseudónima de familia, día UTC y magnitudes reservadas. No hay prompts, resultados, calificaciones ni IDs de menores.
- Comprobación de guardian/usuario activos en el mismo UPSERT atómico de PostgreSQL. Cuota diaria compartida por toda la familia, no dependiente del número de tutores.
- Validación estricta de entrada positiva y límites por operación, sin cast de float ni moneda de coma flotante.
- Límites fijos de demostración: 100000 tokens y 1000 céntimos reservados al día; no representar reservas como gasto real.

## Pruebas y hallazgos
- Pruebas PostgreSQL: límite de euros compartido por dos tutores, agotamiento por tokens, revocación, aislamiento de familias y cantidades inválidas.
- Detectado riesgo de reutilizar un parámetro PDO `:actor` en dos posiciones. Corregido separando `:actor` y `:actorConflict` para compatibilidad con consultas preparadas.
- Concurrencia: el UPSERT utiliza el bloqueo de fila PostgreSQL. Aun falta prueba multi-conexión real y reconciliación de reservas al integrar un proveedor externo.
- Se conserva el bloqueo total del tutor para datos reales de menores y entornos de producción.

## Estado
Primera revisión realizada después de los cambios. GitHub Actions en ejecución, no se declara aprobación de CI hasta comprobación.
