#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
if [[ "${CI:-}" != "true" ]]; then
  echo "HTTP smoke scripts are only authorized against the disposable CI test database." >&2
  exit 1
fi
: "${DATABASE_URL:?DATABASE_URL required}"
: "${APP_SECRET:?APP_SECRET required}"

export APP_ENV=test

cleanup() {
  if [[ -n "${pid:-}" ]]; then
    kill "$pid" 2>/dev/null || true
  fi
  php -r '
    require "vendor/autoload.php";
    $db = AcademIA\Infrastructure\Persistence\ConnectionFactory::create(getenv("DATABASE_URL"));
    $db->delete("app_user", ["id" => "00000000-0000-4000-8000-000000000999"]);
  ' || true
  rm -f "$cookie_jar" "$response_body"
}
cookie_jar="$(mktemp)"
response_body="$(mktemp)"
trap cleanup EXIT

php -r '
  require "vendor/autoload.php";
  $db = AcademIA\Infrastructure\Persistence\ConnectionFactory::create(getenv("DATABASE_URL"));
  $db->delete("app_user", ["id" => "00000000-0000-4000-8000-000000000999"]);
  $db->insert("app_user", [
    "id" => "00000000-0000-4000-8000-000000000999",
    "email" => "smoke-auth@example.invalid",
    "password_hash" => (new AcademIA\Infrastructure\Security\SymfonyCredentialHasher())->hash("Long-smoke-passphrase-123"),
  ]);
'

php -S 127.0.0.1:8801 -t public public/index.php > /tmp/academia-auth-smoke.log 2>&1 &
pid=$!

request_code() {
  curl --silent --show-error --retry 10 --retry-delay 1 --retry-connrefused \
    --output "$response_body" --write-out '%{http_code}' "$@"
}

base="http://127.0.0.1:8801"

status="$(request_code "$base/api/auth/me")"
[[ "$status" == "401" ]] || { echo "Anonymous auth/me expected 401, got $status"; cat "$response_body"; exit 1; }

status="$(request_code "$base/api/health")"
[[ "$status" == "200" ]] || { echo "Health expected 200, got $status"; cat "$response_body"; exit 1; }

status="$(request_code -H 'Content-Type: application/json' -X POST \
  -d '{"email":"smoke-auth@example.invalid","password":"incorrect-passphrase-123"}' \
  "$base/api/auth/login")"
[[ "$status" == "401" ]] || { echo "Incorrect password expected 401, got $status"; cat "$response_body"; exit 1; }

status="$(request_code -c "$cookie_jar" -H 'Content-Type: application/json' -X POST \
  -d '{"email":"smoke-auth@example.invalid","password":"Long-smoke-passphrase-123"}' \
  "$base/api/auth/login")"
[[ "$status" == "200" ]] || { echo "Login expected 200, got $status"; cat "$response_body"; exit 1; }

status="$(request_code -b "$cookie_jar" "$base/api/auth/me")"
[[ "$status" == "200" ]] || { echo "Authenticated auth/me expected 200, got $status"; cat "$response_body"; exit 1; }
grep -q '00000000-0000-4000-8000-000000000999' "$response_body"

# Disabling a user must revoke their existing authenticated session.
php -r '
  require "vendor/autoload.php";
  $db = AcademIA\Infrastructure\Persistence\ConnectionFactory::create(getenv("DATABASE_URL"));
  $db->update("app_user", ["is_active" => false],
    ["id" => "00000000-0000-4000-8000-000000000999"],
    ["is_active" => Doctrine\DBAL\ParameterType::BOOLEAN]);
'

status="$(request_code -b "$cookie_jar" "$base/api/auth/me")"
[[ "$status" == "401" ]] || { echo "Disabled user expected 401, got $status"; cat "$response_body"; exit 1; }


# Restore the test account and test explicit logout from a fresh session.
php -r '
  require "vendor/autoload.php";
  $db = AcademIA\Infrastructure\Persistence\ConnectionFactory::create(getenv("DATABASE_URL"));
  $db->update("app_user", ["is_active" => true],
    ["id" => "00000000-0000-4000-8000-000000000999"],
    ["is_active" => Doctrine\DBAL\ParameterType::BOOLEAN]);
'

status="$(request_code -c "$cookie_jar" -H 'Content-Type: application/json' -X POST \
  -d '{"email":"smoke-auth@example.invalid","password":"Long-smoke-passphrase-123"}' \
  "$base/api/auth/login")"
[[ "$status" == "200" ]] || { echo "Re-login expected 200, got $status"; cat "$response_body"; exit 1; }

# SPEC-040: logout without the session CSRF token is refused and keeps the session.
status="$(request_code -b "$cookie_jar" -X POST "$base/api/auth/logout")"
[[ "$status" == "403" ]] || { echo "Logout without CSRF expected 403, got $status"; cat "$response_body"; exit 1; }

status="$(request_code -b "$cookie_jar" "$base/api/auth/me")"
[[ "$status" == "200" ]] || { echo "Session after refused logout expected 200, got $status"; cat "$response_body"; exit 1; }
logout_token="$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["logoutToken"] ?? "";' "$response_body")"
[[ "$logout_token" =~ ^[0-9a-f]{64}$ ]] || { echo "auth/me did not return a logout token"; exit 1; }

status="$(request_code -b "$cookie_jar" -H "X-Academia-CSRF: $logout_token" -X POST "$base/api/auth/logout")"
[[ "$status" == "302" || "$status" == "204" ]] || { echo "Logout expected 302 or 204, got $status"; cat "$response_body"; exit 1; }

status="$(request_code -b "$cookie_jar" "$base/api/auth/me")"
[[ "$status" == "401" ]] || { echo "Post logout expected 401, got $status"; cat "$response_body"; exit 1; }

echo "HTTP security smoke test passed: health, denial, login, session, revocation and logout."
