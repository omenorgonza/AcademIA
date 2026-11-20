#!/usr/bin/env bash
set -euo pipefail

cd /workspaces/AcademIA

# The Codespace recreates its runtime on restart; this script is safe to rerun.
if [[ -d frontend/node_modules ]] && ! (echo > /dev/tcp/127.0.0.1/5173) 2>/dev/null; then
  (cd frontend && nohup npm run dev -- --host 0.0.0.0 > /tmp/academia-frontend.log 2>&1 < /dev/null &)
fi

if [[ -f backend/vendor/autoload.php ]] && ! (echo > /dev/tcp/127.0.0.1/8000) 2>/dev/null; then
  (cd backend && nohup php -S 0.0.0.0:8000 -t public public/index.php > /tmp/academia-api.log 2>&1 < /dev/null &)
fi

echo "AcademIA services requested. Check forwarded ports 5173 (React) and 8000 (API)."
