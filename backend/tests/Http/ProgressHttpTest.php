<?php

declare(strict_types=1);

namespace AcademIA\Tests\Http;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Security\SymfonyCredentialHasher;
use AcademIA\Kernel;
use AcademIA\Progress\ProgressRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** SPEC-030: progress and guardian review through the full HTTP stack on PostgreSQL, synthetic rows only. */
final class ProgressHttpTest extends TestCase
{
    private const PASSWORD = 'Spec030-test-only-password';
    private const G1 = '00000000-0000-4000-8030-000000000001';
    private const G2 = '00000000-0000-4000-8030-000000000002';
    private const G3 = '00000000-0000-4000-8030-000000000003';
    private const F1 = '00000000-0000-4000-8030-000000000011';
    private const F2 = '00000000-0000-4000-8030-000000000012';
    private const S1 = '00000000-0000-4000-8030-000000000021';
    private const S2 = '00000000-0000-4000-8030-000000000022';
    private const S3 = '00000000-0000-4000-8030-000000000023';
    private const COURSE = '00000000-0000-4000-8030-000000000031';
    private const FOREIGN_COURSE = '00000000-0000-4000-8030-000000000032';
    private const SUBJECT = '00000000-0000-4000-8030-000000000041';
    private const FOREIGN_SUBJECT = '00000000-0000-4000-8030-000000000042';
    private const TOPIC = '00000000-0000-4000-8030-000000000051';
    private const COMMENT = 'Tu ejemplo de la pizza es correcto, pero repasa qué es el denominador.';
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

