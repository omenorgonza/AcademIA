#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/../.."
export APP_ENV=test APP_DEBUG=0
: "${DATABASE_URL:?DATABASE_URL required}"
: "${APP_SECRET:?APP_SECRET required}"

php -S 127.0.0.1:8000 -t backend/public backend/public/index.php > /tmp/academia-proxy-php.log 2>&1 &
php_pid=$!
(cd frontend && exec ./node_modules/.bin/vite --host 127.0.0.1 > /tmp/academia-proxy-vite.log 2>&1) &
vite_pid=$!

cleanup() {
  kill "$php_pid" "$vite_pid" 2>/dev/null || true
}
trap cleanup EXIT

base="http://127.0.0.1:5173"
health="$(curl --silent --show-error --retry 15 --retry-delay 1 --retry-connrefused --fail "$base/api/health")"
echo "$health" | grep -q '"status":"ok"'

code="$(curl --silent --show-error --output /tmp/academia-proxy-me.txt --write-out '%{http_code}' "$base/api/auth/me")"
if [[ "$code" != "401" ]]; then
  echo "Expected anonymous session 401 through Vite proxy, got $code"
  cat /tmp/academia-proxy-me.txt
  exit 1
fi

code="$(curl --silent --show-error -H 'Content-Type: application/json' \
  -d '{"email":"invalid@example.invalid","password":"Long-but-wrong-password"}' \
  --output /tmp/academia-proxy-login.txt --write-out '%{http_code}' "$base/api/auth/login")"
if [[ "$code" != "401" ]]; then
  echo "Expected invalid login 401 through Vite proxy, got $code"
  cat /tmp/academia-proxy-login.txt
  exit 1
fi

echo "Vite/Symfony same-origin API proxy smoke passed."
