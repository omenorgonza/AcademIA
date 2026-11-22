<?php

declare(strict_types=1);

if (getenv('CI') !== 'true' || getenv('APP_ENV') !== 'test'
    || parse_url((string) getenv('DATABASE_URL'), PHP_URL_PATH) !== '/academia_e2e') {
    fwrite(STDERR, "Activity smoke requires isolated ephemeral CI database.\n");
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalCurriculumRepository;
use AcademIA\Infrastructure\Persistence\DbalActivityRepository;
use AcademIA\Infrastructure\Persistence\DbalDemoStudentRepository;

$db = ConnectionFactory::create((string) getenv('DATABASE_URL'));
$curriculum = new DbalCurriculumRepository($db);
$activities = new DbalActivityRepository($db);
$students = new DbalDemoStudentRepository($db);
$actor = '00000000-0000-4000-8000-000000000711';
$foreignActor = '00000000-0000-4000-8000-000000000719';
$studentActor = '00000000-0000-4000-8000-000000000712';
$family = '00000000-0000-4000-8000-000000000713';
$foreign = '00000000-0000-4000-8000-000000000714';

$assert = static function (bool $condition, string $description): void {
    if (!$condition) {
        throw new RuntimeException('Activity DB smoke: ' . $description);
    }
};

$db->beginTransaction();
try {
    $assert($activities->listForGuardian($studentActor, $family) === null, 'student read forbidden');
    $assert($activities->listForGuardian($actor, $foreign) === null, 'foreign read forbidden');

    $courseId = $curriculum->create($actor, $family, 'course', ['name' => 'Curso 19']);
    $subjectId = $curriculum->create($actor, $family, 'subject',
        ['courseId' => $courseId, 'name' => 'Ciencias']);
    $studentId = $students->createForGuardian($actor, $family, 'Demo 199');
    $assert(is_string($courseId) && is_string($subjectId) && is_string($studentId), 'synthetic setup');

    $payload = [
        'subjectId' => $subjectId,
        'studentId' => $studentId,
        'kind' => 'assignment',
        'title' => 'Resolver ejercicios',
        'dueDate' => '2027-06-01',
    ];
    $assert($activities->create($actor, $family, $payload) === null,
        'unenrolled synthetic profile cannot receive activities');
    $assert($activities->create($studentActor, $family, $payload) === null,
        'student cannot create');
    $assert($activities->create($actor, $foreign, $payload) === null,
        'foreign tenant cannot create');

    $curriculum->create($actor, $family, 'enrollment', [
        'subjectId' => $subjectId, 'studentId' => $studentId,
    ]);
    $id = $activities->create($actor, $family, $payload);
    $assert(is_string($id), 'authorized activity created');
    $assert($activities->changeStatus($actor, $foreign, $id, 'completed') === null,
        'cross-family status change refused');
    $assert($activities->changeStatus($studentActor, $family, $id, 'completed') === null,
        'student cannot complete');
    $assert($activities->changeStatus($actor, $family, $id, 'completed') === true,
        'guardian can mark completed');
    $assert($db->fetchOne('SELECT completed_at FROM study_activity WHERE id=:id', ['id' => $id]) !== false,
        'completed timestamp persisted');
    $assert($activities->changeStatus($actor, $family, $id, 'pending') === true,
        'status can be reverted');
    $assert($db->fetchOne('SELECT completed_at FROM study_activity WHERE id=:id', ['id' => $id]) === false,
        'completed timestamp removed on revert');
    $assert(count($activities->listForGuardian($actor, $family) ?? []) === 1,
        'activity is listed to guardian');

    $db->executeStatement(
        'UPDATE family_membership SET is_active=FALSE WHERE family_id=:family AND user_id=:actor',
        ['family' => $family, 'actor' => $actor],
    );
    $assert($activities->listForGuardian($actor, $family) === null, 'revoked cannot list');
    $assert($activities->changeStatus($actor, $family, $id, 'completed') === null,
        'revoked cannot change status');

    echo "Activity PostgreSQL smoke passed: tenant, enrollment, status, revocation.\n";
} finally {
    $db->rollBack();
}
