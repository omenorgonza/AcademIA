# SPEC-022 — Revisión 2: regresiones, persistencia y entrega

Fecha: 2026-11-23. Revisión posterior a la primera y a la batería completa.

## Verificaciones
- El adaptador remoto sigue deshabilitado: `TutorProvider` sigue vinculado a `OfflineDemoTutorProvider`.
- El contador guarda solo `family_id`, `guardian_id`, día y número de peticiones; no hay datos de alumnos ni prompts.
- El UPSERT es atómico y evita exceder 20 por (familia,tutor,día); las comprobaciones de rol guardian y actividad del usuario permanecen en la misma sentencia.
- `TutorService` valida el payload y la autorización familiar antes de consumir cuota, y **no invoca al proveedor** si la reserva falla.
- Respuesta HTTP 429 es privada y no cacheable; el frontend muestra mensaje claro sin exponer detalles de servidor.
- Migración compatible con entorno dev/test existente; pruebas PostgreSQL realizan rollback.
- La validación estricta de salida añadida en el primer incremento se mantiene con pruebas de campos adicionales, texto inválido e identificadores.
- No se incorporan proveedores externos, contenido sensible ni perfiles reales de menores.

## Evidencia completa
GitHub Actions https://github.com/omenorgonza/AcademIA/actions/runs/45202671613
- Commit `786353ec398870b5d9c6d29910eb9476c2d394f4`.
- **backend SUCCESS**: instalación, lint PHP, migración nueva, PHPUnit con pruebas de cuota e integración PostgreSQL, smokes HTTP.
- **frontend SUCCESS**: compilación TypeScript/Vite, pruebas Node incluyendo HTTP 429, smoke.
- **e2e SUCCESS**: smokes PostgreSQL y regresión Playwright del flujo existente.

## Riesgos abiertos
- Límite 20 consultas/día es para demo, no un presupuesto monetario ni contabilidad de tokens.
- La cuota se consume aunque falle la generación; para proveedor remoto se requiere reserva idempotente, coste confirmado y reconciliación.
- No existen aún E2E HTTP específicas de cuota ni pruebas instrumentadas de concurrencia entre procesos; atomicidad basada en bloqueo PostgreSQL de fila.
- Pendientes antes de IA remota: timeouts, circuit breaker, límites de coste, moderación, revisión legal de privacidad y retención/limpieza del contador.
- La documentación de revisión no habilita uso público de menores.

**Resultado**: segunda revisión superada para **incremento parcial de SPEC-022 con proveedor offline**. Puede ponerse a revisión la PR, sin declarar completada la funcionalidad final.
