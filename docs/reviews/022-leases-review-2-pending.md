# SPEC-022-E — Revisión 2: integración y regresión

Fecha: 2026-11-23. Rama `feature/022-provider-concurrency-leases`, ejecución verificada sobre el commit de merge `7ff452d2ee79bc26b1d4eedd4e86446d99bcaa2c` (incorpora `main`).

## Segunda revisión del diff
- Comparación `main...feature/022-provider-concurrency-leases`: únicamente alias de DI, migración aditiva, puerto, adaptador DBAL, suite DB y documentación.
- `DbalTutorProviderLease::acquire`: transacción y `FOR UPDATE` sobre `tutor_provider_circuit` para serializar reservas por proveedor. Cuota de 2 leases vivos en régimen normal y 1 concurrente en modo recuperación; no reutiliza UUID de lease caducado o liberado.
- `release`: es idempotente para la pareja (proveedor, UUID) y no libera reservas de otro proveedor.
- Migración con FK al circuito, `CHECK` de estado/fechas e índice parcial; no almacena datos familiares ni de estudiantes.
- API existente, tutorización offline, autenticación y permisos de familias: no hay modificaciones en endpoints ni transporte externo. Se evita exponer el control de leases como API pública.

## Evidencia de regresión integrada
El usuario ejecutó **después del merge local con `origin/main`** el comando:

```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
XDEBUG_MODE=off bash scripts/verify-local.sh --local-postgres
```

Salida facilitada por el usuario:

```text
17 passed (33.5s)
[8/8] All verification steps PASSED. The disposable database will now be deleted.
```

El ejecutor tiene `set -Eeuo pipefail`: llegar a [8/8] acredita que no fallaron las fases anteriores (instalación y validación de dependencias, sintaxis PHP, migraciones, PHPUnit, smokes de autenticación y aislamiento, build y tests React, fixtures DB y smokes adversariales, E2E Playwright). Los recuentos unitarios individuales no figuran en la salida aportada. **Pruebas ejecutadas en Codespaces por el usuario, no directamente por el agente.**

El usuario hizo `git push origin feature/022-provider-concurrency-leases`; el remoto ya incorpora `main`, sin commits pendientes respecto a su base.

## Riesgos conocidos — mantener IA remota apagada
1. **No es un único probe por ciclo**, sino un máximo de uno simultáneo: si el lease se libera antes de que el circuito registre éxito/fracaso, puede entrar otro probe; falta transición atómica/estado explícito de recuperación.
2. El lease de 15 s no constituye un timeout de red ni cancela operaciones activas. Exigir deadline real y cancelación antes de usar adaptadores externos.
3. La prueba de cupo es secuencial; faltan pruebas de concurrencia multiconexión y de caídas/reintentos.
4. Los UUID conservados como tombstones necesitan política de retención que no posibilite reutilización.
5. No está completa la revisión de privacidad/cifrado ni consentimiento de menores. Ningún proveedor remoto debe tratar datos reales.

## Dictamen
**Revisión 2 aprobada con límites explícitos para infraestructura pasiva únicamente.** El contrato implementado sirve para preparar leasing interno, pero **no cumple aún los requisitos de un gateway remoto seguro**. La prueba integral local reemplaza aquí la puerta de validación de GitHub Actions, actualmente bloqueada por facturación. Abrir PR y fusionar esta infraestructura no autoriza conectar proveedores ni usar información real de menores.
