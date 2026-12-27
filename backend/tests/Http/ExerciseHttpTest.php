<?php

declare(strict_types=1);

namespace AcademIA\Tests\Http;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalExerciseAllowance;
use AcademIA\Infrastructure\Security\SymfonyCredentialHasher;
use AcademIA\Kernel;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** SPEC-029: formative exercises through the full HTTP stack on PostgreSQL, synthetic rows only. */
final class ExerciseHttpTest extends TestCase
{
    private const PASSWORD = 'Spec029-test-only-password';
    private const G1 = '00000000-0000-4000-8029-000000000001';
    private const G2 = '00000000-0000-4000-8029-000000000002';
    private const F1 = '00000000-0000-4000-8029-000000000011';
    private const F2 = '00000000-0000-4000-8029-000000000012';
    private const S1 = '00000000-0000-4000-8029-000000000021';
    private const S2 = '00000000-0000-4000-8029-000000000022';
    private const S3 = '00000000-0000-4000-8029-000000000023';
    private const SUBJECT = '00000000-0000-4000-8029-000000000041';
    private const OTHER_SUBJECT = '00000000-0000-4000-8029-000000000042';
    private const FOREIGN_SUBJECT = '00000000-0000-4000-8029-000000000043';
    private const TOPIC = '00000000-0000-4000-8029-000000000051';
    private const PENDING_TOPIC = '00000000-0000-4000-8029-000000000052';
    private const ARCHIVED_TOPIC = '00000000-0000-4000-8029-000000000053';
    private const UNENROLLED_TOPIC = '00000000-0000-4000-8029-000000000054';
    private const FOREIGN_TOPIC = '00000000-0000-4000-8029-000000000055';
    private const ANSWER = 'Una fracción reparte un todo en partes iguales. Por ejemplo, media pizza es 1/2 de la pizza entera.';

    private Connection $db;
    private Kernel $kernel;
    private string|false $previousFlag;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if ($url === false || $url === '' || !in_array(getenv('APP_ENV'), ['dev', 'test'], true)) {
            self::markTestSkipped('PostgreSQL integration database not configured.');
        }
        $this->previousFlag = getenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS');
        putenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes');

