<?php

declare(strict_types=1);

namespace AcademIA\Tests\Http;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Security\AcademicReadRecorder;
use AcademIA\Infrastructure\Security\SymfonyCredentialHasher;
use AcademIA\Kernel;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** SPEC-032: export, erasure and access log through the full HTTP stack on PostgreSQL, synthetic rows only. */
final class StudentPrivacyHttpTest extends TestCase
{
    private const PASSWORD = 'Spec032-test-only-password';
    private const G1 = '00000000-0000-4000-8032-000000000001';
    private const G2 = '00000000-0000-4000-8032-000000000002';
    private const F1 = '00000000-0000-4000-8032-000000000011';
    private const F2 = '00000000-0000-4000-8032-000000000012';
    private const S1 = '00000000-0000-4000-8032-000000000021';
    private const S2 = '00000000-0000-4000-8032-000000000022';
    private const S3 = '00000000-0000-4000-8032-000000000023';
    private const SUBJECT = '00000000-0000-4000-8032-000000000041';
    private const FOREIGN_SUBJECT = '00000000-0000-4000-8032-000000000042';
    private const TOPIC = '00000000-0000-4000-8032-000000000051';
    private const ACT_S1 = '00000000-0000-4000-8032-000000000061';
    private const ACT_S2 = '00000000-0000-4000-8032-000000000062';
    private const ACT_S3 = '00000000-0000-4000-8032-000000000063';
    private const RES_S1 = '00000000-0000-4000-8032-000000000071';
    private const RES_S2 = '00000000-0000-4000-8032-000000000072';
    private const RES_S3 = '00000000-0000-4000-8032-000000000073';
    private const NOTE_S1 = 'Repasar las fracciones equivalentes con Demo 1.';
    private const NOTE_S2 = 'Nota-del-hermano-SPEC032';
    private const COMMENT = 'Buen ejemplo, pero explica qué parte es el denominador.';
    private const ANSWER = 'Una fracción reparte un todo en partes iguales. Por ejemplo, media pizza es 1/2 de la pizza entera.';
    // Every table with a student_id column, from the schema; a new one must be added to export and erasure.
    private const STUDENT_TABLES = [
        'academic_access_log', 'academic_resource', 'demo_student_registration', 'family_membership',
        'student_access_account', 'student_access_code', 'study_activity', 'study_enrollment', 'study_exercise',
        'study_exercise_review', 'study_private_note', 'tutor_exercise_usage',
    ];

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
            $this->unblockAccessLog();
            $this->removeFixtures();
            $this->db->close();
        }
        if (isset($this->previousFlag)) {
            putenv($this->previousFlag === false
                ? 'ACADEMIA_ALLOW_SYNTHETIC_STUDENTS'
                : 'ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=' . $this->previousFlag);
        }
    }

    public function testExportContainsEverythingOfTheStudentAndNothingOfOthers(): void
    {
        $guardian = $this->guardianJar('spec032-g1@example.invalid');
        $this->prepareStudentData($guardian);
        self::assertSame(self::STUDENT_TABLES, $this->studentTables());
        self::assertSame(200, $this->http($guardian, 'GET', $this->studentPath(self::F1, self::S1, '/progress'))->getStatusCode());

        $response = $this->http($guardian, 'GET', $this->studentPath(self::F1, strtoupper(self::S1), '/export'));
        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        $export = self::decoded($response);
        self::assertSame(['format', 'generatedAt', 'familyId', 'student', 'studentAccess', 'enrollments', 'activities',
            'exercises', 'exerciseUsage', 'academicResources', 'accessLog'], array_keys($export));
        self::assertSame(['id' => self::S1, 'alias' => 'Demo 1'], array_diff_key($export['student'], ['registeredAt' => 1]));
        self::assertSame(self::F1, $export['familyId']);

        self::assertSame(['Matemáticas'], array_column($export['enrollments'], 'subjectName'));
        self::assertSame([[self::ACT_S1, 'Deber de Demo 1', self::NOTE_S1]],
            array_map(static fn (array $a): array => [$a['id'], $a['title'], $a['note']], $export['activities']));
        self::assertCount(1, $export['exercises']);
        $exercise = $export['exercises'][0];
        self::assertSame([self::ANSWER, 'Fracciones'], [$exercise['answer'], $exercise['topicName']]);
        self::assertCount(3, $exercise['feedback']['criteria']);
        self::assertSame([['overridden', self::COMMENT, 'spec032-g1@example.invalid']], array_map(
            static fn (array $r): array => [$r['decision'], $r['comment'], $r['reviewer']], $exercise['reviews']));
        self::assertSame(1, $export['exerciseUsage'][0]['count']);
        self::assertIsString($export['studentAccess']['accountCreatedAt']);
        self::assertCount(1, $export['studentAccess']['codes']);
        self::assertIsString($export['studentAccess']['codes'][0]['usedAt']);
        self::assertSame([self::RES_S1], array_column($export['academicResources'], 'id'));
        self::assertContains(['resource' => 'progress', 'actorRole' => 'guardian', 'actor' => 'spec032-g1@example.invalid'],
            array_map(static fn (array $e): array => array_diff_key($e, ['accessedAt' => 1]), $export['accessLog']));

        // Nothing of the sibling, the other family, ciphertexts or credentials.
        $encoded = json_encode($export, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([self::S2, self::S3, self::F2, self::ACT_S2, self::ACT_S3, self::RES_S2, self::RES_S3, self::NOTE_S2,
            'Ajena', 'ac1:', 'token_hash', 'password', 'spec032-g2'] as $foreign) {
            self::assertStringNotContainsString($foreign, $encoded);
        }
    }

    public function testErasureLeavesNoRowOfTheStudentAndKeepsEveryoneElse(): void
    {
        $guardian = $this->guardianJar('spec032-g1@example.invalid');
        $student = $this->prepareStudentData($guardian);
        $account = (string) $this->db->fetchOne('SELECT user_id FROM student_access_account WHERE student_id = ?', [self::S1]);
        $before = $this->studentRows(self::S2) + ['S3' => $this->studentRows(self::S3)];

        $response = $this->http($guardian, 'POST', $this->studentPath(self::F1, self::S1, '/erasure'), ['confirm' => 'Demo 1'],
            $this->csrfHeader($guardian, '/api/auth/privacy-csrf'));
        self::assertSame([200, ['erased' => true]], [$response->getStatusCode(), self::decoded($response)]);

        // Checked in the database: no table keeps a row of the student, nor its code-only account.
        self::assertSame(array_fill_keys(self::STUDENT_TABLES, 0), $this->studentRows(self::S1));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT count(*) FROM student_profile WHERE id = ?', [self::S1]));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT count(*) FROM app_user WHERE id = ?', [$account]));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT count(*) FROM family_membership WHERE user_id = ?', [$account]));
        self::assertSame($before, $this->studentRows(self::S2) + ['S3' => $this->studentRows(self::S3)]);
        self::assertSame(1, $this->studentRows(self::S2)['study_private_note']);

        // Only the erasure itself stays in the family log, without the student.
        self::assertSame([[null, self::G1, 'guardian']], array_map('array_values', $this->db->fetchAllAssociative(
            "SELECT student_id, actor_id, actor_role FROM academic_access_log WHERE family_id = ? AND resource = 'erasure'",
            [self::F1])));
        self::assertSame(404, $this->http($guardian, 'GET', $this->studentPath(self::F1, self::S1, '/export'))->getStatusCode());
        self::assertNotSame(200, $this->http($student, 'GET', '/api/student/overview')->getStatusCode());
        self::assertSame(200, $this->http($guardian, 'GET', $this->studentPath(self::F1, self::S2, '/export'))->getStatusCode());
    }

    public function testOnlyAGuardianOfTheFamilyExportsOrErasesWithSingleUseCsrf(): void
    {
        $guardian = $this->guardianJar('spec032-g1@example.invalid');
        $other = $this->guardianJar('spec032-g2@example.invalid');
        $student = $this->studentJar($guardian, self::S1);
        $confirm = ['confirm' => 'Demo 1'];

        // Foreign family, foreign profile in the own path, sibling of another family and the student: 404.
        foreach ([[$other, self::F1, self::S1], [$other, self::F2, self::S1], [$guardian, self::F2, self::S3],
            [$guardian, self::F1, self::S3], [$guardian, self::F2, self::S1], [$student, self::F1, self::S1]]
            as [$jar, $family, $profile]) {
            self::assertSame(404, $this->http($jar, 'GET', $this->studentPath($family, $profile, '/export'))->getStatusCode());
            self::assertSame(404, $this->http($jar, 'POST', $this->studentPath($family, $profile, '/erasure'), $confirm,
                $this->csrfHeader($jar, '/api/auth/privacy-csrf'))->getStatusCode(), "$family $profile");
        }

        $path = $this->studentPath(self::F1, self::S1, '/erasure');
        self::assertSame(403, $this->http($guardian, 'POST', $path, $confirm)->getStatusCode());
        self::assertSame(403, $this->http($guardian, 'POST', $path, $confirm, ['HTTP_X_ACADEMIA_CSRF' => str_repeat('b', 64)])
            ->getStatusCode());
        $header = $this->csrfHeader($guardian, '/api/auth/privacy-csrf');
        self::assertSame(415, $this->http($guardian, 'POST', $path, null, $header + ['CONTENT_TYPE' => 'text/plain'])
            ->getStatusCode());
        foreach ([[], ['Demo 1'], ['confirm' => 'Nombre real'], ['confirm' => 'Demo 1', 'studentId' => self::S2]] as $body) {
            self::assertSame(400, $this->http($guardian, 'POST', $path, $body, $header)->getStatusCode(), json_encode($body));
        }
        $mismatch = $this->http($guardian, 'POST', $path, ['confirm' => 'Demo 2'], $header);
        self::assertSame([409, ['error' => 'confirmation_mismatch']], [$mismatch->getStatusCode(), self::decoded($mismatch)]);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT count(*) FROM student_profile WHERE id = ?', [self::S1]));

        // The pilot switch closes both routes.
        putenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=no');
        self::assertSame(404, $this->http($guardian, 'POST', $path, $confirm, $header)->getStatusCode());
        self::assertSame(404, $this->http($guardian, 'GET', $this->studentPath(self::F1, self::S1, '/export'))->getStatusCode());
        putenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes');

        self::assertSame(200, $this->http($guardian, 'POST', $path, $confirm, $header)->getStatusCode());
        self::assertSame(403, $this->http($guardian, 'POST', $this->studentPath(self::F1, self::S2, '/erasure'),
            ['confirm' => 'Demo 2'], $header)->getStatusCode());
        self::assertSame(1, (int) $this->db->fetchOne('SELECT count(*) FROM student_profile WHERE id = ?', [self::S2]));
    }

    public function testEveryAcademicReadIsLoggedOnceAndDeniedReadsAreNot(): void
    {
        $guardian = $this->guardianJar('spec032-g1@example.invalid');
        $student = $this->studentJar($guardian, self::S1);
        $this->saveNote($guardian, self::ACT_S1, self::NOTE_S1);
        $account = (string) $this->db->fetchOne('SELECT user_id FROM student_access_account WHERE student_id = ?', [self::S1]);
        $f1 = '/api/families/' . self::F1;
        $before = $this->logRows();

        foreach ([
            [$guardian, "$f1/demo-students", 'demo_students', null, self::G1, 'guardian'],
            [$guardian, "$f1/curriculum", 'curriculum', null, self::G1, 'guardian'],
            [$guardian, "$f1/activities", 'activities', null, self::G1, 'guardian'],
            [$guardian, "$f1/activities/" . self::ACT_S1 . '/note', 'activity_note', self::S1, self::G1, 'guardian'],
            [$guardian, "$f1/weekly-plan?studentId=" . self::S1 . '&weekStart=2027-03-15&dailyMinutes=60', 'weekly_plan',
                self::S1, self::G1, 'guardian'],
            [$guardian, "$f1/resources/" . self::RES_S1 . '/access', 'resource_access', self::S1, self::G1, 'guardian'],
            [$guardian, $this->studentPath(self::F1, self::S1, '/exercises'), 'exercises', self::S1, self::G1, 'guardian'],
            [$guardian, $this->studentPath(self::F1, self::S1, '/progress'), 'progress', self::S1, self::G1, 'guardian'],
            [$guardian, $this->studentPath(self::F1, self::S1, '/export'), 'export', self::S1, self::G1, 'guardian'],
            [$student, '/api/student/overview', 'student_overview', self::S1, $account, 'student'],
            [$student, '/api/student/weekly-plan?weekStart=2027-03-15', 'student_plan', self::S1, $account, 'student'],
            [$student, '/api/student/exercises', 'exercises', self::S1, $account, 'student'],
            [$student, '/api/student/progress', 'progress', self::S1, $account, 'student'],
        ] as [$jar, $uri, $resource, $profile, $actor, $role]) {
            self::assertSame(200, $this->http($jar, 'GET', $uri)->getStatusCode(), $uri);
            self::assertSame([$profile, $actor, $role, $resource], array_values((array) $this->db->fetchAssociative(
                'SELECT student_id, actor_id, actor_role, resource FROM academic_access_log
                 WHERE family_id = ? ORDER BY id DESC LIMIT 1', [self::F1])), $uri);
        }
        self::assertSame($before + 13, $this->logRows());

        // Denied reads, mutations and CSRF tokens write nothing.
        $other = $this->guardianJar('spec032-g2@example.invalid');
        self::assertSame(404, $this->http($other, 'GET', "$f1/activities")->getStatusCode());
        self::assertSame(404, $this->http($other, 'GET', $this->studentPath(self::F1, self::S1, '/export'))->getStatusCode());
        self::assertSame(404, $this->http($student, 'GET', $this->studentPath(self::F1, self::S1, '/progress'))->getStatusCode());
        $this->csrfHeader($guardian, '/api/auth/privacy-csrf');
        self::assertSame($before + 13, $this->logRows());

        // Append-only: an entry cannot be rewritten.
        try {
            $this->db->executeStatement("UPDATE academic_access_log SET resource = 'curriculum' WHERE family_id = ?", [self::F1]);
            self::fail('An access log entry must not be rewritten.');
        } catch (DbalException $exception) {
            self::assertStringContainsString('append-only', $exception->getMessage());
        }
    }

    public function testOwnerOfTheReadActivityOrResourceWinsOverAQueryStudentId(): void
    {
        $guardian = $this->guardianJar('spec032-g1@example.invalid');
        $this->saveNote($guardian, self::ACT_S1, self::NOTE_S1);
        $f1 = '/api/families/' . self::F1;
        $spoof = '?studentId=' . self::S2;
        self::assertSame(200, $this->http($guardian, 'GET', "$f1/activities/" . self::ACT_S1 . "/note$spoof")->getStatusCode());
        self::assertSame(200, $this->http($guardian, 'GET', "$f1/resources/" . self::RES_S1 . "/access$spoof")->getStatusCode());
        self::assertSame([[self::S1, 'activity_note'], [self::S1, 'resource_access']], array_map('array_values',
            $this->db->fetchAllAssociative("SELECT student_id, resource FROM academic_access_log WHERE family_id = ?
                AND resource IN ('activity_note', 'resource_access') ORDER BY id", [self::F1])));

        // Both reads appear in Demo 1's export and none in the sibling's.
        $entries = static fn (array $export): array => array_column($export['accessLog'], 'resource');
        $own = $entries(self::decoded($this->http($guardian, 'GET', $this->studentPath(self::F1, self::S1, '/export'))));
        $sibling = $entries(self::decoded($this->http($guardian, 'GET', $this->studentPath(self::F1, self::S2, '/export'))));
        self::assertContains('activity_note', $own);
        self::assertContains('resource_access', $own);
        self::assertSame([], array_intersect(['activity_note', 'resource_access'], $sibling));
    }

    public function testAReadThatCannotBeLoggedIsNotServed(): void
    {
        $guardian = $this->guardianJar('spec032-g1@example.invalid');
        $this->db->executeStatement('CREATE OR REPLACE FUNCTION spec032_block_log() RETURNS trigger AS $$
            BEGIN RAISE EXCEPTION \'blocked by test\'; END $$ LANGUAGE plpgsql');
        $this->db->executeStatement('CREATE TRIGGER spec032_block_log BEFORE INSERT ON academic_access_log
            FOR EACH ROW EXECUTE FUNCTION spec032_block_log()');

        $response = $this->http($guardian, 'GET', $this->studentPath(self::F1, self::S1, '/export'));
        self::assertSame([503, ['error' => 'access_log_unavailable']], [$response->getStatusCode(), self::decoded($response)]);
        self::assertStringNotContainsString('Demo 1', (string) $response->getContent());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function testEveryAcademicReadRouteIsRecorded(): void
    {
        $this->kernel->boot();
        $routes = $this->kernel->getContainer()->get('router')->getRouteCollection();
        $reads = [];
        foreach ($routes as $routeName => $route) {
            if (in_array('GET', $route->getMethods(), true) && preg_match('#^/api/(families/|student/)#', $route->getPath()) === 1) {
                $reads[] = $routeName;
            }
        }
        sort($reads);
        $recorded = array_keys(AcademicReadRecorder::ROUTES);
        sort($recorded);
        self::assertSame($recorded, $reads);
    }

    /**
     * Validates the topic; Demo 1 answers one exercise that G1 overrides; both siblings get a guardian note.
     * @param array<string,string> $guardian @return array<string,string> the student's session
     */
    private function prepareStudentData(array &$guardian): array
    {
        $token = (string) self::decoded($this->http($guardian, 'GET', '/api/auth/curriculum-csrf'))['token'];
        self::assertSame(200, $this->http($guardian, 'PATCH', '/api/families/' . self::F1 . '/curriculum/topic/' . self::TOPIC,
            ['validated' => true], ['HTTP_X_ACADEMIA_CSRF' => $token])->getStatusCode());
        $student = $this->studentJar($guardian, self::S1);
        $proposed = $this->http($student, 'POST', '/api/student/exercises', ['topicId' => self::TOPIC],
            $this->csrfHeader($student, '/api/auth/student-csrf'));
        self::assertSame(201, $proposed->getStatusCode());
        $id = (string) self::decoded($proposed)['id'];
        self::assertSame(200, $this->http($student, 'POST', "/api/student/exercises/$id/answer", ['answer' => self::ANSWER],
            $this->csrfHeader($student, '/api/auth/student-csrf'))->getStatusCode());
        self::assertSame(201, $this->http($guardian, 'POST', $this->studentPath(self::F1, self::S1, "/exercises/$id/review"),
            ['decision' => 'overridden', 'comment' => self::COMMENT], $this->csrfHeader($guardian, '/api/auth/progress-csrf'))
            ->getStatusCode());
        $this->saveNote($guardian, self::ACT_S1, self::NOTE_S1);
        $this->saveNote($guardian, self::ACT_S2, self::NOTE_S2);

        return $student;
    }

    /** @param array<string,string> $guardian */
    private function saveNote(array &$guardian, string $activity, string $note): void
    {
        self::assertSame(200, $this->http($guardian, 'PUT', '/api/families/' . self::F1 . "/activities/$activity/note",
            ['note' => $note], $this->csrfHeader($guardian, '/api/auth/activity-csrf'))->getStatusCode());
    }

    /** @return list<string> */
    private function studentTables(): array
    {
        $tables = $this->db->fetchFirstColumn("SELECT table_name FROM information_schema.columns
            WHERE table_schema = current_schema() AND column_name = 'student_id'");
        sort($tables, SORT_STRING);

        return $tables;
    }

    /** @return array<string,int> rows per table that reference the student */
    private function studentRows(string $profile): array
    {
        $rows = [];
        foreach ($this->studentTables() as $table) {
            $rows[$table] = (int) $this->db->fetchOne("SELECT count(*) FROM $table WHERE student_id = ?", [$profile]);
        }

        return $rows;
    }

    private function logRows(): int
    {
        return (int) $this->db->fetchOne('SELECT count(*) FROM academic_access_log WHERE family_id IN (?, ?)', [self::F1, self::F2]);
    }

    private function unblockAccessLog(): void
    {
        $this->db->executeStatement('DROP TRIGGER IF EXISTS spec032_block_log ON academic_access_log');
        $this->db->executeStatement('DROP FUNCTION IF EXISTS spec032_block_log()');
    }

    private function studentPath(string $family, string $profile, string $suffix): string
    {
        return "/api/families/$family/demo-students/$profile$suffix";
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
        self::assertSame(200, $this->http($jar, 'POST', '/api/auth/login', ['email' => $email, 'password' => self::PASSWORD])
            ->getStatusCode());

        return $jar;
    }

    /** @param array<string,string> $guardian @return array<string,string> */
    private function studentJar(array &$guardian, string $profile): array
    {
        $issued = $this->http($guardian, 'POST', $this->studentPath(self::F1, $profile, '/access'), null,
            $this->csrfHeader($guardian, '/api/auth/student-access-csrf'));
        self::assertSame(201, $issued->getStatusCode());
        $jar = [];
        self::assertSame(200, $this->http($jar, 'POST', '/api/auth/student-access',
            ['code' => self::decoded($issued)['code']])->getStatusCode());

        return $jar;
    }

    /** @param array<string,string> $jar @return array<string,string> */
    private function csrfHeader(array &$jar, string $path): array
    {
        $response = $this->http($jar, 'GET', $path);

        return ['HTTP_X_ACADEMIA_CSRF' => $response->getStatusCode() === 200 ? (string) self::decoded($response)['token'] : ''];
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
        foreach ([[self::G1, 1], [self::G2, 2]] as [$user, $n]) {
            $rows[] = ['app_user', ['id' => $user, 'email' => "spec032-g$n@example.invalid", 'password_hash' => $hash]];
        }
        $rows[] = ['family', ['id' => self::F1, 'display_name' => 'SPEC032 A']];
        $rows[] = ['family', ['id' => self::F2, 'display_name' => 'SPEC032 B']];
        $rows[] = ['family_membership', ['family_id' => self::F1, 'user_id' => self::G1, 'role' => 'guardian']];
        $rows[] = ['family_membership', ['family_id' => self::F2, 'user_id' => self::G2, 'role' => 'guardian']];
        foreach ([[self::S1, self::F1, self::G1, 1], [self::S2, self::F1, self::G1, 2], [self::S3, self::F2, self::G2, 3]]
            as [$profile, $family, $guardian, $n]) {
            $rows[] = ['student_profile', ['id' => $profile, 'family_id' => $family, 'display_name' => "Demo $n"]];
            $rows[] = ['demo_student_registration', ['student_id' => $profile, 'family_id' => $family, 'guardian_id' => $guardian]];
        }
        foreach ([[self::F1, self::SUBJECT, '31'], [self::F2, self::FOREIGN_SUBJECT, '32']] as [$family, $subject, $n]) {
            $course = "00000000-0000-4000-8032-0000000000$n";
            $rows[] = ['study_course', ['id' => $course, 'family_id' => $family, 'name' => 'Curso']];
            $rows[] = ['study_subject', ['id' => $subject, 'family_id' => $family, 'course_id' => $course, 'name' => 'Matemáticas']];
        }
        foreach ([[self::F1, self::SUBJECT, self::S1], [self::F1, self::SUBJECT, self::S2], [self::F2, self::FOREIGN_SUBJECT, self::S3]]
            as [$family, $subject, $profile]) {
            $rows[] = ['study_enrollment', ['family_id' => $family, 'subject_id' => $subject, 'student_id' => $profile]];
        }
        $rows[] = ['study_topic', ['id' => self::TOPIC, 'family_id' => self::F1, 'subject_id' => self::SUBJECT, 'name' => 'Fracciones']];
        foreach ([[self::ACT_S1, self::F1, self::SUBJECT, self::S1, 'Deber de Demo 1'],
            [self::ACT_S2, self::F1, self::SUBJECT, self::S2, 'Deber del hermano'],
            [self::ACT_S3, self::F2, self::FOREIGN_SUBJECT, self::S3, 'Ajena SPEC032']] as [$id, $family, $subject, $profile, $title]) {
            $rows[] = ['study_activity', ['id' => $id, 'family_id' => $family, 'subject_id' => $subject, 'student_id' => $profile,
                'kind' => 'assignment', 'title' => $title, 'due_date' => '2027-03-17']];
        }
        foreach ([[self::RES_S1, self::F1, self::S1], [self::RES_S2, self::F1, self::S2], [self::RES_S3, self::F2, self::S3]]
            as [$id, $family, $profile]) {
            $rows[] = ['academic_resource', ['id' => $id, 'family_id' => $family, 'student_id' => $profile, 'kind' => 'material']];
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
        $this->db->executeStatement('DELETE FROM academic_resource WHERE family_id IN (?, ?)', [self::F1, self::F2]);
        $this->db->executeStatement('DELETE FROM family_membership WHERE family_id IN (?, ?) AND role = ?',
            [self::F1, self::F2, 'student']);
        $this->db->executeStatement('DELETE FROM family WHERE id IN (?, ?)', [self::F1, self::F2]);
        foreach ([...$users, self::G1, self::G2] as $user) {
            $this->db->delete('app_user', ['id' => $user]);
        }
    }
}
