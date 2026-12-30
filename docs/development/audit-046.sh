#!/usr/bin/env bash
# SPEC-046: genera frontend/package-lock.json y registra la evidencia de auditoría.
# Requiere PHP 8.4, Composer, Node/npm y red. Uso: bash docs/development/audit-046.sh
set -uo pipefail

root="$(git rev-parse --show-toplevel)"
out="$root/docs/development/046-audit-evidence.md"
fail=0

run() { # Ejecuta en $1 el comando restante y anota salida y código.
  local dir="$1"; shift
  printf '\n### `%s` (en `%s`)\n\n```text\n' "$*" "$dir" >>"$out"
  (cd "$root/$dir" && "$@") >>"$out" 2>&1
  local code=$?
  printf '```\n\nCódigo de salida: %s\n' "$code" >>"$out"
  [ "$code" -eq 0 ] || fail=1
}

{
  echo "# SPEC-046 · Evidencia de auditoría"
  echo
  echo "- Commit: \`$(git -C "$root" rev-parse HEAD)\`"
  echo "- Fecha (UTC): $(date -u +%Y-%m-%dT%H:%M:%SZ)"
  echo "- PHP: $(php -r 'echo PHP_VERSION;' 2>&1) · Composer: $(composer --version 2>&1 | head -n1)"
  echo "- Node: $(node --version 2>&1) · npm: $(npm --version 2>&1)"
} >"$out"

run backend composer validate --strict
run backend composer install --no-interaction --no-scripts
run backend composer audit --locked
run backend composer audit --locked --format=json
run frontend npm view nanoid@3 version
run frontend npm install --package-lock-only --ignore-scripts
run frontend npm ls --package-lock-only --all nanoid
run frontend npm audit --audit-level=high

echo "Evidencia escrita en $out"
[ "$fail" -eq 0 ] || { echo "Algún comando falló: revisa la evidencia." >&2; exit 1; }
