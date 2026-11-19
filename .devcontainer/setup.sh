#!/usr/bin/env bash
set -euo pipefail

echo "Setting up AcademIA..."
cd /workspaces/AcademIA/backend
composer install --no-interaction --prefer-dist

cd /workspaces/AcademIA/frontend
npm install --no-audit --no-fund

echo "Environment ready. Start React with: cd frontend && npm run dev -- --host 0.0.0.0"
echo "Backend domain tests: cd backend && composer test"