        $this->db = ConnectionFactory::create($url);
        $this->removeFixtures();
        $this->seedFixtures();
        $this->kernel = new Kernel('phpunit', false);
    }

    protected function tearDown(): void
    {
        if (isset($this->kernel)) {
            $this->kernel->shutdown();
        }
        if (isset($this->db)) {
            $this->removeFixtures();
            $this->db->close();
        }
        if (isset($this->previousFlag)) {
            putenv($this->previousFlag === false
                ? 'ACADEMIA_ALLOW_SYNTHETIC_STUDENTS'
                : 'ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=' . $this->previousFlag);
        }
    }

    public function testStudentPractisesValidatedTopicAndAnswerIsEncryptedAtRest(): void
    {
        $guardian = $this->guardianJar('spec029-g1@example.invalid');
        $this->validate($guardian, self::TOPIC, true);
        $topics = self::decoded($this->http($guardian, 'GET', '/api/families/' . self::F1 . '/curriculum'))['topics'];
        self::assertTrue(array_column($topics, 'validated', 'id')[self::TOPIC]);
        self::assertFalse(array_column($topics, 'validated', 'id')[self::PENDING_TOPIC]);

        $student = $this->studentJar($guardian, self::S1);
        $overview = self::decoded($this->http($student, 'GET', '/api/student/exercises'));
        // Only taught, validated, active topics of an enrolled subject are offered.
        self::assertSame([self::TOPIC], array_column($overview['topics'], 'id'));
        self::assertSame([], $overview['exercises']);

        $id = $this->propose($student, self::TOPIC);
        $answered = $this->http($student, 'POST', "/api/student/exercises/$id/answer", ['answer' => self::ANSWER],
            $this->csrfHeader($student));
        self::assertSame(200, $answered->getStatusCode());

        $listed = $this->http($student, 'GET', '/api/student/exercises');
        $exercise = self::decoded($listed)['exercises'][0];
        self::assertSame(['answered', self::ANSWER, self::TOPIC], [$exercise['status'], $exercise['answer'], $exercise['topicId']]);
        self::assertSame(['criteria', 'nextStep'], array_keys($exercise['feedback']));
        self::assertSame([true, true, true], array_column($exercise['feedback']['criteria'], 'met'));
        self::assertDoesNotMatchRegularExpression('/"(score|grade|nota)"/', (string) $listed->getContent());

        $row = $this->db->fetchAssociative('SELECT answer_ciphertext, feedback_ciphertext FROM study_exercise WHERE id = ?', [$id]);
        foreach ($row as $ciphertext) {
            self::assertStringStartsWith('ac1:', (string) $ciphertext);
            self::assertStringNotContainsString('fracción', (string) $ciphertext);
            self::assertStringNotContainsString('desarrollo', (string) $ciphertext);
        }

        // An exercise is answered once; the guardian of the family reads it, others cannot.
        self::assertSame(404, $this->http($student, 'POST', "/api/student/exercises/$id/answer", ['answer' => 'Otra'],
            $this->csrfHeader($student))->getStatusCode());
        $seen = $this->http($guardian, 'GET', '/api/families/' . self::F1 . '/demo-students/' . self::S1 . '/exercises');
        self::assertSame(200, $seen->getStatusCode());
        self::assertSame(self::ANSWER, self::decoded($seen)['exercises'][0]['answer']);
        // The session listener adds max-age=0/must-revalidate; what matters is private and no-store.
        self::assertTrue($seen->headers->hasCacheControlDirective('no-store'));
        self::assertTrue($seen->headers->hasCacheControlDirective('private'));
        $other = $this->guardianJar('spec029-g2@example.invalid');
        foreach ([[$other, self::F1, self::S1], [$other, self::F2, self::S1], [$guardian, self::F1, self::S3],
            [$guardian, self::F2, self::S3]] as [$jar, $family, $profile]) {
            self::assertSame(404, $this->http($jar, 'GET', "/api/families/$family/demo-students/$profile/exercises")
                ->getStatusCode(), "$family $profile");
        }
    }

    public function testNotValidatedArchivedUnenrolledOrForeignTopicsAreRejected(): void
    {
        $guardian = $this->guardianJar('spec029-g1@example.invalid');
        $this->validate($guardian, self::TOPIC, true);
        $this->validate($guardian, self::TOPIC, false);
        $student = $this->studentJar($guardian, self::S1);

        foreach ([self::TOPIC, self::PENDING_TOPIC, self::ARCHIVED_TOPIC, self::UNENROLLED_TOPIC, self::FOREIGN_TOPIC] as $topic) {
            $response = $this->http($student, 'POST', '/api/student/exercises', ['topicId' => $topic], $this->csrfHeader($student));
            self::assertSame(404, $response->getStatusCode(), $topic);
        }
        self::assertSame([], self::decoded($this->http($student, 'GET', '/api/student/exercises'))['topics']);
        self::assertSame(0, $this->rows('study_exercise'));
        self::assertSame(0, $this->rows('tutor_exercise_usage'));
    }

    public function testRetiredOrArchivedValidationVoidsPendingExercises(): void
    {
        $guardian = $this->guardianJar('spec029-g1@example.invalid');
        $this->validate($guardian, self::TOPIC, true);
        $student = $this->studentJar($guardian, self::S1);
        $id = $this->propose($student, self::TOPIC);

        // Retiring and re-validating does not revive an exercise proposed under the old validation.
        $this->validate($guardian, self::TOPIC, false);
        $this->assertAnswerRejected($student, $id);
        $this->validate($guardian, self::TOPIC, true);
        $this->assertAnswerRejected($student, $id);
        $this->assertVoided($student, $id);

        // Archiving clears the validation, so restoring the topic does not revive its pending exercises.
        $fresh = $this->propose($student, self::TOPIC);
        $this->patchTopic($guardian, ['archived' => true]);
        $this->assertAnswerRejected($student, $fresh);
        $this->patchTopic($guardian, ['archived' => false]);
        self::assertNull($this->db->fetchOne('SELECT validated_at FROM study_topic WHERE id = ?', [self::TOPIC]));
        self::assertSame([], self::decoded($this->http($student, 'GET', '/api/student/exercises'))['topics']);
        $this->assertAnswerRejected($student, $fresh);
        $this->assertVoided($student, $fresh);

        // The same holds when the subject above the topic is archived and restored.
        $this->validate($guardian, self::TOPIC, true);
        $third = $this->propose($student, self::TOPIC);
        $this->patchCatalog($guardian, 'subject', self::SUBJECT, ['archived' => true]);
        $this->patchCatalog($guardian, 'subject', self::SUBJECT, ['archived' => false]);
        self::assertNull($this->db->fetchOne('SELECT validated_at FROM study_topic WHERE id = ?', [self::TOPIC]));
        $this->validate($guardian, self::TOPIC, true);
        $this->assertAnswerRejected($student, $third);
        $this->assertVoided($student, $third);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT count(*) FROM study_exercise WHERE answered_at IS NOT NULL
            AND family_id = ?', [self::F1]));
    }

    public function testListingMarksOnlyCurrentPendingExercisesAsAnswerable(): void
    {
        $guardian = $this->guardianJar('spec029-g1@example.invalid');
        $this->validate($guardian, self::TOPIC, true);
        $student = $this->studentJar($guardian, self::S1);
        $id = $this->propose($student, self::TOPIC);
        self::assertSame('proposed', $this->exerciseStatus($student, $id));

        $this->validate($guardian, self::TOPIC, false);
        $this->assertVoided($student, $id);
        // The guardian sees the same status; voided rows carry no answer or feedback.
        $seen = self::decoded($this->http($guardian, 'GET', '/api/families/' . self::F1 . '/demo-students/' . self::S1 . '/exercises'));
        self::assertSame(['voided', null, null], [$seen['exercises'][0]['status'], $seen['exercises'][0]['answer'],
            $seen['exercises'][0]['feedback']]);
    }

    public function testRenamingATopicRequiresValidatingItAgain(): void
    {
        $guardian = $this->guardianJar('spec029-g1@example.invalid');
        $this->validate($guardian, self::TOPIC, true);
        $student = $this->studentJar($guardian, self::S1);
        $id = $this->propose($student, self::TOPIC);

        // Same name (after trimming) keeps the validation; a new name clears it.
        $this->patchTopic($guardian, ['name' => ' Fracciones ']);
        self::assertSame([self::TOPIC], array_column(self::decoded($this->http($student, 'GET', '/api/student/exercises'))['topics'], 'id'));
        $this->patchTopic($guardian, ['name' => 'Geometría']);
        self::assertNull($this->db->fetchOne('SELECT validated_at FROM study_topic WHERE id = ?', [self::TOPIC]));
        self::assertSame([], self::decoded($this->http($student, 'GET', '/api/student/exercises'))['topics']);
        self::assertSame(404, $this->http($student, 'POST', '/api/student/exercises', ['topicId' => self::TOPIC],
            $this->csrfHeader($student))->getStatusCode());
        $this->assertAnswerRejected($student, $id);

        // After validating the new content, the old Fracciones exercise still cannot be corrected.
        $this->validate($guardian, self::TOPIC, true);
        $this->assertAnswerRejected($student, $id);
        $fresh = $this->propose($student, self::TOPIC);
        self::assertSame(200, $this->http($student, 'POST', "/api/student/exercises/$fresh/answer", ['answer' => self::ANSWER],
            $this->csrfHeader($student))->getStatusCode());
    }

    public function testOnlyTheOwnStudentPractisesAndGuardiansCannotUseStudentRoutes(): void
    {
        $guardian = $this->guardianJar('spec029-g1@example.invalid');
        $this->validate($guardian, self::TOPIC, true);
        $owner = $this->studentJar($guardian, self::S1);
        $id = $this->propose($owner, self::TOPIC);

        $sibling = $this->studentJar($guardian, self::S2);
        self::assertSame([], self::decoded($this->http($sibling, 'GET', '/api/student/exercises'))['exercises']);
        self::assertSame(404, $this->http($sibling, 'POST', "/api/student/exercises/$id/answer", ['answer' => 'Intrusa'],
            $this->csrfHeader($sibling))->getStatusCode());
        self::assertSame(404, $this->http($sibling, 'GET', '/api/families/' . self::F1 . '/demo-students/' . self::S1 . '/exercises')
            ->getStatusCode());

        $forged = ['HTTP_X_ACADEMIA_CSRF' => str_repeat('c', 64)];
        self::assertSame(404, $this->http($guardian, 'GET', '/api/student/exercises')->getStatusCode());
        self::assertSame(404, $this->http($guardian, 'POST', '/api/student/exercises', ['topicId' => self::TOPIC], $forged)
            ->getStatusCode());
        self::assertSame(404, $this->http($guardian, 'POST', "/api/student/exercises/$id/answer", ['answer' => 'Tutor'], $forged)
            ->getStatusCode());
        self::assertNull($this->db->fetchOne('SELECT answered_at FROM study_exercise WHERE id = ?', [$id]));

        // A topic with practice history cannot be deleted (it can still be archived).
        $token = (string) self::decoded($this->http($guardian, 'GET', '/api/auth/curriculum-csrf'))['token'];
        self::assertSame(409, $this->http($guardian, 'DELETE', '/api/families/' . self::F1 . '/curriculum/topic/' . self::TOPIC,
            null, ['HTTP_X_ACADEMIA_CSRF' => $token])->getStatusCode());
    }

    public function testDailyQuotaAndFamilyBudgetStopRequestsAtomically(): void
    {
        $guardian = $this->guardianJar('spec029-g1@example.invalid');
        $this->validate($guardian, self::TOPIC, true);
        $student = $this->studentJar($guardian, self::S1);
        $today = "(NOW() AT TIME ZONE 'UTC')::date";

        $this->db->executeStatement("INSERT INTO tutor_exercise_usage (family_id, student_id, usage_date, request_count)
            VALUES (?, ?, $today, ?)", [self::F1, self::S1, DbalExerciseAllowance::DAILY_EXERCISES]);
        $this->assertLimit($student, '/api/student/exercises', ['topicId' => self::TOPIC], 'daily_quota_exceeded');
        self::assertSame(0, $this->rows('study_exercise'));

        // Budget refusal rolls back the quota unit reserved in the same transaction.
        $this->db->executeStatement('DELETE FROM tutor_exercise_usage WHERE family_id = ?', [self::F1]);
        $this->db->executeStatement("INSERT INTO tutor_daily_budget (family_id, budget_date, reserved_tokens, reserved_cents)
            VALUES (?, $today, 99000, 0)", [self::F1]);
        $this->assertLimit($student, '/api/student/exercises', ['topicId' => self::TOPIC], 'budget_exhausted');
        self::assertSame(0, $this->rows('tutor_exercise_usage'));

        $this->db->executeStatement('UPDATE tutor_daily_budget SET reserved_tokens = 0 WHERE family_id = ?', [self::F1]);
        $id = $this->propose($student, self::TOPIC);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT request_count FROM tutor_exercise_usage WHERE family_id = ?', [self::F1]));
        self::assertSame(DbalExerciseAllowance::ENVELOPE_TOKENS,
            (int) $this->db->fetchOne('SELECT reserved_tokens FROM tutor_daily_budget WHERE family_id = ?', [self::F1]));

        $this->db->executeStatement('UPDATE tutor_daily_budget SET reserved_cents = 999 WHERE family_id = ?', [self::F1]);
        $this->assertLimit($student, "/api/student/exercises/$id/answer", ['answer' => self::ANSWER], 'budget_exhausted');
        self::assertNull($this->db->fetchOne('SELECT answered_at FROM study_exercise WHERE id = ?', [$id]));
    }

    public function testMutationsNeedSingleUseCsrfAndStrictJson(): void
    {
        $guardian = $this->guardianJar('spec029-g1@example.invalid');
        $this->validate($guardian, self::TOPIC, true);
        $student = $this->studentJar($guardian, self::S1);
        $path = '/api/student/exercises';

        self::assertSame(403, $this->http($student, 'POST', $path, ['topicId' => self::TOPIC])->getStatusCode());
        self::assertSame(403, $this->http($student, 'POST', $path, ['topicId' => self::TOPIC],
            ['HTTP_X_ACADEMIA_CSRF' => str_repeat('b', 64)])->getStatusCode());
        $header = $this->csrfHeader($student);
        self::assertSame(415, $this->http($student, 'POST', $path, null, $header + ['CONTENT_TYPE' => 'text/plain'])->getStatusCode());
        foreach ([['topicId' => self::TOPIC, 'studentId' => self::S2], [self::TOPIC], ['topicId' => 'fractions'], []] as $body) {
            self::assertSame(400, $this->http($student, 'POST', $path, $body, $header)->getStatusCode());
        }
        $long = ['answer' => str_repeat('a', 1001)];
        self::assertSame(201, $this->http($student, 'POST', $path, ['topicId' => self::TOPIC], $header)->getStatusCode());
        self::assertSame(403, $this->http($student, 'POST', $path, ['topicId' => self::TOPIC], $header)->getStatusCode());
        $id = (string) $this->db->fetchOne('SELECT id FROM study_exercise WHERE family_id = ?', [self::F1]);
        self::assertSame(400, $this->http($student, 'POST', "$path/$id/answer", $long, $this->csrfHeader($student))->getStatusCode());
        self::assertSame(1, $this->rows('study_exercise'));
    }

    /** @param array<string,string> $jar */
    private function assertLimit(array &$jar, string $path, array $body, string $error): void
    {
        $response = $this->http($jar, 'POST', $path, $body, $this->csrfHeader($jar));
        self::assertSame(429, $response->getStatusCode());
        self::assertSame(['error' => $error], self::decoded($response));
    }

    /** @param array<string,string> $jar */
    private function propose(array &$jar, string $topic): string
    {
        $response = $this->http($jar, 'POST', '/api/student/exercises', ['topicId' => $topic], $this->csrfHeader($jar));
        self::assertSame(201, $response->getStatusCode());

        return (string) self::decoded($response)['id'];
    }

    /** @param array<string,string> $jar */
    private function validate(array &$jar, string $topic, bool $validated): void
    {
        $this->patchTopic($jar, ['validated' => $validated], $topic);
    }

    /** @param array<string,string> $jar @param array<string,mixed> $change */
    private function patchTopic(array &$jar, array $change, string $topic = self::TOPIC): void
    {
        $this->patchCatalog($jar, 'topic', $topic, $change);
    }

    /** @param array<string,string> $jar */
    private function patchCatalog(array &$jar, string $kind, string $id, array $change): void
    {
        $token = (string) self::decoded($this->http($jar, 'GET', '/api/auth/curriculum-csrf'))['token'];
        $response = $this->http($jar, 'PATCH', '/api/families/' . self::F1 . "/curriculum/$kind/$id",
            $change, ['HTTP_X_ACADEMIA_CSRF' => $token]);
        self::assertSame(200, $response->getStatusCode());
    }

    /** @param array<string,string> $jar */
    private function exerciseStatus(array &$jar, string $id): ?string
    {
        $exercises = self::decoded($this->http($jar, 'GET', '/api/student/exercises'))['exercises'];

        return array_column($exercises, 'status', 'id')[$id] ?? null;
    }

    /** @param array<string,string> $jar */
    private function assertVoided(array &$jar, string $id): void
    {
        self::assertSame('voided', $this->exerciseStatus($jar, $id));
    }

    /** @param array<string,string> $jar */
    private function assertAnswerRejected(array &$jar, string $id): void
    {
        self::assertSame(404, $this->http($jar, 'POST', "/api/student/exercises/$id/answer", ['answer' => self::ANSWER],
            $this->csrfHeader($jar))->getStatusCode());
        self::assertNull($this->db->fetchOne('SELECT answered_at FROM study_exercise WHERE id = ?', [$id]));
    }

    private function rows(string $table): int
    {
        return (int) $this->db->fetchOne("SELECT count(*) FROM $table WHERE family_id IN (?, ?)", [self::F1, self::F2]);
    }

    /** @param array<string,string> $jar */
    private function http(array &$jar, string $method, string $uri, ?array $json = null, array $server = []): Response
    {
        if ($json !== null) {
            $server += ['CONTENT_TYPE' => 'application/json'];
        }
        $content = $json === null ? null : json_encode($json, JSON_THROW_ON_ERROR);
        $response = $this->kernel->handle(Request::create($uri, $method, [], $jar, [], $server, $content));
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($jar[$cookie->getName()]);
            } else {
                $jar[$cookie->getName()] = (string) $cookie->getValue();
            }
        }

        return $response;
    }

    /** @return array<string,string> */
    private function guardianJar(string $email): array
    {
        $jar = [];
        $login = $this->http($jar, 'POST', '/api/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertSame(200, $login->getStatusCode());

        return $jar;
    }

    /** @param array<string,string> $guardian @return array<string,string> */
    private function studentJar(array &$guardian, string $profile): array
    {
        $token = (string) self::decoded($this->http($guardian, 'GET', '/api/auth/student-access-csrf'))['token'];
        $issued = $this->http($guardian, 'POST', '/api/families/' . self::F1 . "/demo-students/$profile/access", null,
            ['HTTP_X_ACADEMIA_CSRF' => $token]);
        self::assertSame(201, $issued->getStatusCode());
        $jar = [];
        self::assertSame(200, $this->http($jar, 'POST', '/api/auth/student-access',
            ['code' => self::decoded($issued)['code']])->getStatusCode());

        return $jar;
    }

    /** @param array<string,string> $jar @return array<string,string> */
    private function csrfHeader(array &$jar): array
    {
        return ['HTTP_X_ACADEMIA_CSRF' => (string) self::decoded($this->http($jar, 'GET', '/api/auth/student-csrf'))['token']];
    }

    /** @return array<string,mixed> */
    private static function decoded(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, 16, JSON_THROW_ON_ERROR);
    }

    private function seedFixtures(): void
    {
        $hash = (new SymfonyCredentialHasher())->hash(self::PASSWORD);
        $rows = [
            ['app_user', ['id' => self::G1, 'email' => 'spec029-g1@example.invalid', 'password_hash' => $hash]],
            ['app_user', ['id' => self::G2, 'email' => 'spec029-g2@example.invalid', 'password_hash' => $hash]],
            ['family', ['id' => self::F1, 'display_name' => 'SPEC029 A']],
            ['family', ['id' => self::F2, 'display_name' => 'SPEC029 B']],
            ['family_membership', ['family_id' => self::F1, 'user_id' => self::G1, 'role' => 'guardian']],
            ['family_membership', ['family_id' => self::F2, 'user_id' => self::G2, 'role' => 'guardian']],
        ];
        foreach ([[self::S1, self::F1, self::G1, 1], [self::S2, self::F1, self::G1, 2], [self::S3, self::F2, self::G2, 3]]
            as [$profile, $family, $guardian, $n]) {
            $rows[] = ['student_profile', ['id' => $profile, 'family_id' => $family, 'display_name' => "Demo $n"]];
            $rows[] = ['demo_student_registration', ['student_id' => $profile, 'family_id' => $family, 'guardian_id' => $guardian]];
        }
        foreach ([[self::F1, '31'], [self::F2, '32']] as [$family, $n]) {
            $rows[] = ['study_course', ['id' => "00000000-0000-4000-8029-0000000000$n", 'family_id' => $family, 'name' => 'Curso']];
        }
        $courseA = '00000000-0000-4000-8029-000000000031';
        foreach ([[self::SUBJECT, self::F1, $courseA], [self::OTHER_SUBJECT, self::F1, $courseA],
            [self::FOREIGN_SUBJECT, self::F2, '00000000-0000-4000-8029-000000000032']] as [$subject, $family, $course]) {
            $rows[] = ['study_subject', ['id' => $subject, 'family_id' => $family, 'course_id' => $course, 'name' => 'Matemáticas']];
        }
        foreach ([[self::F1, self::SUBJECT, self::S1], [self::F1, self::SUBJECT, self::S2], [self::F2, self::FOREIGN_SUBJECT, self::S3]]
            as [$family, $subject, $profile]) {
            $rows[] = ['study_enrollment', ['family_id' => $family, 'subject_id' => $subject, 'student_id' => $profile]];
        }
        $validated = '2027-01-01 00:00:00+00';
        foreach ([
            [self::TOPIC, self::F1, self::SUBJECT, null, null],
            [self::PENDING_TOPIC, self::F1, self::SUBJECT, null, null],
            [self::ARCHIVED_TOPIC, self::F1, self::SUBJECT, $validated, $validated],
            [self::UNENROLLED_TOPIC, self::F1, self::OTHER_SUBJECT, $validated, null],
            [self::FOREIGN_TOPIC, self::F2, self::FOREIGN_SUBJECT, $validated, null],
        ] as [$topic, $family, $subject, $validatedAt, $archivedAt]) {
            $rows[] = ['study_topic', ['id' => $topic, 'family_id' => $family, 'subject_id' => $subject, 'name' => 'Fracciones',
                'validated_at' => $validatedAt, 'archived_at' => $archivedAt]];
        }
        foreach ($rows as [$table, $row]) {
            $this->db->insert($table, $row);
        }
    }

    private function removeFixtures(): void
    {
        $users = $this->db->fetchFirstColumn(
            'SELECT user_id FROM student_access_account WHERE family_id IN (?, ?)', [self::F1, self::F2],
        );
        $this->db->executeStatement('DELETE FROM family WHERE id IN (?, ?)', [self::F1, self::F2]);
        foreach ([...$users, self::G1, self::G2] as $user) {
            $this->db->delete('app_user', ['id' => $user]);
        }
    }
}
