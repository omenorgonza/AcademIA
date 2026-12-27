# SPEC-036 — Auditoría intensiva de la V1

`AGENTS.md` exige una auditoría intensiva al cerrar un módulo importante. La fila #24 de [V1.md](../roadmap/V1.md) la pide antes de dar la V1 por buena. Informe: [V1-audit.md](../security/V1-audit.md).

## Alcance
- Modelo de amenazas y privacidad de menores: sesiones de tutor y de alumno, límites entre familias, CSRF, cifrado, exportación y borrado, registro de accesos, tutor local, demo protegida, dependencias, secretos y CI.
- Correcciones de bajo riesgo dentro de los archivos permitidos:
  - `PATCH /api/student/activities/{id}` rechaza cuerpos de más de 1024 bytes (415), como el resto de mutaciones.
  - `ApiSecurityHeaders` añade `nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer` y una CSP `default-src 'none'` a toda respuesta de la API, también a las denegaciones.
  - `demo-router.php` sirve la aplicación React con una CSP limitada al propio origen.

## Criterios de aceptación
- El informe no deja hallazgos críticos abiertos para la V1 sintética. Los abiertos figuran con riesgo, mitigación y plan.
- `ApiSecurityHeadersTest` comprueba las cabeceras en respuestas 200, 401 y 405, y que no cambian subpeticiones ni rutas ajenas a `/api`.
- `StudentAccessHttpTest` comprueba que un cuerpo grande se rechaza sin efectos y sin consumir el token CSRF.
- Batería completa (`bash scripts/verify-local.sh`) y `checks` en verde sobre el HEAD de la PR.

## Fuera de alcance
Verificación adulta y consentimiento parental reales, despliegue público, lockfile del frontend y cambios en `checks.yml` o `backend/.env` (no permitidos). Quedan como hallazgos abiertos con plan.
