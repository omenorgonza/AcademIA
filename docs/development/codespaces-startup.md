# GitHub Codespaces — preview and recovery

The Codespace uses Docker Compose to provision PHP 8.4 and PostgreSQL 17. The Docker engine runs on the Codespaces host; `docker` is not necessarily installed inside the workspace.

## Recover from a devcontainer configuration error
1. Open the Codespace in recovery mode and its terminal.
2. Run `git fetch origin && git switch main && git pull --ff-only origin main` after the recovery fix is merged.
3. Run **Codespaces: Rebuild Container** from the VS Code command palette.
4. If it fails again, check **View > Output** → **GitHub Codespaces** or **Dev Containers**, and share the first actual error with nearby creation-log lines.

Do not use a rebuild option that deletes volumes, and do not delete the Codespace: PostgreSQL data should persist.

## Start the demo manually
```bash
cd /workspaces/AcademIA/frontend
npm install
npm run dev -- --host 0.0.0.0
```

In another terminal:
```bash
cd /workspaces/AcademIA/backend
composer install
APP_ENV=dev php -S 0.0.0.0:8000 -t public public/index.php
```

Since SPEC-038 the API defaults to `prod` with debug off. Set `APP_ENV=dev` (or `test`) explicitly for local work. In `prod`, `APP_DEBUG=1` or any pilot flag (`ACADEMIA_ALLOW_SYNTHETIC_STUDENTS`, `ACADEMIA_ALLOW_INITIAL_GUARDIAN`) makes the API refuse to start (HTTP 503, reason in the PHP error log).

Open ports 5173 (React) and 8000 (Symfony) in the Ports pane, keeping both **Private**. Verify the API at `/api/health`. The current frontend is a demonstration with fictitious data. Do not upload real minors' information.
