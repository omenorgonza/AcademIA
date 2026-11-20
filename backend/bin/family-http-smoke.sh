#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
: "${DATABASE_URL:?DATABASE_URL required}"
: "${APP_SECRET:?APP_SECRET required}"
export APP_ENV=test APP_DEBUG=0

suffix="00000000-0000-4000-8000-000000000"
guardian="${suffix}991"
student="${suffix}992"
family_a="${suffix}993"
family_b="${suffix}994"
profile_self="${suffix}995"
profile_sibling="${suffix}996"
profile_other="${suffix}997"
resource_self="${suffix}981"
resource_sibling="${suffix}982"
resource_other="${suffix}983"

parent_cookies="$(mktemp)"
student_cookies="$(mktemp)"
body_file="$(mktemp)"
pid=""

cleanup() {
  [[ -z "$pid" ]] || kill "$pid" 2>/dev/null || true
  php -r '
    require "vendor/autoload.php";
    $db = AcademIA\Infrastructure\Persistence\ConnectionFactory::create(getenv("DATABASE_URL"));
    foreach ([
      ["academic_resource", "id", ["00000000-0000-4000-8000-000000000981", "00000000-0000-4000-8000-000000000982", "00000000-0000-4000-8000-000000000983"]],
      ["family_membership", "user_id", ["00000000-0000-4000-8000-000000000991", "00000000-0000-4000-8000-000000000992"]],
      ["student_profile", "id", ["00000000-0000-4000-8000-000000000995", "00000000-0000-4000-8000-000000000996", "00000000-0000-4000-8000-000000000997"]],
      ["family", "id", ["00000000-0000-4000-8000-000000000993", "00000000-0000-4000-8000-000000000994"]],
      ["app_user", "id", ["00000000-0000-4000-8000-000000000991", "00000000-0000-4000-8000-000000000992"]],
    ] as [$table, $column, $values]) {
      foreach ($values as $id) {
        $db->delete($table, [$column => $id]);
      }
    }
  ' || true
  rm -f "$parent_cookies" "$student_cookies" "$body_file"
}
trap cleanup EXIT

php -r '
  require "vendor/autoload.php";
  $db = AcademIA\Infrastructure\Persistence\ConnectionFactory::create(getenv("DATABASE_URL"));
  $hasher = new AcademIA\Infrastructure\Security\SymfonyCredentialHasher();
  foreach ([
    ["00000000-0000-4000-8000-000000000991", "guardian-smoke@example.invalid", "Guardian-smoke-password-123"],
    ["00000000-0000-4000-8000-000000000992", "student-smoke@example.invalid", "Student-smoke-password-123"],
  ] as [$id, $email, $password]) {
    $db->insert("app_user", ["id" => $id, "email" => $email, "password_hash" => $hasher->hash($password)]);
  }
  foreach ([
    ["00000000-0000-4000-8000-000000000993", "Test Family A"],
    ["00000000-0000-4000-8000-000000000994", "Test Family B"],
  ] as [$id, $name]) {
    $db->insert("family", ["id" => $id, "display_name" => $name]);
  }
  foreach ([
    ["00000000-0000-4000-8000-000000000995", "00000000-0000-4000-8000-000000000993", "00000000-0000-4000-8000-000000000992"],
    ["00000000-0000-4000-8000-000000000996", "00000000-0000-4000-8000-000000000993", null],
    ["00000000-0000-4000-8000-000000000997", "00000000-0000-4000-8000-000000000994", null],
  ] as [$id, $family, $user]) {
    $db->insert("student_profile", ["id" => $id, "family_id" => $family, "user_id" => $user, "display_name" => "Test student"]);
  }
  $db->insert("family_membership", [
    "family_id" => "00000000-0000-4000-8000-000000000993",
    "user_id" => "00000000-0000-4000-8000-000000000991", "role" => "guardian",
  ]);
  $db->insert("family_membership", [
    "family_id" => "00000000-0000-4000-8000-000000000993",
    "user_id" => "00000000-0000-4000-8000-000000000992", "role" => "student",
    "student_id" => "00000000-0000-4000-8000-000000000995",
  ]);
  foreach ([
    ["00000000-0000-4000-8000-000000000981", "00000000-0000-4000-8000-000000000993", "00000000-0000-4000-8000-000000000995"],
    ["00000000-0000-4000-8000-000000000982", "00000000-0000-4000-8000-000000000993", "00000000-0000-4000-8000-000000000996"],
    ["00000000-0000-4000-8000-000000000983", "00000000-0000-4000-8000-000000000994", "00000000-0000-4000-8000-000000000997"],
  ] as [$id, $family, $profile]) {
    $db->insert("academic_resource", [
      "id" => $id, "family_id" => $family, "student_id" => $profile, "kind" => "material",
    ]);
  }