    public function testGuardiansReviewWithTraceabilityAndTheStudentSeesUpdatedProgress(): void
    {
        $guardian = $this->guardianJar('spec030-g1@example.invalid');
        $student = $this->studentJar($guardian, self::S1);
        $id = $this->answeredExercise($guardian, $student);

        $before = self::decoded($this->http($student, 'GET', '/api/student/progress'));
        self::assertSame(['proposed' => 0, 'answered' => 1, 'voided' => 0, 'reviewed' => 0, 'overridden' => 0,
            'criteriaMet' => 3, 'criteriaTotal' => 3], $before['exercises']);
        self::assertSame(['Fracciones'], array_column($before['topics'], 'topicName'));
        // The student never learns whether the guardian keeps private notes.
        self::assertSame(['assignments' => ['completed' => 1, 'total' => 1], 'exams' => ['completed' => 0, 'total' => 1]],
            $before['activities']);
        $seen = $this->http($guardian, 'GET', $this->studentPath(self::F1, self::S1, '/progress'));
        self::assertSame(1, self::decoded($seen)['activities']['withNote']);
        self::assertTrue($seen->headers->hasCacheControlDirective('no-store'));
        self::assertTrue($seen->headers->hasCacheControlDirective('private'));

        // Two guardians of the family: one confirms, the other overrides with an explanation.
        $this->review($guardian, self::F1, self::S1, $id, ['decision' => 'confirmed']);
        $second = $this->guardianJar('spec030-g3@example.invalid');
        $this->review($second, self::F1, self::S1, $id, ['decision' => 'overridden', 'comment' => '  ' . self::COMMENT . ' ']);

        $after = self::decoded($this->http($student, 'GET', '/api/student/progress'));
        self::assertSame([1, 1, 0, 0], [$after['exercises']['reviewed'], $after['exercises']['overridden'],
            $after['exercises']['criteriaMet'], $after['exercises']['criteriaTotal']]);
        $own = self::decoded($this->http($student, 'GET', '/api/student/exercises'))['exercises'][0];
        self::assertSame(['decision', 'comment', 'reviewedAt'], array_keys($own['review']));
        self::assertSame(['overridden', self::COMMENT], [$own['review']['decision'], $own['review']['comment']]);
        self::assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', $own['review']['reviewedAt']);
        // Students see the effective review, not the history nor which guardian made it.
        self::assertArrayNotHasKey('reviews', $own);

        $history = self::decoded($this->http($guardian, 'GET', $this->studentPath(self::F1, self::S1, '/exercises')));
        $reviews = $history['exercises'][0]['reviews'];
        self::assertSame(['spec030-g3@example.invalid', 'spec030-g1@example.invalid'], array_column($reviews, 'reviewer'));
        self::assertSame(['overridden', 'confirmed'], array_column($reviews, 'decision'));
        self::assertSame([self::COMMENT, null], array_column($reviews, 'comment'));

        $rows = $this->db->fetchAllAssociative('SELECT reviewer_id, comment_ciphertext FROM study_exercise_review
            WHERE exercise_id = ? ORDER BY created_at', [$id]);
        self::assertSame([self::G1, self::G3], array_column($rows, 'reviewer_id'));
        self::assertNull($rows[0]['comment_ciphertext']);
        self::assertStringStartsWith('ac1:', (string) $rows[1]['comment_ciphertext']);
        self::assertStringNotContainsString('pizza', (string) $rows[1]['comment_ciphertext']);
    }

    public function testReviewHistoryIsAppendOnlyAndSurvivesTheReviewerAccount(): void
    {
        $guardian = $this->guardianJar('spec030-g1@example.invalid');
        $student = $this->studentJar($guardian, self::S1);
        $id = $this->answeredExercise($guardian, $student);
        $second = $this->guardianJar('spec030-g3@example.invalid');
        $this->review($second, self::F1, self::S1, $id, ['decision' => 'overridden', 'comment' => self::COMMENT]);

        try {
            $this->db->executeStatement("UPDATE study_exercise_review SET decision = 'confirmed' WHERE exercise_id = ?", [$id]);
            self::fail('A review must not be rewritten.');
        } catch (DbalException $exception) {
            self::assertStringContainsString('append-only', $exception->getMessage());
        }

        // Deleting the reviewer account keeps the review, its decision and date.
        $this->db->delete('app_user', ['id' => self::G3]);
        $reviews = self::decoded($this->http($guardian, 'GET', $this->studentPath(self::F1, self::S1, '/exercises')))
            ['exercises'][0]['reviews'];
        self::assertSame([['overridden', self::COMMENT, null]],
            array_map(static fn (array $r): array => [$r['decision'], $r['comment'], $r['reviewer']], $reviews));
    }

    public function testOnlyAGuardianOfTheFamilyReadsProgressOrReviewsAnAnsweredExercise(): void
    {
        $guardian = $this->guardianJar('spec030-g1@example.invalid');
        $student = $this->studentJar($guardian, self::S1);
        $id = $this->answeredExercise($guardian, $student);
        $pending = $this->propose($student);
        $other = $this->guardianJar('spec030-g2@example.invalid');
        $confirm = ['decision' => 'confirmed'];

        // Unanswered, sibling path, foreign family, foreign profile: 404 without effects, even with a valid CSRF.
        foreach ([[$guardian, self::F1, self::S1, $pending], [$guardian, self::F1, self::S2, $id],
            [$guardian, self::F2, self::S1, $id], [$guardian, self::F1, self::S3, $id],
            [$other, self::F1, self::S1, $id], [$other, self::F2, self::S3, $id]] as [$jar, $family, $profile, $exercise]) {
            $response = $this->http($jar, 'POST', $this->studentPath($family, $profile, "/exercises/$exercise/review"),
                $confirm, $this->csrfHeader($jar, '/api/auth/progress-csrf'));
            self::assertSame(404, $response->getStatusCode(), "$family $profile $exercise");
        }
        foreach ([[$other, self::F1, self::S1], [$other, self::F2, self::S1], [$guardian, self::F2, self::S3],
            [$guardian, self::F1, self::S3]] as [$jar, $family, $profile]) {
            self::assertSame(404, $this->http($jar, 'GET', $this->studentPath($family, $profile, '/progress'))->getStatusCode());
        }
        self::assertSame(0, $this->rows('study_exercise_review'));

        // Students only read their own progress; guardians cannot use the student route.
        self::assertSame(404, $this->http($guardian, 'GET', '/api/student/progress')->getStatusCode());
        self::assertSame(404, $this->http($student, 'GET', $this->studentPath(self::F1, self::S1, '/progress'))->getStatusCode());
        self::assertSame(404, $this->http($student, 'POST', $this->studentPath(self::F1, self::S1, "/exercises/$id/review"),
            $confirm, ['HTTP_X_ACADEMIA_CSRF' => str_repeat('c', 64)])->getStatusCode());
        $sibling = $this->studentJar($guardian, self::S2);
        self::assertSame(0, self::decoded($this->http($sibling, 'GET', '/api/student/progress'))['exercises']['answered']);

        // The pilot switch closes every progress route.
        putenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=no');
        self::assertSame(404, $this->http($guardian, 'GET', $this->studentPath(self::F1, self::S1, '/progress'))->getStatusCode());
        self::assertSame(404, $this->http($student, 'GET', '/api/student/progress')->getStatusCode());
    }

    public function testReviewNeedsSingleUseCsrfStrictJsonAndIsBounded(): void
    {
        $guardian = $this->guardianJar('spec030-g1@example.invalid');
        $student = $this->studentJar($guardian, self::S1);
        $id = $this->answeredExercise($guardian, $student);
        $path = $this->studentPath(self::F1, self::S1, "/exercises/$id/review");

        self::assertSame(403, $this->http($guardian, 'POST', $path, ['decision' => 'confirmed'])->getStatusCode());
        self::assertSame(403, $this->http($guardian, 'POST', $path, ['decision' => 'confirmed'],
            ['HTTP_X_ACADEMIA_CSRF' => str_repeat('b', 64)])->getStatusCode());
        $header = $this->csrfHeader($guardian, '/api/auth/progress-csrf');
        self::assertSame(415, $this->http($guardian, 'POST', $path, null, $header + ['CONTENT_TYPE' => 'text/plain'])
            ->getStatusCode());
        foreach ([[], ['confirmed'], ['decision' => 'graded'], ['decision' => 'overridden'],
            ['decision' => 'confirmed', 'score' => 10], ['decision' => 'confirmed', 'comment' => str_repeat('a', 501)],
            ['decision' => 'confirmed', 'studentId' => self::S2]] as $body) {
            self::assertSame(400, $this->http($guardian, 'POST', $path, $body, $header)->getStatusCode(), json_encode($body));
        }
        self::assertSame(201, $this->http($guardian, 'POST', $path, ['decision' => 'confirmed'], $header)->getStatusCode());
        self::assertSame(403, $this->http($guardian, 'POST', $path, ['decision' => 'confirmed'], $header)->getStatusCode());

        // At most MAX_REVIEWS per exercise: the next one is refused without storing anything.
        for ($i = 1; $i < ProgressRepository::MAX_REVIEWS; $i++) {
            $this->db->insert('study_exercise_review', ['id' => sprintf('00000000-0000-4000-8030-%012d', 900 + $i),
                'family_id' => self::F1, 'student_id' => self::S1, 'exercise_id' => $id, 'decision' => 'confirmed']);
        }
        $limit = $this->http($guardian, 'POST', $path, ['decision' => 'confirmed'], $this->csrfHeader($guardian, '/api/auth/progress-csrf'));
        self::assertSame([409, ['error' => 'review_limit_reached']], [$limit->getStatusCode(), self::decoded($limit)]);
        self::assertSame(ProgressRepository::MAX_REVIEWS, $this->rows('study_exercise_review'));
    }

    /** Validates the topic, then the student asks for and answers one exercise. @param array<string,string> $guardian */
    private function answeredExercise(array &$guardian, array &$student): string
    {
        $token = (string) self::decoded($this->http($guardian, 'GET', '/api/auth/curriculum-csrf'))['token'];
        self::assertSame(200, $this->http($guardian, 'PATCH', '/api/families/' . self::F1 . '/curriculum/topic/' . self::TOPIC,
            ['validated' => true], ['HTTP_X_ACADEMIA_CSRF' => $token])->getStatusCode());
        $id = $this->propose($student);
        self::assertSame(200, $this->http($student, 'POST', "/api/student/exercises/$id/answer", ['answer' => self::ANSWER],
            $this->csrfHeader($student, '/api/auth/student-csrf'))->getStatusCode());

        return $id;
    }

    /** @param array<string,string> $student */
    private function propose(array &$student): string
    {
        $response = $this->http($student, 'POST', '/api/student/exercises', ['topicId' => self::TOPIC],
            $this->csrfHeader($student, '/api/auth/student-csrf'));
        self::assertSame(201, $response->getStatusCode());

        return (string) self::decoded($response)['id'];
    }

    /** @param array<string,string> $jar @param array<string,mixed> $body */
    private function review(array &$jar, string $family, string $profile, string $id, array $body): void
    {
        $response = $this->http($jar, 'POST', $this->studentPath($family, $profile, "/exercises/$id/review"), $body,
            $this->csrfHeader($jar, '/api/auth/progress-csrf'));
        self::assertSame(201, $response->getStatusCode());
    }

    private function studentPath(string $family, string $profile, string $suffix): string
    {
        return "/api/families/$family/demo-students/$profile$suffix";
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
        $issued = $this->http($guardian, 'POST', $this->studentPath(self::F1, $profile, '/access'), null,
            ['HTTP_X_ACADEMIA_CSRF' => $token]);
        self::assertSame(201, $issued->getStatusCode());
        $jar = [];
        self::assertSame(200, $this->http($jar, 'POST', '/api/auth/student-access',
            ['code' => self::decoded($issued)['code']])->getStatusCode());

        return $jar;
    }

    /** @param array<string,string> $jar @return array<string,string> */
    private function csrfHeader(array &$jar, string $path): array
    {
        return ['HTTP_X_ACADEMIA_CSRF' => (string) self::decoded($this->http($jar, 'GET', $path))['token']];
    }

    /** @return array<string,mixed> */
    private static function decoded(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, 16, JSON_THROW_ON_ERROR);
    }

