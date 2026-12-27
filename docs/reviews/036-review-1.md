# SPEC-036 — Revisión 1 de la issue #59

Base `c8ee477`, con cambios sin commit. Revisión estática del autor. La ejecución de pruebas queda pendiente.

## Requisitos
- Informe completo en [V1-audit.md](../security/V1-audit.md): modelo de amenazas, controles verificados, 3 hallazgos corregidos y 12 abiertos, todos con riesgo, mitigación y plan. Ningún hallazgo crítico queda abierto para el piloto sintético. A-01 (consentimiento y verificación reales) es crítico **solo** para datos reales y mantiene el bloqueo.
- Batería completa y `checks` en verde: pendientes de la ejecución del coordinador.

## Diseño de los cambios
- `ApiSecurityHeaders` es un suscriptor de `kernel.response` con prioridad −128, para actuar después de `AcademicReadRecorder` (0) y sobre las respuestas que fijan el firewall o `StudentSessionBoundary`. Solo actúa en la petición principal y en `/api` o `/api/…`: `/apiary` no le afecta. Se registra por autoconfiguración, como `StudentSessionBoundary`, sin tocar `services.yaml`.
- `StudentSessionController` comprueba el tamaño después del CSRF y antes de decodificar. Como el token se elimina solo tras un éxito, un 415 no lo consume (lo cubre la prueba).
- La CSP de `demo-router.php` solo afecta a los archivos de `frontend/dist`. El bundle de Vite no tiene scripts en línea. `style={{…}}` de React usa CSSOM y la CSP no lo bloquea. La exportación usa `blob:` por descarga, que `default-src` no restringe.

## Comprobaciones de las lecciones del equipo
- Las pruebas no reutilizan nombres de `TestCase`: los auxiliares son `filteredResponse` y `assertApiHeaders`. No se declara `setUp`.
- Comentarios de una o dos líneas. El repositorio no tiene un trinquete de tamaño de archivos (no hay comprobación en `checks.yml`). Los archivos tocados crecen en 4 líneas (`StudentSessionController`), 3 (`demo-router.php`) y 13 (`StudentAccessHttpTest`).
- Todos los archivos tocados encajan en «Archivos permitidos»: `backend/src/*`, `backend/tests/*`, `backend/bin/*`, `docs/security/*`, `docs/specs/SPEC-036.md` y `docs/reviews/*`.

## Riesgos para la revisión 2
- Comprobar en el navegador la demo protegida con la nueva CSP (`scripts/demo-protected.sh start`): consola sin violaciones y flujo de tutor y alumno.
- Comprobar que el proxy de Vite (`frontend-api-proxy-smoke.sh`) y los E2E no dependen de que la API pueda mostrarse en un iframe.

## Evidencia
- `git diff --check` terminó sin diagnósticos.
- En este entorno no hay `php`, `composer` ni PostgreSQL, y se denegó la ejecución de `node --test`. No existe `pruebas/`. **No se acredita ninguna prueba.** Quedan pendientes `checks` sobre el HEAD de la PR o `bash scripts/verify-local.sh --local-postgres`, y la revisión 2 independiente.
