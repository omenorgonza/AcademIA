#!/usr/bin/env bash
# Complete local replacement for checks.yml, using disposable test databases.
# Run from WSL/Linux/macOS: bash scripts/verify-local.sh
set -Eeuo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

fail() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }
for tool in bash docker php composer node npm curl; do
  command -v "$tool" >/dev/null 2>&1 || fail "Required program not found: $tool"
done
docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 is required"
php -r 'exit(PHP_VERSION_ID >= 80400 && extension_loaded("pdo_pgsql") ? 0 : 1);' \
  || fail "PHP 8.4+ with pdo_pgsql extension is required"
node -e 'process.exit(Number(process.versions.node.split(".")[0]) >= 22 ? 0 : 1)' \
  || fail "Node.js 22+ is required"
[[ -f backend/composer.json && -f frontend/package.json ]] || fail "Run from the AcademIA repository"
[[ "${APP_ENV:-test}" == "test" ]] || fail "APP_ENV must be test; refusing to use a real environment"
[[ -z "${DATABASE_URL:-}" ]] || fail "Unset DATABASE_URL before running; this script creates its own disposable database"
[[ -z "${COMPOSE_PROJECT_NAME:-}" ]] || fail "Unset COMPOSE_PROJECT_NAME to prevent modifying an existing Compose project"

# No fixed host port, existing database, or shared disk volume.
project="academia-verify-$RANDOM-$RANDOM"
dc=(docker compose --project-name "$project" --file compose.verify.yaml)
cleanup() {
  "${dc[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || true
}
trap cleanup EXIT

echo "[1/8] Starting disposable PostgreSQL"
"${dc[@]}" up -d --wait db
port="$("${dc[@]}" port db 5432 | awk -F: 'END {print $NF}')"
[[ "$port" =~ ^[0-9]+$ ]] || fail "Could not resolve Docker's ephemeral database port"

export CI=true APP_ENV=test APP_DEBUG=0
export APP_SECRET=academia-disposable-local-test-secret
export ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes
test_url="postgresql://academia:local-verification-only@127.0.0.1:${port}/academia_test?serverVersion=17"
e2e_url="postgresql://academia:local-verification-only@127.0.0.1:${port}/academia_e2e?serverVersion=17"
export DATABASE_URL="$test_url"

echo "[2/8] Installing dependencies (only to local vendor/node_modules)"
(cd backend && composer validate --no-check-publish && composer install --no-interaction --prefer-dist)
(cd frontend && npm install)

echo "[3/8] PHP syntax, migrations and PHPUnit on disposable academia_test"
(cd backend && find src tests config public bin -type f -name '*.php' -print0 | xargs -0 -n1 php -l)
(cd backend && php bin/migrate.php && vendor/bin/phpunit --colors=never --display-notices)

echo "[4/8] Backend HTTP and initial provisioning smoke"
(cd backend && bash bin/auth-http-smoke.sh && bash bin/family-http-smoke.sh)
bash backend/bin/frontend-api-proxy-smoke.sh
(cd backend && bash bin/bootstrap-guardian-smoke.sh)

echo "[5/8] Frontend build, contract tests and preview"
(cd frontend && npm run build && npm test)
(
  cd frontend
  npm run dev -- --host 127.0.0.1 > /tmp/academia-local-vite-${project}.log 2>&1 &
  vite_pid=$!
  trap 'kill "$vite_pid" 2>/dev/null || true' EXIT
  curl --retry 15 --retry-delay 1 --retry-connrefused --fail --silent --show-error \
    http://127.0.0.1:5173/ | grep -q 'id="root"'
)

echo "[6/8] Creating separate disposable academia_e2e database"
"${dc[@]}" exec -T db psql -U academia -d academia_test \
  -v ON_ERROR_STOP=1 -c 'CREATE DATABASE academia_e2e'
export DATABASE_URL="$e2e_url"
(cd backend && php bin/migrate.php && php bin/e2e-fixtures.php)

echo "[7/8] PostgreSQL adversarial smoke tests and Playwright Chromium"
php backend/bin/guardian-invitation-smoke.php
php backend/bin/demo-student-db-smoke.php
php backend/bin/demo-student-route-smoke.php
php backend/bin/curriculum-db-smoke.php
php backend/bin/activity-db-smoke.php
(cd frontend && npx playwright install chromium && npm run test:e2e)

echo "[8/8] All verification steps PASSED. The database container will now be deleted."
