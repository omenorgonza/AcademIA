#!/usr/bin/env bash
# SPEC-035: persistent, gated, synthetic-only AcademIA demo with verified backup and restore.
# Guide: docs/development/protected-demo.md
set -Eeuo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"
umask 077

fail() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }
usage() {
  echo "Usage: bash scripts/demo-protected.sh init|start|check|backup|restore <file>|recovery-test" >&2
  exit 2
}
cmd="${1:-}"
case "$cmd" in
  init|start|check|backup|recovery-test) [[ "$#" -eq 1 ]] || usage ;;
  restore|sql) [[ "$#" -eq 2 ]] || usage ;;
  *) usage ;;
esac

[[ -z "${DATABASE_URL:-}" && -z "${COMPOSE_PROJECT_NAME:-}" ]] ||
  fail "Unset DATABASE_URL and COMPOSE_PROJECT_NAME: the demo only uses its own cluster."
for tool in php python3 openssl curl sha256sum; do
  command -v "$tool" >/dev/null 2>&1 || fail "Missing required tool: $tool"
done
pg_exe="$(find /usr/lib/postgresql -mindepth 3 -maxdepth 3 -name initdb -type f 2>/dev/null | sort -V | tail -n 1)"
[[ -n "$pg_exe" ]] || fail "PostgreSQL server tools not available."
pg_bin="$(dirname "$pg_exe")"

home="${ACADEMIA_DEMO_HOME:-$root/.academia-demo}"
pgdata="$home/pg"
pg_started=false
server_pid=""
cleanup() {
  trap - EXIT INT TERM
  if [[ -n "$server_pid" ]]; then
    kill "$server_pid" 2>/dev/null || true
    wait "$server_pid" 2>/dev/null || true
  fi
  if [[ "$pg_started" == true ]]; then
    "$pg_bin/pg_ctl" -D "$pgdata" -m fast -w stop >/dev/null 2>&1 || true
  fi
  if [[ "${owns_pidfile:-false}" == true ]]; then rm -f -- "$home/run.pid"; fi
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

free_port() {
  python3 - "$1" "${2:-127.0.0.1}" <<'PY'
import socket, sys
s = socket.socket(socket.AF_INET6 if ':' in sys.argv[2] else socket.AF_INET)
# Like php -S and PostgreSQL: ignore TIME_WAIT leftovers, still fail on a live listener.
s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
try:
    s.bind((sys.argv[2], int(sys.argv[1])))
except OSError:
    sys.exit(1)
finally:
    s.close()
PY
}
random_port() {
  python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1]); s.close()'
}
# Secrets are generated once per demo home and never printed or passed as arguments.
secret() {
  local file="$home/secrets/$1"
  [[ -s "$file" ]] || { mkdir -p "$home/secrets"; openssl rand -hex "$2" > "$file"; }
  cat "$file"
}
demo_running() { [[ -s "$home/run.pid" ]] && kill -0 "$(cat "$home/run.pid")" 2>/dev/null; }

load_env() {
  mkdir -p "$home"
  chmod 700 "$home"
  [[ -s "$home/pg-port" ]] || random_port > "$home/pg-port"
  pg_port="$(cat "$home/pg-port")"
  [[ "$pg_port" =~ ^[0-9]+$ ]] || fail "Corrupted demo home: invalid pg-port."
  export PGPASSWORD; PGPASSWORD="$(secret db-password 24)"
  export APP_SECRET; APP_SECRET="$(secret app-secret 32)"
  export ACADEMIA_DEMO_GATE_PASSWORD="${ACADEMIA_DEMO_GATE_PASSWORD:-$(secret gate-password 24)}"
  export ACADEMIA_DEMO_BIND="${ACADEMIA_DEMO_BIND:-127.0.0.1}" ACADEMIA_DEMO_GATE="${ACADEMIA_DEMO_GATE:-on}"
  export APP_ENV=dev APP_DEBUG=0 ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes
  export DATABASE_URL="postgresql://academia:$PGPASSWORD@127.0.0.1:$pg_port/academia_dev?serverVersion=17"
  pg=(-h 127.0.0.1 -p "$pg_port" -U academia)
}
guard() { (cd backend && php bin/demo-guard.php "$@"); }
db_url() { echo "postgresql://academia:$PGPASSWORD@127.0.0.1:$pg_port/$1?serverVersion=17"; }
guard_db() { (cd backend && DATABASE_URL="$(db_url "$1")" php bin/demo-guard.php data); }
migrate_db() { (cd backend && DATABASE_URL="$(db_url "$1")" php bin/migrate.php >/dev/null 2>&1); }
# Gate credentials travel through curl's stdin config, never through argv.
curl_gate() { curl --config - "$@" <<< "user = \"demo:$ACADEMIA_DEMO_GATE_PASSWORD\""; }

