#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
if [[ "${CI:-}" != "true" || "${APP_ENV:-}" != "test" ]]; then
  echo "Bootstrap smoke runs exclusively against disposable CI test database." >&2
  exit 1
fi
: "${DATABASE_URL:?Missing DATABASE_URL}"
if [[ "$DATABASE_URL" != *"/academia_test"* ]]; then
  echo "Refusing non-test database." >&2
  exit 1
fi

# This test runs at the END of the backend CI job, on its ephemeral database.
# Do not run against local or shared databases: the first bootstrap is intentionally irreversible.
export ACADEMIA_ALLOW_INITIAL_GUARDIAN=yes
password='Synthetic-Bootstrap-Password-123'
printf '%s' "$password" | php bin/bootstrap-guardian.php first-guardian@example.invalid 'AcademIA Test Home'

# The same credentials must not allow a second initial family.
if printf '%s' "$password" | php bin/bootstrap-guardian.php second-guardian@example.invalid 'Other Home' >/dev/null 2>&1; then
  echo "Second bootstrap was incorrectly accepted." >&2
  exit 1
fi

php -r '
  require "vendor/autoload.php";
  $db = AcademIA\Infrastructure\Persistence\ConnectionFactory::create(getenv("DATABASE_URL"));
  $row = $db->fetchAssociative(
    "SELECT u.password_hash, u.email, m.role, f.display_name
     FROM family_membership m
     JOIN app_user u ON u.id = m.user_id
     JOIN family f ON f.id = m.family_id
     WHERE u.email = :email", ["email" => "first-guardian@example.invalid"]
  );
  if ($row === false || $row["role"] !== "guardian" || $row["display_name"] !== "AcademIA Test Home"
    || !(new AcademIA\Infrastructure\Security\SymfonyCredentialHasher())->verify(
      $row["password_hash"], "Synthetic-Bootstrap-Password-123"
    )) {
    throw new RuntimeException("Bootstrap did not persist the expected initial guardian.");
  }
  $count = (int) $db->fetchOne("SELECT count(*) FROM family_membership WHERE role = :role",
    ["role" => "guardian"]);
  if ($count !== 1) {
    throw new RuntimeException("Expected precisely one initial guardian.");
  }
'
echo "Initial guardian bootstrap smoke passed: atomic creation and second-bootstrap denial."

# SPEC-035: checks.yml is outside that issue's scope, so the backend job runs the demo
# recovery test here; verify-local.sh calls it as its own step.
if [[ "${GITHUB_ACTIONS:-}" == "true" ]]; then
  env -u DATABASE_URL bash ../scripts/demo-recovery-test.sh
fi
