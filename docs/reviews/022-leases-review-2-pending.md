# SPEC-022-E — Revisión 2 (estática, bloqueada por CI)

Fecha: 2026-11-23. Segunda lectura del cambio completo después de la revisión de seguridad inicial.

## Compatibilidad e integración inspeccionadas
- La única modificación a servicios existentes es el alias DI `AcademIA\\Tutoring\\TutorProviderLease` hacia `DbalTutorProviderLease`. El tutor offline y las rutas públicas permanecen intactos.
- Migración `Version202611230011.sql`: FK hacia un circuito existente, UUID único y restricciones de estado; no altera tablas de alumnado.
- `acquire` serializa por la fila de circuito en transacción, filtra estados abiertos y solo cuenta leases activos y no caducados. Mantiene IDs caducados para denegar reuso.
- `release` es idempotente para el mismo ID/proveedor; no libera operaciones de un proveedor distinto. Entradas inválidas se rechazan antes de consultar BD.
- No se introducen conexiones de red ni proveedores de pago, y se evita guardar material académico personal.

## Riesgos residuales identificados
- Se garantiza máximo **un probe simultáneo**, no máximo un probe por ciclo de recuperación; al liberar sin reportar resultado puede entrar otro. La integración real deberá asociar éxito/error del probe a la transición atómica del circuito.
- La caducidad a 15 s no cancela llamadas externas ni impide que una llamada física sobreviva a la reserva: falta transporte con timeout y cancelación verificables.
- Faltan pruebas de dos conexiones verdaderamente concurrentes, manejo de caída de conexión, retención y limpieza segura de tombstones de lease.
- No está habilitado el tratamiento de menores ni IA externa.

## Puerta de calidad NO SUPERADA
- CI de esta rama y de `main` falla **antes de iniciar cualquier job step**, confirmado tras rerun (attempt 2).
- `main`: [45225162952](https://github.com/omenorgonza/AcademIA/actions/runs/45225162952).
- Rama: [45226031358](https://github.com/omenorgonza/AcademIA/actions/runs/45226031358).
- Incidencia: [#27](https://github.com/omenorgonza/AcademIA/issues/27).
- Ninguna prueba PHP/PostgreSQL/React/E2E ha podido ejecutarse sobre esta fase. **Esta segunda lectura es estática y no equivale a una segunda revisión aprobada bajo AGENTS.md.**

**Decisión:** no abrir PR, no fusionar. Reanudar batería y revisión una vez se recupere GitHub Actions.