create_cluster() {
  [[ ! -e "$pgdata" ]] || fail "Demo cluster already exists in $pgdata."
  "$pg_bin/initdb" -D "$pgdata" -U academia --auth-local=scram-sha-256 --auth-host=scram-sha-256 \
    --pwfile="$home/secrets/db-password" --no-instructions > "$home/initdb.log" 2>&1 ||
    fail "Unable to initialize the demo PostgreSQL cluster (see $home/initdb.log)."
}
pg_up() {
  [[ -d "$pgdata" ]] || fail "No demo cluster in $home: run init (or restore a backup)."
  if "$pg_bin/pg_ctl" -D "$pgdata" status >/dev/null 2>&1; then return 0; fi
  free_port "$pg_port" || fail "Demo PostgreSQL port $pg_port is in use by another process."
  # Settings live in a config file, not in pg_ctl -o (a shell string that splits paths with spaces).
  printf "listen_addresses = '127.0.0.1'\nport = %s\nunix_socket_directories = ''\n" "$pg_port" > "$pgdata/demo.conf"
  grep -qxF "include_if_exists = 'demo.conf'" "$pgdata/postgresql.conf" ||
    echo "include_if_exists = 'demo.conf'" >> "$pgdata/postgresql.conf"
  "$pg_bin/pg_ctl" -D "$pgdata" -l "$home/pg.log" -w start >/dev/null ||
    fail "Unable to start demo PostgreSQL (see $home/pg.log)."
  pg_started=true
}
migrate() { (cd backend && php bin/migrate.php >/dev/null) || fail "Demo migrations failed."; }

cmd_init() {
  load_env
  create_cluster
  pg_up
  "$pg_bin/createdb" "${pg[@]}" academia_dev
  migrate
  secret guardian-password 16 >/dev/null
  ACADEMIA_ALLOW_INITIAL_GUARDIAN=yes php backend/bin/bootstrap-guardian.php \
    demo-guardian@example.invalid 'AcademIA Demo Home' < "$home/secrets/guardian-password" >/dev/null ||
    fail "Synthetic guardian provisioning failed."
  guard data >/dev/null
  echo "Protected demo initialised in $home (synthetic data only)."
}

cmd_check() {
  load_env
  guard config || exit 1
  pg_up
  migrate
  guard data
}

cmd_start() {
  load_env
  guard config || fail "Insecure configuration: the demo will not start."
  ! demo_running || fail "The demo is already running (pid $(cat "$home/run.pid"))."
  local port="${ACADEMIA_DEMO_PORT:-8080}" host="$ACADEMIA_DEMO_BIND" probe
  [[ "$port" =~ ^[0-9]+$ ]] || fail "ACADEMIA_DEMO_PORT must be numeric."
  [[ "$host" != *:* ]] || host="[$host]"
  case "$ACADEMIA_DEMO_BIND" in 0.0.0.0) probe=127.0.0.1 ;; ::) probe='[::1]' ;; *) probe="$host" ;; esac
  free_port "$port" "$ACADEMIA_DEMO_BIND" || fail "Port $port is already in use."
  pg_up
  migrate
  guard data >/dev/null || fail "Non-fictional data detected: the demo will not start."
  if [[ ! -f frontend/dist/index.html ]]; then
    (cd frontend && npm run build >"$home/build.log" 2>&1) || fail "Frontend build failed (see $home/build.log)."
  fi
  echo "$$" > "$home/run.pid"; owns_pidfile=true
  php -S "$host:$port" -t backend/public backend/bin/demo-router.php >"$home/server.log" 2>&1 &
  server_pid=$!
  for _ in {1..30}; do
    kill -0 "$server_pid" 2>/dev/null || fail "Demo server stopped (see $home/server.log)."
    if curl_gate --silent --fail "http://$probe:$port/api/health" >/dev/null 2>&1; then
      echo "PROTECTED DEMO READY: http://$probe:$port/ (gate user: demo; password in $home/secrets/gate-password)"
      echo "Synthetic guardian: demo-guardian@example.invalid (password in $home/secrets/guardian-password)"
      echo "Data persist in $home. Stop with Ctrl-C; never enter real minors' data."
      wait "$server_pid" || true
      server_pid=""
      fail "Demo server stopped (see $home/server.log)."
    fi
    sleep 1
  done
  fail "Demo server did not become healthy (see $home/server.log)."
}

