# SPEC-013 — Primera revisión de código

Fecha: 2026-11-22

## Alcance revisado
- Contrato E2E Chromium: `frontend/playwright.config.ts`, `frontend/e2e/academia.spec.ts`.
- Datos ficticios y protección de escrituras: `backend/bin/e2e-fixtures.php`.
- Integración de CI: `.github/workflows/checks.yml`.
- Dependencias frontend y salida de pruebas: `frontend/package.json`, `.gitignore`.

## Comprobaciones
1. Playwright realiza peticiones HTTP reales mediante navegador/Context API, sin stubs, interception ni mocks de `/api`; Vite reenvía las peticiones a Symfony con sesiones/cookies reales.
2. Los usuarios y familias se insertan en PostgreSQL 17 con IDs ficticios separados de las fixtures de otros smoke tests.
3. Se guarda exclusivamente `password_hash`; las credenciales estáticas de E2E son ficticias para CI y nunca deben reutilizarse fuera del entorno de prueba.
4. El sembrado requiere `CI=true`, `APP_ENV=test` y nombre de base de datos exactamente `academia_e2e`; no puede dirigirse accidentalmente a la base principal de desarrollo.
5. Se verifica fallo de autenticación, 401 anónimo, rol de tutor y alumno, persistencia tras recarga, logout, recurso propio y 404 de otra familia.
6. Las trazas de fallo y capturas no se incluyen en el repositorio; se conservan como artefactos temporales en GitHub Actions solo cuando falla la ejecución.
7. El test E2E no modifica la arquitectura hexagonal ni añade rutas API de test o saltos de seguridad.
8. En ejecución CI inicial, las 4 pruebas E2E pasaron en Chromium; el frontend y backend también pasaron.

## Hallazgos y correcciones
- **P1 (higiene de datos):** se añadió `playwright-report/` y `test-results/` a `.gitignore` para impedir commits accidentales de trazas y capturas.
- **Riesgo residual:** en ejecuciones futuras, artefactos de CI pueden contener UI visible. Mantener el entorno de E2E limitado a datos ficticios. No habilitar E2E con usuarios reales.
- **Riesgo residual:** la configuración de CI usa `npm install` porque el frontend aún no cuenta con lockfile versionado. Conviene fijar un lockfile en una mejora posterior para asegurar builds reproducibles.

## Evidencia
- Workflow CI inicial de la rama, ejecución 45021745465: E2E 4/4, backend 58 pruebas y 86 aserciones, frontend 12/12.

**Resultado:** primera revisión satisfactoria; pendiente segunda revisión y CI después del ajuste de ignorados.
