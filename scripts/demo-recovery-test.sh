#!/usr/bin/env bash
# SPEC-035 recovery test: init -> refuse insecure config -> backup -> lose the cluster -> restore.
# Runs in a throw-away demo home with fictional data only; safe for CI and local runs.
set -Eeuo pipefail
umask 077
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
demo_sh="$root/scripts/demo-protected.sh"
[[ -z "${DATABASE_URL:-}" && -z "${ACADEMIA_DEMO_HOME:-}" ]] ||
  { echo "Unset DATABASE_URL and ACADEMIA_DEMO_HOME: the test creates its own demo." >&2; exit 1; }
pg_bin="$(dirname "$(find /usr/lib/postgresql -mindepth 3 -maxdepth 3 -name pg_ctl -type f 2>/dev/null | sort -V | tail -n 1)")"

export ACADEMIA_DEMO_HOME; # The space in the path is deliberate: the demo must cope with homes such as "30 Proyectos".
ACADEMIA_DEMO_HOME="$(mktemp -d "${TMPDIR:-/tmp}/academia demo-recovery.XXXXXX")"
home="$ACADEMIA_DEMO_HOME"
unset ACADEMIA_DEMO_BIND ACADEMIA_DEMO_GATE ACADEMIA_DEMO_GATE_PASSWORD ACADEMIA_TUTOR_PROVIDER \
  ACADEMIA_ACADEMIC_KEYS_JSON
demo_pid="" listener_pid=""
cleanup() {
  trap - EXIT
  [[ -z "$listener_pid" ]] || kill "$listener_pid" 2>/dev/null || true
  if [[ -n "$demo_pid" ]]; then kill "$demo_pid" 2>/dev/null || true; wait "$demo_pid" 2>/dev/null || true; fi
  "$pg_bin/pg_ctl" -D "$home/pg" -m immediate -w stop >/dev/null 2>&1 || true
  rm -rf -- "$home"
}
trap cleanup EXIT
fail() { echo "RECOVERY TEST FAILED: $*" >&2; exit 1; }
step() { echo "[recovery] $*"; }
demo() { bash "$demo_sh" "$@"; }
# Exit 0 (accepted) or 124 (kept running) fail; the refusal must also give the expected reason.
refused() {
  local reason="$1" rc=0 out
  shift
  out="$(timeout 120 bash "$demo_sh" "$@" 2>&1)" || rc=$?
  [[ "$rc" -ne 0 && "$rc" -ne 124 ]] || fail "not refused: $*"
  [[ "$out" == *"$reason"* ]] || { printf '%s\n' "$out" >&2; fail "refused for another reason: $*"; }
}
export ACADEMIA_DEMO_PORT
ACADEMIA_DEMO_PORT="$(python3 -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1]); s.close()')"
base="http://127.0.0.1:$ACADEMIA_DEMO_PORT"
gate() { curl --silent --config - "$@" <<< "user = \"demo:$(cat "$home/secrets/gate-password")\""; }
fingerprint() {
  demo sql "SELECT md5(string_agg(x, '|' ORDER BY x)) FROM (
    SELECT email || password_hash AS x FROM app_user
    UNION ALL SELECT id::text || display_name FROM family
    UNION ALL SELECT id::text || family_id::text || display_name FROM student_profile
    UNION ALL SELECT family_id::text || user_id::text || role FROM family_membership) rows"
}
start_demo() {
  bash "$demo_sh" start > "$home/demo-run.log" 2>&1 &
  demo_pid=$!
  for _ in {1..90}; do
    grep -q 'PROTECTED DEMO READY' "$home/demo-run.log" && return 0
    kill -0 "$demo_pid" 2>/dev/null || { cat "$home/demo-run.log" >&2; fail "demo did not start"; }
    sleep 1
  done
  fail "demo did not become ready"
}
stop_demo() { kill "$demo_pid"; wait "$demo_pid" 2>/dev/null || true; demo_pid=""; }
login_ok() {
  local jar="$home/cookies" status families
  rm -f -- "$jar"
  printf '{"email":"demo-guardian@example.invalid","password":"%s"}' \
    "$(cat "$home/secrets/guardian-password")" > "$home/login.json"
  status="$(gate --output /dev/null --write-out '%{http_code}' --cookie-jar "$jar" \
    --header 'Content-Type: application/json' --data "@$home/login.json" "$base/api/auth/login")"
  [[ "$status" == 200 ]] || fail "synthetic guardian login returned $status"
  families="$(gate --fail --cookie "$jar" "$base/api/auth/families")" || fail "families API failed"
  [[ "$families" == *'"role":"guardian"'* ]] || fail "guardian cannot read the synthetic family"
}

step "1. Initialise a persistent demo with synthetic data"
demo init >/dev/null
demo check >/dev/null