cmd_backup() {
  load_env
  pg_up
  guard data >/dev/null || fail "Refusing to back up data that does not look fictional."
  mkdir -p "$home/backups"
  local name tmp
  name="academia-demo-$(date -u +%Y%m%dT%H%M%SZ).dump"
  tmp="$home/backups/.$name.partial"
  "$pg_bin/pg_dump" "${pg[@]}" --format=custom --no-owner --file="$tmp" academia_dev || fail "pg_dump failed."
  mv -- "$tmp" "$home/backups/$name"
  (cd "$home/backups" && sha256sum -- "$name" > "$name.sha256")
  echo "$home/backups/$name"
}

cmd_restore() {
  local file="$2" expected actual
  [[ -f "$file" && -f "$file.sha256" ]] || fail "Backup or its .sha256 file not found."
  expected="$(awk '{print $1; exit}' "$file.sha256")"
  actual="$(sha256sum -- "$file" | awk '{print $1}')"
  [[ -n "$expected" && "$expected" == "$actual" ]] || fail "Backup checksum mismatch: refusing to restore."
  load_env
  ! demo_running || fail "Stop the running demo before restoring."
  [[ -d "$pgdata" ]] || create_cluster
  pg_up
  "$pg_bin/pg_restore" --list "$file" >/dev/null 2>&1 || fail "Not a valid PostgreSQL custom-format backup."
  "$pg_bin/dropdb" "${pg[@]}" --if-exists academia_restore
  "$pg_bin/createdb" "${pg[@]}" academia_restore
  # The copy is restored, checked and migrated aside; academia_dev is only replaced once all pass.
  local why=""
  if ! "$pg_bin/pg_restore" "${pg[@]}" --no-owner --exit-on-error -d academia_restore "$file" >/dev/null 2>&1 \
    || ! guard_db academia_restore >/dev/null; then why="unreadable or not fictional"
  elif ! migrate_db academia_restore || ! guard_db academia_restore >/dev/null; then
    why="incompatible with the migrations"
  fi
  if [[ -n "$why" ]]; then
    "$pg_bin/dropdb" "${pg[@]}" --if-exists academia_restore
    fail "Backup rejected ($why); the current demo data were kept."
  fi
  # Both renames commit together; the previous data are dropped only after the swap.
  "$pg_bin/psql" "${pg[@]}" -d postgres -v ON_ERROR_STOP=1 -q >/dev/null <<'SQL' || fail "Swap failed; academia_dev was kept."
DROP DATABASE IF EXISTS academia_previous;
SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = 'academia_dev';
DO $wait$ BEGIN
  FOR i IN 1..50 LOOP
    PERFORM pg_stat_clear_snapshot();
    EXIT WHEN NOT EXISTS (SELECT FROM pg_stat_activity WHERE datname = 'academia_dev');
    PERFORM pg_sleep(0.1);
  END LOOP;
END $wait$;
BEGIN;
DO $swap$ BEGIN
  IF EXISTS (SELECT FROM pg_database WHERE datname = 'academia_dev') THEN
    ALTER DATABASE academia_dev RENAME TO academia_previous;
  END IF;
END $swap$;
ALTER DATABASE academia_restore RENAME TO academia_dev;
COMMIT;
DROP DATABASE IF EXISTS academia_previous;
SQL
  echo "Demo restored from $(basename -- "$file")."
}

# Internal helper used by recovery-test to seed and inspect synthetic rows.
cmd_sql() { load_env; pg_up; "$pg_bin/psql" "${pg[@]}" -d academia_dev -v ON_ERROR_STOP=1 -qtAc "$2"; }

case "$cmd" in
  init) cmd_init ;;
  start) cmd_start ;;
  check) cmd_check ;;
  backup) cmd_backup ;;
  restore) cmd_restore "$@" ;;
  sql) cmd_sql "$@" ;;
  recovery-test) exec bash "$root/scripts/demo-recovery-test.sh" ;;
esac
