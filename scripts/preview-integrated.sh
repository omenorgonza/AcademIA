#!/usr/bin/env bash
# Ephemeral, synthetic-only AcademIA preview. Requires PRIVATE Codespaces port 5173.
set -Eeuo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

mode="${1:-serve}"
if [[ "$#" -gt 1 || ( "$mode" != "serve" && "$mode" != "--check" ) ]]; then
  echo "Usage: bash scripts/preview-integrated.sh [--check]" >&2
  exit 2
fi

[[ -z "${DATABASE_URL:-}" && -z "${COMPOSE_PROJECT_NAME:-}" ]] ||
  { echo "Refusing to run with an existing database or Compose configuration." >&2; exit 1; }
for executable in php composer node npm curl python3 openssl; do
  command -v "$executable" >/dev/null 2>&1 ||
    { echo "Missing required tool: $executable" >&2; exit 1; }
done
php -r 'exit(PHP_VERSION_ID >= 80400 && extension_loaded("pdo_pgsql") ? 0 : 1);' ||
  { echo "PHP 8.4+ and pdo_pgsql required." >&2; exit 1; }

pg_exe="$(find /usr/lib/postgresql -mindepth 3 -maxdepth 3 -name initdb -type f 2>/dev/null | sort -V | tail -n 1)"
[[ -n "$pg_exe" ]] || { echo "PostgreSQL server tools not available." >&2; exit 1; }
pg_bin="$(dirname "$pg_exe")"

for port in 5173 8000; do
  if python3 - "$port" <<'PY'
import socket, sys
s = socket.socket()
s.settimeout(0.5)
try:
    if s.connect_ex(('127.0.0.1', int(sys.argv[1]))) == 0:
        sys.exit(1)
finally:
    s.close()
PY
  then
    :
  else
    echo "Port $port already in use; stop the existing preview first." >&2
    exit 1
  fi
done

sandbox="$(mktemp -d -t academia-preview-XXXXXX)"
chmod 700 "$sandbox"
pg_running=false
api_pid=""
frontend_pid=""
cleanup() {
  trap - EXIT INT TERM
  for pid in "$frontend_pid" "$api_pid"; do
    if [[ -n "$pid" ]]; then
      kill "$pid" 2>/dev/null || true
      wait "$pid" 2>/dev/null || true
    fi
  done
  if [[ "$pg_running" == true ]]; then
    "$pg_bin/pg_ctl" -D "$sandbox/pg" -m immediate -w stop >/dev/null 2>&1 || true
  fi
  rm -rf -- "$sandbox"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

port="$(python3 - <<'PY'
import socket
s = socket.socket()
s.bind(('127.0.0.1', 0))
print(s.getsockname()[1])
s.close()
PY
)"
password="$(openssl rand -hex 24)"
printf '%s\n' "$password" > "$sandbox/db-password"
chmod 600 "$sandbox/db-password"
"$pg_bin/initdb" -D "$sandbox/pg" -U academia \
  --auth-local=trust --auth-host=scram-sha-256 \
  --pwfile="$sandbox/db-password" --no-instructions > "$sandbox/initdb.log" 2>&1 ||
  { echo "Unable to initialize disposable PostgreSQL database." >&2; exit 1; }
"$pg_bin/pg_ctl" -D "$sandbox/pg" -l "$sandbox/pg.log" \
  -o "-c listen_addresses=127.0.0.1 -c unix_socket_directories=$sandbox -p $port" \
  -w start > "$sandbox/pg-start.log" 2>&1 ||
  { echo "Unable to start disposable PostgreSQL." >&2; exit 1; }
pg_running=true
export PGPASSWORD="$password"
"$pg_bin/createdb" -h 127.0.0.1 -p "$port" -U academia academia_e2e

export APP_ENV=test APP_DEBUG=0
export APP_SECRET="$(openssl rand -hex 32)"
export ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes
export DATABASE_URL="postgresql://academia:$password@127.0.0.1:$port/academia_e2e?serverVersion=17"
# Explicitly disable external models: only OfflineDemoTutorProvider is configured.
echo "Preparing isolated demo database and synthetic users..."
(cd backend && php bin/migrate.php && CI=true php bin/e2e-fixtures.php) > "$sandbox/seed.log" 2>&1 ||
  { echo "Database migration or synthetic seed failed." >&2; exit 1; }

php -S 127.0.0.1:8000 -t backend/public backend/public/index.php \
  > "$sandbox/api.log" 2>&1 &
api_pid=$!
(cd frontend && exec ./node_modules/.bin/vite --host 0.0.0.0 --port 5173 --strictPort) > "$sandbox/react.log" 2>&1 &
frontend_pid=$!

ready=false
for _ in {1..35}; do
  if ! kill -0 "$api_pid" 2>/dev/null || ! kill -0 "$frontend_pid" 2>/dev/null; then
    break
  fi
  if curl --silent --fail http://127.0.0.1:8000/api/health >/dev/null \
    && curl --silent --fail http://127.0.0.1:5173/ >/dev/null; then
    ready=true
    break
  fi
  sleep 1
done
[[ "$ready" == true ]] ||
  { echo "Integrated preview did not become healthy; inspect server logs in the temporary sandbox." >&2; exit 1; }

# Local integration check: secure session, family isolation and live Vite -> Symfony proxy.
status="$(curl --silent --output "$sandbox/login.json" --write-out '%{http_code}' \
  --cookie-jar "$sandbox/cookies" \
  --header 'Content-Type: application/json' \
  --data '{"email":"e2e-guardian@example.invalid","password":"Guardian-E2E-password-123"}' \
  http://127.0.0.1:5173/api/auth/login)"
[[ "$status" == 200 ]] || { echo "Preview login smoke failed ($status)." >&2; exit 1; }
status="$(curl --silent --output "$sandbox/families.json" --write-out '%{http_code}' \
  --cookie "$sandbox/cookies" http://127.0.0.1:5173/api/auth/families)"
[[ "$status" == 200 ]] || { echo "Authenticated family API failed ($status)." >&2; exit 1; }
php -r '
$data = json_decode(file_get_contents($argv[1]), true, 8, JSON_THROW_ON_ERROR);
$families = $data["families"] ?? [];
if (count($families) !== 1 || ($families[0]["role"] ?? null) !== "guardian") {
    fwrite(STDERR, "Unexpected synthetic guardian access.\n");
    exit(1);
}
' "$sandbox/families.json"

echo "INTEGRATED DEMO READY: React http://localhost:5173/; Symfony API reachable through /api"
echo "SYNTHETIC GUARDIAN: e2e-guardian@example.invalid"
echo "TEST-ONLY PASSWORD: Guardian-E2E-password-123"
echo "All data are synthetic, ephemeral and deleted when this script stops."
echo "KEEP Codespaces port 5173 PRIVATE. Never enter actual minors' data."
if [[ "$mode" == "--check" ]]; then
  echo "INTEGRATED DEMO SMOKE PASSED."
  exit 0
fi
echo "Preview is running; stop with Ctrl-C."
wait -n "$api_pid" "$frontend_pid"
echo "A preview server stopped; cleaning up the disposable database." >&2
exit 1
