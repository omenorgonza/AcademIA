# 025 — Integración con Equipo IA — Revisión 1

Rama `chore/025-equipo-ia-integration`. Cambios: disparadores y permisos de `checks.yml`, reglas para agentes del Equipo IA (`AGENTS.md`, `CLAUDE.md`), `.gitignore`, README y guía de validación local. No cambia código de la aplicación, esquema ni contratos de API.

- **Requisito:** el coordinador de Equipo IA abre una PR en borrador y espera los checks requeridos sobre el HEAD; `equipo.py importar` los detecta leyendo las ejecuciones en `main`. Con solo `workflow_dispatch` no había checks en PR (espera hasta el timeout) y el alta fallaba o registraba checks que nunca llegan. Corregido con `push: [main]` y `pull_request`.
- **Seguridad:** repositorio público → PRs de forks. `permissions: contents: read`, sin `pull_request_target` y sin secretos en el workflow: una PR externa no puede escribir ni leer secretos. Los secretos de servicio son `*-only` y efímeros.
- **Coste:** `concurrency` cancela ejecuciones obsoletas de la misma rama.
- **Reglas de agentes:** se reconcilia «no abrir PR sin pruebas» con la PR en borrador del coordinador sin relajarla: el borrador no cuenta como presentado y solo pasa a lista con CI verde y dos revisiones. Los agentes sin terminal no pueden afirmar que hay pruebas superadas.
- **`CLAUDE.md`** importa `AGENTS.md` para que Claude Code cargue las mismas reglas que OpenCode.
- **Validación:** YAML parseado (jobs `backend`, `frontend`, `e2e` intactos). `git ls-files -ci --exclude-standard` vacío: el nuevo `.gitignore` no oculta ficheros versionados.
- **Bloqueo de pruebas:** este entorno tiene PHP 8.3 (el proyecto exige 8.4 + pdo_pgsql), así que `verify-local.sh` no se pudo ejecutar aquí. **No se presenta como superada.** La evidencia será la ejecución de `checks` en la PR una vez el repositorio sea público.
