#!/usr/bin/env bash
# Complete local replacement for checks.yml, using disposable test databases.
# Run with Docker: bash scripts/verify-local.sh
# Run in Codespaces without Docker: bash scripts/verify-local.sh --local-postgres
set -Eeuo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

fail() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }
mode="${1:-docker}"
[[ "$#" -le 1 && ( "$mode" == "docker" || "$mode" == "--local-postgres" ) ]] \
  || fail "Usage: bash scripts/verify-local.sh [--local-postgres]"
for tool in bash php composer node npm curl; do
  command -v "$tool" >/dev/null 2>&1 || fail "Required program not found: $tool"
done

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
pg_temp=""
pg_bin=""
pg_running=false

if [[ "$mode" == "--local-postgres" ]]; then
  for tool in python3 openssl; do
    command -v "$tool" >/dev/null 2>&1 || fail "Required program not found: $tool"
  done
  pg_bin="$(find /usr/lib/postgresql -mindepth 3 -maxdepth 3 -type f -name initdb 2>/dev/null \
    | sort -V | tail -n 1)"
  [[ -n "$pg_bin" ]] || fail "PostgreSQL server binaries missing. In Codespaces: sudo apt-get update && sudo apt-get install -y postgresql postgresql-client"
  pg_bin="$(dirname "$pg_bin")"
  for executable in pg_ctl initdb createdb; do
    [[ -x "$pg_bin/$executable" ]] || fail "Missing PostgreSQL executable: $executable"
  done
  pg_temp="$(mktemp -d)"
  chmod 700 "$pg_temp"
  cleanup() {
    if [[ "$pg_running" == true ]]; then
      "$pg_bin/pg_ctl" -D "$pg_temp/data" -m immediate -w stop >/dev/null 2>&1 || true
    fi
    [[ -z "$pg_temp" ]] || rm -rf -- "$pg_temp"
  }
  trap cleanup EXIT
  echo "[1/8] Starting disposable PostgreSQL cluster in Codespaces"
  port="$(python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1]); s.close()')"
  password="$(openssl rand -hex 16)"
  printf '%s\n' "$password" > "$pg_temp/pwfile"
  chmod 600 "$pg_temp/pwfile"
  "$pg_bin/initdb" -D "$pg_temp/data" -U academia \
    --auth-local=trust --auth-host=scram-sha-256 --pwfile="$pg_temp/pwfile" --no-instructions >/dev/null
  "$pg_bin/pg_ctl" -D "$pg_temp/data" -l "$pg_temp/server.log" \
    -o "-c listen_addresses=127.0.0.1 -c unix_socket_directories=$pg_temp -p $port" -w start >/dev/null \
    || { cat "$pg_temp/server.log" >&2; fail "Unable to start disposable PostgreSQL"; }
  pg_running=true
  export PGPASSWORD="$password"
  "$pg_bin/createdb" -h 127.0.0.1 -p "$port" -U academia academia_test
else
  command -v docker >/dev/null 2>&1 || fail "Docker not found. Codespaces: use --local-postgres"
  docker compose version >/dev/null 2>&1 || fail "Docker Compose v2 is required"
  dc=(docker compose --project-name "$project" --file compose.verify.yaml)
  cleanup() {
    "${dc[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || true
  }
  trap cleanup EXIT
  echo "[1/8] Starting disposable PostgreSQL container"
  "${dc[@]}" up -d --wait db
  port="$("${dc[@]}" port db 5432 | awk -F: 'END {print $NF}')"
  password="local-verification-only"
fi
[[ "$port" =~ ^[0-9]+$ ]] || fail "Could not resolve ephemeral PostgreSQL port"

export CI=true APP_ENV=test APP_DEBUG=0
export APP_SECRET=academia-disposable-local-test-secret
export ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes
test_url="postgresql://academia:${password}@127.0.0.1:${port}/academia_test?serverVersion=17"
e2e_url="postgresql://academia:${password}@127.0.0.1:${port}/academia_e2e?serverVersion=17"
export DATABASE_URL="$test_url"

echo "[2/8] Installing dependencies (only to local vendor/node_modules)"
(cd backend && composer validate --no-check-publish && composer install --no-interaction --prefer-dist && composer audit --locked)
node scripts/check-frontend-lock.mjs
(cd frontend && npm ci --no-audit && npm audit)

echo "[3/8] PHP syntax, migrations and PHPUnit on disposable academia_test"
(cd backend && find src tests config public bin -type f -name '*.php' -print0 | xargs -0 -n1 php -l)
(cd backend && php bin/migrate.php && vendor/bin/phpunit --colors=never --display-notices)

echo "[4/8] Backend HTTP and initial provisioning smoke"
(cd backend && bash bin/auth-http-smoke.sh && bash bin/family-http-smoke.sh)
bash backend/bin/frontend-api-proxy-smoke.sh
(cd backend && bash bin/bootstrap-guardian-smoke.sh)

echo "[5/8] Frontend build and contract tests (HTTP preview covered by proxy smoke)"
(cd frontend && npm run build && npm test)

echo "[6/8] Creating separate disposable academia_e2e database"
if [[ "$mode" == "--local-postgres" ]]; then
  "$pg_bin/createdb" -h 127.0.0.1 -p "$port" -U academia academia_e2e
else
  "${dc[@]}" exec -T db psql -U academia -d academia_test \
    -v ON_ERROR_STOP=1 -c 'CREATE DATABASE academia_e2e'
fi
export DATABASE_URL="$e2e_url"
(cd backend && php bin/migrate.php && php bin/e2e-fixtures.php)

echo "[7/8] PostgreSQL adversarial smoke tests and Playwright Chromium"
php backend/bin/guardian-invitation-smoke.php
php backend/bin/demo-student-db-smoke.php
php backend/bin/demo-student-route-smoke.php
php backend/bin/curriculum-db-smoke.php
php backend/bin/activity-db-smoke.php
(cd frontend && npx playwright install chromium && npm run test:e2e)

echo "[7b/8] Protected demo recovery test (own throw-away cluster, synthetic data)"
if [[ "$mode" == "--local-postgres" ]] \
  || [[ -n "$(find /usr/lib/postgresql -mindepth 3 -maxdepth 3 -name initdb -type f 2>/dev/null)" ]]; then
  env -u DATABASE_URL bash scripts/demo-recovery-test.sh
else
  echo "SKIPPED: demo recovery test needs PostgreSQL server tools (CI runs it in the backend job)."
fi

echo "[8/8] All verification steps PASSED. The disposable database will now be deleted."
