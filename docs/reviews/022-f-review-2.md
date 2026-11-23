# SPEC-022-F — Revisión 2: regresión e integración

Fecha: 2026-11-23. Rama `feature/022-f-half-open-probe-guard`. HEAD de código en revisión: `2afece0d8dcfb883901901162efea390a3f6ecf3`.

## Inspección completa
- Comparación con `main`: migración aditiva, cambio en circuit breaker y leases, tres pruebas adicionales, documentación. Sin endpoints añadidos ni cambio de modelo de permisos por familia.
- El `FOR UPDATE` del circuito se mantiene durante consulta de capacidad, inserción de lease y registro de `probe_lease_id`. Ante fallo de inserción, rollback/resultado false no consume un probe.
- `release` y caducidad no borran el marcador. `reportSuccess` lo elimina, y `reportFailure` con probe pendiente lo borra y vuelve a abrir 60 segundos.
- Compatibilidad: tests previos del circuit breaker conservan secuencia original de fallos sin probe registrado; nueva migración no incorpora información de menores.

## Validación externa recibida
El usuario confirmó en este chat que la ejecución del ejecutor local en Codespaces tras cambiar a esta rama «ha salido bien». El comando solicitado fue `XDEBUG_MODE=off bash scripts/verify-local.sh --local-postgres`, tras `unset DATABASE_URL COMPOSE_PROJECT_NAME`. **No se facilitó en este turno una salida detallada, recuentos ni hash capturados del test**; la confirmación del usuario es la evidencia disponible. El ejecutor usa `set -Eeuo pipefail` y 8 fases de comprobaciones (PHPunit/DB, HTTP, React, Playwright). No atribuir números ni medidas que el usuario no comunicó.

## Riesgos residuales
- La señal genérica `reportSuccess/reportFailure(providerKey)` no ata respuesta a UUID de lease. En un adaptador futuro, una señal tardía o de otro intento puede limpiar el marcador indebidamente.
- `canAttempt(providerKey)` es solo advisory y no consulta el marcador de probe; no se puede usar como autorización de salida. Solamente `acquire` autoriza reserva interna.
- Sin test real de procesos paralelos y sin timeout/cancelación de red.
- Si no llega feedback, el marcador permanece y bloquea nuevas reservas. Recuperación manual y observabilidad aún pendientes.
- No se ha autorizado IA remota ni procesamiento de información real de menores.

## Dictamen
**Revisión 2 estática completada**, con ejecución integral informada como correcta por el usuario. Integración aceptable como infraestructura interna pasiva; no sirve como garantía de seguridad de un gateway LLM real. La auditoría intensiva de la siguiente PR deberá tratar estos límites explícitamente.
