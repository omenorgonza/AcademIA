# 025 — Integración con Equipo IA — Revisión 2

- Diff completo revisado tras la revisión 1: 5 ficheros modificados y 4 añadidos (documentación y CI), sin código de `backend/src`, `frontend/src`, migraciones ni pruebas.
- **Regresión de CI:** los pasos de los tres jobs no cambian; solo los disparadores, `permissions` y `concurrency`. `upload-artifact` no necesita `GITHUB_TOKEN` con escritura. `workflow_dispatch` se conserva para ejecuciones manuales.
- **Nombres de checks:** el coordinador usa los nombres de job (`backend`, `frontend`, `e2e`); no se renombran.
- **`.gitignore`:** `/.env.*` es relativo a la raíz y no afecta a `backend/.env`, que sigue versionado como base de Symfony.
- **Riesgo residual:** con el repositorio privado y Actions bloqueado por facturación, `pull_request` no se ejecutará; el orden correcto es hacerlo público → PR → CI verde → merge → alta en el panel.
- **Pendiente antes del merge:** `checks` en verde sobre el HEAD de la PR (no se pudo ejecutar la batería localmente; ver revisión 1).