'

php -S 127.0.0.1:8802 -t public public/index.php > /tmp/academia-family-http.log 2>&1 &
pid=$!

request_code() {
  curl --silent --show-error --retry 12 --retry-delay 1 --retry-connrefused \
    --output "$body_file" --write-out '%{http_code}' "$@"
}
base="http://127.0.0.1:8802"
own="$base/api/families/$family_a/resources/$resource_self/access"
sibling="$base/api/families/$family_a/resources/$resource_sibling/access"
foreign="$base/api/families/$family_b/resources/$resource_other/access"
missing="$base/api/families/$family_a/resources/$resource_other/access"

assert_code() {
  local expected="$1" actual="$2" description="$3"
  if [[ "$expected" != "$actual" ]]; then
    echo "$description: expected $expected, received $actual"
    cat "$body_file"
    exit 1
  fi
}

assert_code 401 "$(request_code "$own")" 'Anonymous denial'
assert_code 401 "$(request_code "$base/api/auth/families")" 'Anonymous family contexts denied'

assert_code 200 "$(request_code -c "$parent_cookies" -H 'Content-Type: application/json' -X POST \
  -d '{"email":"guardian-smoke@example.invalid","password":"Guardian-smoke-password-123"}' \
  "$base/api/auth/login")" 'Guardian login'

assert_code 200 "$(request_code -b "$parent_cookies" "$base/api/auth/families?actorId=$student&role=student")" 'Server-derived guardian family'
grep -q "\"familyId\":\"$family_a\",\"role\":\"guardian\"" "$body_file"
if grep -q "$family_b" "$body_file"; then echo "Foreign family leaked to guardian"; exit 1; fi
assert_code 200 "$(request_code -b "$parent_cookies" "$own")" 'Guardian own family'
grep -q '"allowed":true' "$body_file"

assert_code 404 "$(request_code -b "$parent_cookies" "$foreign")" 'Another family'
assert_code 404 "$(request_code -b "$parent_cookies" "$missing")" 'Foreign resource in own family'
assert_code 404 "$(request_code -b "$parent_cookies" "$base/api/families/not-a-valid-uuid/resources/$resource_self/access")" 'Invalid family UUID'
assert_code 200 "$(request_code -b "$parent_cookies" "$sibling")" 'Guardian may read sibling resource'

assert_code 200 "$(request_code -c "$student_cookies" -H 'Content-Type: application/json' -X POST \
  -d '{"email":"student-smoke@example.invalid","password":"Student-smoke-password-123"}' \
  "$base/api/auth/login")" 'Student login'

assert_code 200 "$(request_code -b "$student_cookies" "$base/api/auth/families?role=guardian")" 'Server-derived student family'
grep -q "\"familyId\":\"$family_a\",\"role\":\"student\"" "$body_file"
if grep -q '"role":"guardian"' "$body_file"; then echo "Role spoofing succeeded"; exit 1; fi
assert_code 200 "$(request_code -b "$student_cookies" "$own")" 'Student own resource'
assert_code 404 "$(request_code -b "$student_cookies" "$sibling")" 'Student sibling isolation'
assert_code 404 "$(request_code -b "$student_cookies" "$sibling?userId=$guardian&role=guardian")" 'Spoofed guardian identity ignored'
assert_code 404 "$(request_code -b "$student_cookies" "$foreign")" 'Student foreign family isolation'

php -r '
  require "vendor/autoload.php";
  $db = AcademIA\Infrastructure\Persistence\ConnectionFactory::create(getenv("DATABASE_URL"));
  $db->update("family_membership", ["is_active" => false],
    ["family_id" => "00000000-0000-4000-8000-000000000993",
     "user_id" => "00000000-0000-4000-8000-000000000991"],
    ["is_active" => Doctrine\DBAL\ParameterType::BOOLEAN]);
'

assert_code 404 "$(request_code -b "$parent_cookies" "$own")" 'Revoked guardian membership'
assert_code 200 "$(request_code -b "$parent_cookies" "$base/api/auth/families")" 'Revoked membership list'
grep -q '"families":\[\]' "$body_file"

echo "Family HTTP smoke passed: anonymous, guardian, student, cross-family, sibling and revoked membership."