step "2. Insecure configuration is refused before starting"
ACADEMIA_DEMO_BIND=0.0.0.0 ACADEMIA_DEMO_GATE=off refused 'public and unprotected' start
ACADEMIA_DEMO_GATE_PASSWORD=short-gate refused 'gate password' start
ACADEMIA_DEMO_GATE_PASSWORD=Guardian-E2E-password-123 refused 'gate password' check
ACADEMIA_TUTOR_PROVIDER=ollama-local refused 'offline demo tutor' check
ACADEMIA_ACADEMIC_KEYS_JSON='{"k":"x"}' refused 'encryption keys' check
DATABASE_URL=postgresql://x@127.0.0.1/academia_dev refused 'Unset DATABASE_URL' check
# A live listener must still count as busy (free_port uses SO_REUSEADDR to skip TIME_WAIT).
python3 -c 'import socket,sys,time; s=socket.socket(); s.setsockopt(socket.SOL_SOCKET,socket.SO_REUSEADDR,1)
s.bind(("127.0.0.1",int(sys.argv[1]))); s.listen(); print("ready",flush=True); time.sleep(120)' \
  "$ACADEMIA_DEMO_PORT" > "$home/listener.log" 2>&1 &
listener_pid=$!
for _ in {1..50}; do grep -q ready "$home/listener.log" && break; sleep 0.1; done
refused 'already in use' start
kill "$listener_pid"; wait "$listener_pid" 2>/dev/null || true; listener_pid=""

step "3. Non-fictional data block start and backup"
demo sql "INSERT INTO app_user (id, email, password_hash)
  VALUES ('00000000-0000-4000-8000-000000035999', 'not-fictional@school.test', 'x')"
refused 'accounts outside example.invalid' start
refused 'Refusing to back up' backup
demo sql "DELETE FROM app_user WHERE email = 'not-fictional@school.test'"

step "4. Gate protects the running demo; synthetic data are added"
start_demo
[[ "$(curl --silent --output /dev/null --write-out '%{http_code}' "$base/api/health")" == 401 ]] ||
  fail "health reachable without the gate"
[[ "$(curl --silent --output /dev/null --write-out '%{http_code}' --user demo:wrong-gate-password-0000 \
  "$base/")" == 401 ]] || fail "wrong gate password accepted"
page="$(gate --fail "$base/")" || fail "React build not served behind the gate"
[[ "$page" == *'id="root"'* ]] || fail "unexpected page behind the gate"
login_ok
demo sql "INSERT INTO student_profile (id, family_id, display_name)
  SELECT '00000000-0000-4000-8000-000000035007', m.family_id, 'Demo 7' FROM family_membership m
  JOIN app_user u ON u.id = m.user_id WHERE u.email = 'demo-guardian@example.invalid'"
before="$(fingerprint)"

step "5. Backup, then lose the whole PostgreSQL cluster"
backup="$(demo backup | tail -n 1)"
[[ -f "$backup" && -f "$backup.sha256" ]] || fail "backup files missing"
stop_demo
rm -rf -- "$home/pg"

step "6. Tampered backups are refused"
cp -- "$backup" "$home/tampered.dump"
cp -- "$backup.sha256" "$home/tampered.dump.sha256"
printf 'tamper' >> "$home/tampered.dump"
refused 'checksum mismatch' restore "$home/tampered.dump"

step "7. Restore and verify identical data and working login"
demo restore "$backup" >/dev/null
[[ "$(fingerprint)" == "$before" ]] || fail "restored data differ from the backup"
[[ "$(demo sql "SELECT count(*) FROM student_profile WHERE display_name = 'Demo 7'")" == 1 ]] ||
  fail "synthetic Demo 7 profile was not restored"

step "8. A backup with non-fictional data is rejected and current data are kept"
demo sql "UPDATE app_user SET email = 'not-fictional@school.test' WHERE email = 'demo-guardian@example.invalid'"
# Keep PostgreSQL up (settings come from demo.conf) so demo sql does not stop it between dumps.
"$pg_bin/pg_ctl" -D "$home/pg" -l "$home/pg.log" -w start >/dev/null
dump() {
  PGPASSWORD="$(cat "$home/secrets/db-password")" "$pg_bin/pg_dump" -h 127.0.0.1 -p "$(cat "$home/pg-port")" \
    -U academia --format=custom --file="$home/$1" academia_dev
  (cd "$home" && sha256sum -- "$1" > "$1.sha256")
}
dump unsafe.dump
demo sql "UPDATE app_user SET email = 'demo-guardian@example.invalid' WHERE email = 'not-fictional@school.test'"
# Fictional data, valid checksum, but every migration DDL fails on the restored copy.
ddl_block="$(cat <<'SQL'
CREATE FUNCTION demo_block_ddl() RETURNS event_trigger LANGUAGE plpgsql AS
  $f$ BEGIN RAISE EXCEPTION 'synthetic incompatible schema'; END $f$;
CREATE EVENT TRIGGER demo_block_ddl ON ddl_command_start EXECUTE FUNCTION demo_block_ddl();
SQL
)"
demo sql "$ddl_block"
dump incompatible.dump
demo sql "DROP EVENT TRIGGER demo_block_ddl; DROP FUNCTION demo_block_ddl();"
"$pg_bin/pg_ctl" -D "$home/pg" -m fast -w stop >/dev/null
refused 'Backup rejected' restore "$home/unsafe.dump"
[[ "$(fingerprint)" == "$before" ]] || fail "rejected restore altered the current data"

step "8b. A fictional backup whose migrations fail is rejected and current data are kept"
refused 'incompatible with the migrations' restore "$home/incompatible.dump"
[[ "$(fingerprint)" == "$before" ]] || fail "failed migration replaced the current data"
demo check >/dev/null

step "9. The restored demo starts again behind the gate"
start_demo
login_ok
stop_demo
echo "DEMO RECOVERY TEST PASSED: backup, cluster loss, verified restore and refusals."
