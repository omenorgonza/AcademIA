# Codespaces recovery — review 1 (configuration and failure containment)

- Inspected `.devcontainer/devcontainer.json`, Compose service topology, setup and auto-start scripts on main.
- Baseline had created a Codespace successfully with Node feature, PHP 8.4 workspace and PostgreSQL 17.
- Subsequent changes enabled `docker-outside-of-docker` and `postStartCommand`; both are rolled back from the lifecycle to reduce failure surface. This does not establish root cause without creation logs.
- Compose remains unchanged to preserve DB data volumes and the known-working service layout.
- Preview remains runnable manually with `cd frontend && npm run dev -- --host 0.0.0.0`; API with `cd backend && php -S 0.0.0.0:8000 -t public public/index.php`.
- No user data or authentication endpoints added. Keep forwarded ports private.

Result: targeted configuration review complete. Actual Codespace rebuild needs verification on user environment.
