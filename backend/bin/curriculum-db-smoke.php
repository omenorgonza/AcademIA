<?php

declare(strict_types=1);

if (getenv('CI') !== 'true' || getenv('APP_ENV') !== 'test'
    || parse_url((string) getenv('DATABASE_URL'), PHP_URL_PATH) !== '/academia_e2e') {
    fwrite(STDERR, "Curriculum smoke requires disposable academia_e2e CI database.\n");
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

use AcademIA\Curriculum\CurriculumHasDependencies;
use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalCurriculumRepository;
use AcademIA\Infrastructure\Persistence\DbalDemoStudentRepository;

$db = ConnectionFactory::create((string) getenv('DATABASE_URL'));
$catalog = new DbalCurriculumRepository($db);
$demos = new DbalDemoStudentRepository($db);
$a = '00000000-0000-4000-8000-000000000711';
$b = '00000000-0000-4000-8000-000000000719';
$studentActor = '00000000-0000-4000-8000-000000000712';
$familyA = '00000000-0000-4000-8000-000000000713';
$familyB = '00000000-0000-4000-8000-000000000714';

$check = static function (bool $pass, string $description): void {
    if (!$pass) {
        throw new RuntimeException("Curriculum smoke: $description");
    }
};

$db->beginTransaction();
try {
    $check($catalog->snapshot($studentActor, $familyA) === null, 'student must not read curriculum');
    $check($catalog->create($studentActor, $familyA, 'course', ['name' => 'Forbidden']) === null,
        'student must not create course');
    $check($catalog->create($a, $familyB, 'course', ['name' => 'Forbidden']) === null,
        'guardian cannot create in foreign family');

    $course = $catalog->create($a, $familyA, 'course', ['name' => '2 ESO']);
    $check(is_string($course), 'course creation');
    $check($catalog->create($b, $familyB, 'subject', ['courseId' => $course, 'name' => 'Cross Family']) === null,
        'foreign course must not be referenced');
    $subject = $catalog->create($a, $familyA, 'subject', ['courseId' => $course, 'name' => 'Matematicas']);
    $check(is_string($subject), 'subject creation');
    $topic = $catalog->create($a, $familyA, 'topic', ['subjectId' => $subject, 'name' => 'Fracciones']);
    $check(is_string($topic), 'topic creation');

    $demoStudent = $demos->createForGuardian($a, $familyA, 'Demo 188');
    $check(is_string($demoStudent), 'create demo profile for enrollment');
    $check($catalog->create($b, $familyB, 'enrollment',
        ['subjectId' => $subject, 'studentId' => $demoStudent]) === null,
        'foreign subject enrollment denied');
    $check($catalog->create($a, $familyA, 'enrollment',
        ['subjectId' => $subject, 'studentId' => '00000000-0000-4000-8000-000000000715']) === null,
        'existing student without demo registration must be denied');
    $enrolled = $catalog->create($a, $familyA, 'enrollment',
        ['subjectId' => $subject, 'studentId' => $demoStudent]);
    $check($enrolled === $subject, 'synthetic enrollment succeeds');
    $check(count($catalog->snapshot($a, $familyA)['topics'] ?? []) === 1, 'topic persisted');

    // SPEC-026: rename, archive and dependency-aware deletion stay inside the family.
    $check($catalog->update($b, $familyB, 'topic', $topic, ['archived' => true]) === null,
        'foreign guardian cannot archive');
    $check($catalog->update($studentActor, $familyA, 'topic', $topic, ['name' => 'Otro']) === null,
        'student cannot rename');
    $check($catalog->update($a, $familyA, 'topic', $topic, ['name' => 'Fracciones II']) === true, 'rename topic');
    $check($catalog->update($a, $familyA, 'topic', $topic, ['archived' => true]) === true, 'archive topic');
    $topics = array_column($catalog->snapshot($a, $familyA)['topics'] ?? [], null, 'id');
    $check(($topics[$topic]['archived'] ?? null) === true && $topics[$topic]['name'] === 'Fracciones II',
        'archived flag and new name exposed');
    try {
        $catalog->delete($a, $familyA, 'subject', $subject);
        throw new RuntimeException('Subject with topics incorrectly deleted');
    } catch (CurriculumHasDependencies) {
        // Expected conflict.
    }
    $check($catalog->delete($b, $familyB, 'topic', $topic) === null, 'foreign guardian cannot delete');
    $check($catalog->delete($a, $familyA, 'topic', $topic) === true, 'unused topic deleted');
    $check($catalog->create($a, $familyA, 'topic', ['subjectId' => $subject, 'name' => 'Decimales']) !== null,
        'active subject still accepts topics');
    $check($catalog->update($a, $familyA, 'course', $course, ['archived' => true]) === true, 'archive course');
    $check($catalog->create($a, $familyA, 'subject', ['courseId' => $course, 'name' => 'Nueva']) === null,
        'archived course rejects new subjects');
    $check($catalog->update($a, $familyA, 'course', $course, ['archived' => false]) === true, 'restore course');

    try {
        $catalog->create($a, $familyA, 'enrollment',
            ['subjectId' => $subject, 'studentId' => $demoStudent]);
        throw new RuntimeException('Duplicate enrollment incorrectly accepted');
    } catch (DomainException) {
        // Expected conflict.
    }

    $db->executeStatement(
        'UPDATE family_membership SET is_active = FALSE WHERE family_id = :family AND user_id = :actor',
        ['family' => $familyA, 'actor' => $a],
    );
    $check($catalog->snapshot($a, $familyA) === null, 'revoked guardian denied read');
    $check($catalog->create($a, $familyA, 'course', ['name' => 'Forbidden']) === null,
        'revoked guardian denied creation');

    echo "Curriculum PostgreSQL smoke passed: hierarchy, isolation, synthetic enrollment, replay, revocation.\n";
} finally {
    $db->rollBack();
}
