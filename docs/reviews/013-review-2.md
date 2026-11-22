# SPEC-013 — Segunda revisión de integración y regresiones

Fecha: 2026-11-22

## Regresión del producto
- La suite existente mantiene `/api/health`, `/api/auth/me`, login/logout, invalidación de sesión, aislamiento por familia y restricciones de recursos académicos.
- El navegador demuestra el flujo real `login UI → sesión cookie → GET /api/auth/families → roles validados → API recurso propio/ajeno → reload/logout`.
- Las pruebas de alumno fuerzan `?role=guardian` y comprueban que el servidor devuelve `student`. El backend, no React, decide autorización.
- El acceso de otro núcleo familiar se deniega como 404, sin distinguir recurso ausente de prohibido.
- Los ejemplos ficticios se mantienen accesibles sin autenticación y no se confunden con familias reales.
- No hay migraciones nuevas, ningún dato real de menor ni nuevas acciones mutadoras públicas.

## Ejecución
- GitHub Actions, ejecución inicial 45021745465: `frontend` SUCCESS, `backend` SUCCESS, `e2e` SUCCESS.
- `frontend`: 12 pruebas unitarias, 0 errores.
- `backend`: 58 pruebas PHPUnit, 86 aserciones, smoke de autenticación/familias/proxy correctos.
- `e2e`: 4 pruebas Playwright Chromium correctas, 0 errores.
- Tras el ajuste de `.gitignore` se requiere CI final sobre el SHA de la rama antes de abrir PR.

## Riesgos conocidos
- Actualmente la suite valida un navegador Chromium desktop; ampliar accesibilidad, móvil, Firefox/WebKit y flujos de altas cuando exista consentimiento parental.
- CI ejecuta E2E en una base Postgres efímera exclusiva; la suite no debe ejecutarse contra producción ni bases de datos con datos personales.
- E2E por sí sola no reemplaza verificaciones unitarias/seguridad ni autorización de cada endpoint.

**Resultado:** revisión de regresiones satisfactoria, condicionada a la última ejecución de CI sobre la rama.
