#!/usr/bin/env bash
# SPEC-035: persistent, gated, synthetic-only AcademIA demo with verified backup and restore.
# SPEC-042: encrypted, rotated backups and TLS outside loopback.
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
  restore|sql|seal) [[ "$#" -eq 2 ]] || usage ;;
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
server_pid="" proxy_pid="" plain_tmp=""
cleanup() {
  trap - EXIT INT TERM
  local pid
  for pid in $server_pid $proxy_pid; do
    kill "$pid" 2>/dev/null || true
    wait "$pid" 2>/dev/null || true
  done
  [[ -z "$plain_tmp" ]] || rm -f -- "$plain_tmp"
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
  export ACADEMIA_DEMO_TLS="${ACADEMIA_DEMO_TLS:-auto}"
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
# SPEC-042: backups are sealed with a key kept apart from them; restore never creates one.
crypto() { python3 "$root/scripts/demo-backup-crypto.py" "$@"; }
backup_key() { echo "${ACADEMIA_DEMO_BACKUP_KEY_FILE:-$home/secrets/backup-key}"; }
ensure_backup_key() { [[ -n "${ACADEMIA_DEMO_BACKUP_KEY_FILE:-}" ]] || secret backup-key 32 >/dev/null; }
checksum() { (cd "$(dirname -- "$1")" && sha256sum -- "$(basename -- "$1")" > "$(basename -- "$1").sha256"); }
# Keeps the newest N encrypted copies; UTC timestamps in the names sort chronologically.
rotate_backups() {
  local old
  find "$1" -maxdepth 1 -type f -name 'academia-demo-*.dump.enc' -printf '%f\n' | LC_ALL=C sort -r |
    tail -n +"$(($2 + 1))" | while IFS= read -r old; do
      rm -f -- "$1/$old" "$1/$old.sha256"
      echo "Rotated out old backup $old" >&2
    done
  if [[ -n "$(find "$1" -maxdepth 1 -type f -name 'academia-demo-*.dump' -print -quit)" ]]; then
    echo "WARNING: unencrypted SPEC-035 backups remain in $1; delete them." >&2
  fi
}
# Uses ACADEMIA_DEMO_TLS_CERT/KEY if given; otherwise a 30-day self-signed certificate in tls/.
tls_files() {
  cert="${ACADEMIA_DEMO_TLS_CERT:-}" key="${ACADEMIA_DEMO_TLS_KEY:-}"
  if [[ -n "$cert$key" ]]; then
    [[ -r "$cert" && -r "$key" ]] || fail "ACADEMIA_DEMO_TLS_CERT and ACADEMIA_DEMO_TLS_KEY must both be readable files."
    tls_probe=(--insecure) # Liveness of our own listener only; visitors verify the certificate.
    return 0
  fi
  local san="IP:127.0.0.1,IP:::1,DNS:localhost"
  case "$ACADEMIA_DEMO_BIND" in 127.0.0.1|::1|0.0.0.0|::) ;; *) san+=",IP:$ACADEMIA_DEMO_BIND" ;; esac
  cert="$home/tls/cert.pem" key="$home/tls/key.pem"
  if [[ ! -s "$cert" ]] || ! openssl x509 -checkend 86400 -noout -in "$cert" >/dev/null 2>&1 \
    || [[ "$(cat "$home/tls/san" 2>/dev/null)" != "$san" ]]; then
    mkdir -p "$home/tls"
    openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:prime256v1 -nodes -days 30 \
      -subj '/CN=AcademIA demo' -addext "subjectAltName=$san" -keyout "$key" -out "$cert" >/dev/null 2>&1 ||
      fail "Unable to create the demo TLS certificate."
    echo "$san" > "$home/tls/san"
  fi
  tls_probe=(--cacert "$cert")
}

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
  ensure_backup_key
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
  # SPEC-042: outside loopback (or with ACADEMIA_DEMO_TLS=on) PHP stays on loopback behind a TLS proxy.
  local url="http://$probe:$port" tls=off cert key tls_probe=() inner
  case "$ACADEMIA_DEMO_TLS" in
    on) tls=on ;;
    auto) [[ "$ACADEMIA_DEMO_BIND" == 127.0.0.1 || "$ACADEMIA_DEMO_BIND" == ::1 ]] || tls=on ;;
  esac
  echo "$$" > "$home/run.pid"; owns_pidfile=true
  if [[ "$tls" == on ]]; then
    tls_files
    inner="$(random_port)"
    php -S "127.0.0.1:$inner" -t backend/public backend/bin/demo-router.php >"$home/server.log" 2>&1 &
    server_pid=$!
    python3 "$root/scripts/demo-tls-proxy.py" "$ACADEMIA_DEMO_BIND" "$port" "$inner" "$cert" "$key" \
      >"$home/tls-proxy.log" 2>&1 &
    proxy_pid=$!
    url="https://$probe:$port"
  else
    php -S "$host:$port" -t backend/public backend/bin/demo-router.php >"$home/server.log" 2>&1 &
    server_pid=$!
  fi
  for _ in {1..30}; do
    kill -0 "$server_pid" 2>/dev/null || fail "Demo server stopped (see $home/server.log)."
    [[ -z "$proxy_pid" ]] || kill -0 "$proxy_pid" 2>/dev/null || fail "TLS proxy stopped (see $home/tls-proxy.log)."
    if curl_gate --silent --fail "${tls_probe[@]}" "$url/api/health" >/dev/null 2>&1; then
      echo "PROTECTED DEMO READY: $url/ (gate user: demo; password in $home/secrets/gate-password)"
      [[ "$tls" == off ]] || echo "TLS certificate $(openssl x509 -noout -fingerprint -sha256 -in "$cert")"
      echo "Synthetic guardian: demo-guardian@example.invalid (password in $home/secrets/guardian-password)"
      echo "Data persist in $home. Stop with Ctrl-C; never enter real minors' data."
      wait -n $server_pid $proxy_pid || true
      fail "Demo server stopped (see $home/server.log and $home/tls-proxy.log)."
    fi
    sleep 1
  done
  fail "Demo server did not become healthy (see $home/server.log)."
}

