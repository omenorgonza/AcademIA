<?php

declare(strict_types=1);

if (getenv('CI') !== 'true' || getenv('APP_ENV') !== 'test'
    || parse_url((string) getenv('DATABASE_URL'), PHP_URL_PATH) !== '/academia_e2e') {
    fwrite(STDERR, "Demo student smoke requires disposable academia_e2e CI database.\n");
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalDemoStudentRepository;

$db = ConnectionFactory::create((string) getenv('DATABASE_URL'));
$repo = new DbalDemoStudentRepository($db);
$guardianA = '00000000-0000-4000-8000-000000000711';
$guardianB = '00000000-0000-4000-8000-000000000719';
$student = '00000000-0000-4000-8000-000000000712';
$familyA = '00000000-0000-4000-8000-000000000713';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$db->beginTransaction();
try {
    $assert($repo->listForGuardian($student, $familyA) === null, 'Student must not list.');
    $assert($repo->createForGuardian($student, $familyA, 'Demo 9') === null, 'Student must not create.');
    $assert($repo->createForGuardian($guardianB, $familyA, 'Demo 9') === null, 'Foreign guardian must not create.');

    $studentId = $repo->createForGuardian($guardianA, $familyA, 'Demo 9');
    $assert(is_string($studentId), 'Guardian should be allowed to create.');
    $assert($repo->listForGuardian($guardianA, $familyA) === [
        ['studentId' => $studentId, 'alias' => 'Demo 9'],
    ], 'Only demo-registered records should appear.');

    $resourceId = '00000000-0000-4000-8000-000000000899';
    $db->insert('academic_resource', [
        'id' => $resourceId, 'family_id' => $familyA,
        'student_id' => $studentId, 'kind' => 'material',
    ]);
    $assert($repo->removeForGuardian($guardianA, $familyA, $studentId) === false,
        'Must not delete a profile with associated resources.');
    $db->delete('academic_resource', ['id' => $resourceId]);
    $assert($repo->removeForGuardian($guardianB, $familyA, $studentId) === null,
        'Foreign guardian must not delete.');
    $assert($repo->removeForGuardian($guardianA, $familyA, $studentId) === true,
        'Authorized guardian must be able to remove unused demo profile.');
    $assert($repo->removeForGuardian($guardianA, $familyA, $studentId) === null,
        'Removed profile cannot be deleted a second time.');
    $assert($repo->listForGuardian($guardianA, $familyA) === [], 'Deletion must clear registration.');

    $db->executeStatement(
        'UPDATE family_membership SET is_active = FALSE WHERE family_id = :family AND user_id = :actor',
        ['family' => $familyA, 'actor' => $guardianA],
    );
    $assert($repo->createForGuardian($guardianA, $familyA, 'Demo 10') === null,
        'Revoked guardian must not create.');
    $assert($repo->listForGuardian($guardianA, $familyA) === null,
        'Revoked guardian must not list.');
    fwrite(STDOUT, "Synthetic student DB smoke passed: isolation, conflict, deletion, revocation.\n");
} finally {
    $db->rollBack();
}
