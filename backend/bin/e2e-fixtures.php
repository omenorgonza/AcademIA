<?php

declare(strict_types=1);

// This is intentionally non-reusable fixture code: only a disposable, isolated CI database.
if (getenv('CI') !== 'true' || getenv('APP_ENV') !== 'test') {
    fwrite(STDERR, "E2E fixtures require CI=true and APP_ENV=test.\n");
    exit(1);
}

$url = (string) getenv('DATABASE_URL');
$dbName = (string) parse_url($url, PHP_URL_PATH);
if ($dbName !== '/academia_e2e') {
    fwrite(STDERR, "Refusing to seed a database other than academia_e2e.\n");
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Security\SymfonyCredentialHasher;

$db = ConnectionFactory::create($url);
$hasher = new SymfonyCredentialHasher();
$ids = static fn (int $id): string => sprintf('00000000-0000-4000-8000-%012d', $id);

// The e2e database is newly created and migrated by the dedicated CI job.
foreach ([
    [711, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123'],
    [712, 'e2e-student@example.invalid', 'Student-E2E-password-123'],
    [719, 'e2e-second-guardian@example.invalid', 'Second-Guardian-E2E-123'],
] as [$id, $email, $password]) {
    $db->insert('app_user', [
        'id' => $ids($id),
        'email' => $email,
        'password_hash' => $hasher->hash($password),
    ]);
}

foreach ([713 => 'E2E Family A', 714 => 'E2E Family B'] as $id => $name) {
    $db->insert('family', ['id' => $ids($id), 'display_name' => $name]);
}

$db->insert('student_profile', [
    'id' => $ids(715),
    'family_id' => $ids(713),
    'user_id' => $ids(712),
    'display_name' => 'Fictional E2E student',
]);
$db->insert('student_profile', [
    'id' => $ids(718),
    'family_id' => $ids(714),
    'display_name' => 'Fictional E2E student B',
]);
$db->insert('family_membership', [
    'family_id' => $ids(713),
    'user_id' => $ids(711),
    'role' => 'guardian',
]);
$db->insert('family_membership', [
    'family_id' => $ids(713),
    'user_id' => $ids(712),
    'role' => 'student',
    'student_id' => $ids(715),
]);
$db->insert('family_membership', [
    'family_id' => $ids(714),
    'user_id' => $ids(719),
    'role' => 'guardian',
]);
foreach ([
    [716, 713, 715],
    [717, 714, 718],
] as [$resource, $family, $student]) {
    $db->insert('academic_resource', [
        'id' => $ids($resource),
        'family_id' => $ids($family),
        'student_id' => $ids($student),
        'kind' => 'material',
    ]);
}

echo "Fictional isolated E2E fixtures seeded.\n";