cmd_backup() {
  local keep="${ACADEMIA_DEMO_BACKUP_KEEP:-7}" dir name tmp
  [[ "$keep" =~ ^([1-9][0-9]?|100)$ ]] || fail "ACADEMIA_DEMO_BACKUP_KEEP must be a number from 1 to 100."
  load_env
  pg_up
  guard data >/dev/null || fail "Refusing to back up data that does not look fictional."
  ensure_backup_key
  dir="$home/backups"
  mkdir -p "$dir"
  name="academia-demo-$(date -u +%Y%m%dT%H%M%S.%3NZ).dump.enc"
  [[ ! -e "$dir/$name" ]] || fail "Backup $name already exists."
  tmp="$dir/.$name.tmp"
  # The dump streams straight into the cipher: no plaintext copy is written to disk.
  "$pg_bin/pg_dump" "${pg[@]}" --format=custom --no-owner academia_dev | crypto seal "$(backup_key)" - "$tmp" ||
    { rm -f -- "$tmp" "$tmp.partial"; fail "Encrypted backup failed."; }
  mv -- "$tmp" "$dir/$name"
  checksum "$dir/$name"
  rotate_backups "$dir" "$keep"
  echo "$dir/$name"
}

cmd_restore() {
  local file="$2" expected actual
  [[ -f "$file" && -f "$file.sha256" ]] || fail "Backup or its .sha256 file not found."
  expected="$(awk '{print $1; exit}' "$file.sha256")"
  actual="$(sha256sum -- "$file" | awk '{print $1}')"
  [[ -n "$expected" && "$expected" == "$actual" ]] || fail "Backup checksum mismatch: refusing to restore."
  load_env
  ! demo_running || fail "Stop the running demo before restoring."
  [[ -s "$(backup_key)" ]] || fail "Backup key not found ($(backup_key)): encrypted backups need it to restore."
  # Authenticated before decryption; the plaintext lives only in the 700 home and is removed on exit.
  plain_tmp="$(mktemp "$home/.restore.XXXXXX")"
  crypto open "$(backup_key)" "$file" "$plain_tmp" || fail "Refusing to restore; the current demo data were kept."
  [[ -d "$pgdata" ]] || create_cluster
  pg_up
  "$pg_bin/pg_restore" --list "$plain_tmp" >/dev/null 2>&1 || fail "Not a valid PostgreSQL custom-format backup."
  "$pg_bin/dropdb" "${pg[@]}" --if-exists academia_restore
  "$pg_bin/createdb" "${pg[@]}" academia_restore
  # The copy is restored, checked and migrated aside; academia_dev is only replaced once all pass.
  local why=""
  if ! "$pg_bin/pg_restore" "${pg[@]}" --no-owner --exit-on-error -d academia_restore "$plain_tmp" >/dev/null 2>&1 \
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
# Internal helper used by recovery-test to encrypt hand-made dumps; restore still screens them.
cmd_seal() {
  load_env
  ensure_backup_key
  crypto seal "$(backup_key)" "$2" "$2.enc"
  checksum "$2.enc"
  rm -f -- "$2"
}

case "$cmd" in
  init) cmd_init ;;
  start) cmd_start ;;
  check) cmd_check ;;
  backup) cmd_backup ;;
  restore) cmd_restore "$@" ;;
  sql) cmd_sql "$@" ;;
  seal) cmd_seal "$@" ;;
  recovery-test) exec bash "$root/scripts/demo-recovery-test.sh" ;;
esac