    private function seedFixtures(): void
    {
        $hash = (new SymfonyCredentialHasher())->hash(self::PASSWORD);
        $rows = [];
        foreach ([[self::G1, 1], [self::G2, 2], [self::G3, 3]] as [$user, $n]) {
            $rows[] = ['app_user', ['id' => $user, 'email' => "spec030-g$n@example.invalid", 'password_hash' => $hash]];
        }
        $rows[] = ['family', ['id' => self::F1, 'display_name' => 'SPEC030 A']];
        $rows[] = ['family', ['id' => self::F2, 'display_name' => 'SPEC030 B']];
        foreach ([[self::F1, self::G1], [self::F1, self::G3], [self::F2, self::G2]] as [$family, $user]) {
            $rows[] = ['family_membership', ['family_id' => $family, 'user_id' => $user, 'role' => 'guardian']];
        }
        foreach ([[self::S1, self::F1, self::G1, 1], [self::S2, self::F1, self::G1, 2], [self::S3, self::F2, self::G2, 3]]
            as [$profile, $family, $guardian, $n]) {
            $rows[] = ['student_profile', ['id' => $profile, 'family_id' => $family, 'display_name' => "Demo $n"]];
            $rows[] = ['demo_student_registration', ['student_id' => $profile, 'family_id' => $family, 'guardian_id' => $guardian]];
        }
        $rows[] = ['study_course', ['id' => self::COURSE, 'family_id' => self::F1, 'name' => 'Curso']];
        $rows[] = ['study_course', ['id' => self::FOREIGN_COURSE, 'family_id' => self::F2, 'name' => 'Curso']];
        $rows[] = ['study_subject', ['id' => self::SUBJECT, 'family_id' => self::F1, 'course_id' => self::COURSE,
            'name' => 'Matemáticas']];
        $rows[] = ['study_subject', ['id' => self::FOREIGN_SUBJECT, 'family_id' => self::F2, 'course_id' => self::FOREIGN_COURSE,
            'name' => 'Matemáticas']];
        foreach ([[self::F1, self::SUBJECT, self::S1], [self::F1, self::SUBJECT, self::S2], [self::F2, self::FOREIGN_SUBJECT, self::S3]]
            as [$family, $subject, $profile]) {
            $rows[] = ['study_enrollment', ['family_id' => $family, 'subject_id' => $subject, 'student_id' => $profile]];
        }
        $rows[] = ['study_topic', ['id' => self::TOPIC, 'family_id' => self::F1, 'subject_id' => self::SUBJECT, 'name' => 'Fracciones']];
        // One finished assignment and one exam with a guardian note (the ciphertext is never decrypted here).
        foreach ([['61', 'assignment', 'completed'], ['62', 'exam', 'pending']] as [$n, $kind, $status]) {
            $rows[] = ['study_activity', ['id' => "00000000-0000-4000-8030-0000000000$n", 'family_id' => self::F1,
                'subject_id' => self::SUBJECT, 'student_id' => self::S1, 'kind' => $kind, 'title' => "Actividad $n",
                'due_date' => '2027-03-19', 'status' => $status, 'completed_at' => $status === 'completed' ? '2027-03-18 10:00:00+00' : null]];
        }
        $rows[] = ['study_private_note', ['family_id' => self::F1, 'activity_id' => '00000000-0000-4000-8030-000000000062',
            'student_id' => self::S1, 'ciphertext' => 'ac1:fixture:' . str_repeat('A', 60)]];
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
        foreach ([...$users, self::G1, self::G2, self::G3] as $user) {
            $this->db->delete('app_user', ['id' => $user]);
        }
    }
}
