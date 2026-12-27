<?php

declare(strict_types=1);

namespace AcademIA\Tests\Http;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Security\SymfonyCredentialHasher;
use AcademIA\Kernel;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** SPEC-028: full HTTP stack (firewall, session, CSRF) against committed synthetic PostgreSQL rows. */
final class StudentAccessHttpTest extends TestCase
{
    private const PASSWORD = 'Spec028-test-only-password';
    private const G1 = '00000000-0000-4000-8028-000000000001';
    private const G2 = '00000000-0000-4000-8028-000000000002';
    private const F1 = '00000000-0000-4000-8028-000000000011';
    private const F2 = '00000000-0000-4000-8028-000000000012';
    private const S1 = '00000000-0000-4000-8028-000000000021';
    private const S2 = '00000000-0000-4000-8028-000000000022';
    private const S3 = '00000000-0000-4000-8028-000000000023';
    private const OWN = '00000000-0000-4000-8028-000000000041';
    private const SIBLING = '00000000-0000-4000-8028-000000000042';
    private const OWN_EXAM = '00000000-0000-4000-8028-000000000043';
    private const FOREIGN = '00000000-0000-4000-8028-000000000044';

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
        // 'phpunit' kernel env only switches to mock-file sessions; APP_ENV stays 'test'.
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

    public function testStudentSeesOwnPlanMarksHomeworkAndGuardianSeesIt(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $student = $this->studentJar($this->issueCode($guardian, self::F1, self::S1));

        $me = self::decoded($this->http($student, 'GET', '/api/auth/me'));
        self::assertTrue($me['studentAccess']);

        $overview = $this->http($student, 'GET', '/api/student/overview');
        self::assertSame(200, $overview->getStatusCode());
        $data = self::decoded($overview);
        self::assertSame('Demo 1', $data['alias']);
        self::assertEqualsCanonicalizing([self::OWN, self::OWN_EXAM], array_column($data['activities'], 'id'));

        $plan = self::decoded($this->http($student, 'GET', '/api/student/weekly-plan?weekStart=2027-03-15'));
        $planned = array_merge(...array_map(static fn (array $day): array => $day['items'], $plan['plan']['days']));
        self::assertContains('Own homework', array_column($planned, 'title'));
        self::assertNotContains('Sibling homework', array_column($planned, 'title'));

        $marked = $this->http($student, 'PATCH', '/api/student/activities/' . self::OWN,
            ['status' => 'completed'], $this->csrfHeader($student, '/api/auth/student-csrf'));
        self::assertSame(200, $marked->getStatusCode());

        $seen = self::decoded($this->http($guardian, 'GET', '/api/families/' . self::F1 . '/activities'));
        $byId = array_column($seen['activities'], 'status', 'id');
        self::assertSame('completed', $byId[self::OWN]);
        self::assertSame('pending', $byId[self::SIBLING]);
    }

    public function testStudentCannotChangeSiblingForeignOrExamActivities(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $student = $this->studentJar($this->issueCode($guardian, self::F1, self::S1));

        foreach ([self::SIBLING, self::FOREIGN, self::OWN_EXAM] as $activity) {
            $response = $this->http($student, 'PATCH', '/api/student/activities/' . $activity,
                ['status' => 'completed'], $this->csrfHeader($student, '/api/auth/student-csrf'));
            self::assertSame(404, $response->getStatusCode(), $activity);
        }
        self::assertSame(0, (int) $this->db->fetchOne(
            "SELECT count(*) FROM study_activity WHERE id IN (?, ?, ?) AND status = 'completed'",
            [self::SIBLING, self::FOREIGN, self::OWN_EXAM],
        ));
    }

    public function testStudentSessionIsDeniedEveryGuardianAction(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $student = $this->studentJar($this->issueCode($guardian, self::F1, self::S1));
        $before = $this->guardianStateSnapshot();
        // A forged header proves denial does not depend on a missing CSRF token.
        $forged = ['HTTP_X_ACADEMIA_CSRF' => str_repeat('c', 64)];
        $subject = '00000000-0000-4000-8028-000000000051';
        $s1 = self::S1;

        // Every guardian route in config/routes.yaml, for the own family and a foreign one.
        foreach ([self::F1, self::F2] as $f) {
            foreach ([
                ['GET', '/api/auth/families', null],
                ['GET', '/api/auth/family-creation-token', null],
                ['GET', '/api/auth/guardian-invitation-token', null],
                ['GET', '/api/auth/demo-student-csrf', null],
                ['GET', '/api/auth/curriculum-csrf', null],
                ['GET', '/api/auth/activity-csrf', null],
                ['GET', '/api/auth/tutor-csrf', null],
                ['GET', '/api/auth/student-access-csrf', null],
                ['POST', '/api/auth/student-access', ['code' => 'ABCD-EFGH-JKMN-PQ23']],
                ['POST', '/api/families', ['displayName' => 'Intrusa']],
                ['POST', '/api/guardian-invitations/accept', ['token' => str_repeat('d', 64)]],
                ['GET', "/api/families/$f/resources/" . self::OWN . '/access', null],
                ['POST', "/api/families/$f/guardian-invitations", ['email' => 'spec028-x@example.invalid']],
                ['GET', "/api/families/$f/demo-students", null],
                ['POST', "/api/families/$f/demo-students", []],
                ['DELETE', "/api/families/$f/demo-students/" . self::S2, null],
                ['GET', "/api/families/$f/curriculum", null],
                ['POST', "/api/families/$f/curriculum/course", ['name' => 'Intruso']],
                ['POST', "/api/families/$f/curriculum/subject", ['courseId' => self::OWN, 'name' => 'Intrusa']],
                ['POST', "/api/families/$f/curriculum/topic", ['subjectId' => $subject, 'name' => 'Intruso']],
                ['POST', "/api/families/$f/curriculum/enrollment", ['subjectId' => $subject, 'studentId' => $s1]],
                ['PATCH', "/api/families/$f/curriculum/subject/$subject", ['archived' => true]],
                ['PATCH', "/api/families/$f/curriculum/subject/$subject", ['name' => 'Intrusa']],
                ['PATCH', "/api/families/$f/curriculum/topic/$subject", ['validated' => true]],
                ['GET', "/api/families/$f/demo-students/$s1/exercises", null],
                ['GET', '/api/auth/progress-csrf', null],
                ['GET', "/api/families/$f/demo-students/$s1/progress", null],
                ['POST', "/api/families/$f/demo-students/$s1/exercises/" . self::OWN . '/review', ['decision' => 'confirmed']],
                ['GET', '/api/auth/privacy-csrf', null],
                ['GET', "/api/families/$f/demo-students/$s1/export", null],
                ['POST', "/api/families/$f/demo-students/$s1/erasure", ['confirm' => 'Demo 1']],
                ['DELETE', "/api/families/$f/curriculum/subject/$subject", null],
                ['GET', "/api/families/$f/activities", null],
                ['POST', "/api/families/$f/activities", ['subjectId' => $subject, 'studentId' => $s1,
                    'kind' => 'assignment', 'title' => 'Intrusa', 'dueDate' => '2027-03-19']],
                ['PATCH', "/api/families/$f/activities/" . self::SIBLING, ['status' => 'completed']],
                ['PATCH', "/api/families/$f/activities/" . self::OWN_EXAM, ['status' => 'completed']],
                ['PATCH', "/api/families/$f/activities/" . self::OWN, ['dueDate' => '2027-03-20']],
                ['DELETE', "/api/families/$f/activities/" . self::OWN, null],
                ['GET', "/api/families/$f/activities/" . self::OWN . '/note', null],
                ['PUT', "/api/families/$f/activities/" . self::OWN . '/note', ['note' => 'Intrusa']],
                ['GET', "/api/families/$f/weekly-plan?studentId=$s1&weekStart=2027-03-15&dailyMinutes=60", null],
                ['POST', "/api/families/$f/tutor/explain", ['studentId' => $s1, 'question' => 'Hola']],
                ['POST', "/api/families/$f/demo-students/" . self::S2 . '/access', null],
                ['DELETE', "/api/families/$f/demo-students/$s1/access", null],
            ] as [$method, $path, $body]) {
                $response = $this->http($student, $method, $path, $body, $forged);
                self::assertSame(404, $response->getStatusCode(), "$method $path");
            }
        }

        self::assertSame($before, $this->guardianStateSnapshot());
        self::assertSame(200, $this->http($student, 'GET', '/api/student/overview')->getStatusCode());
    }

    public function testCodeIsSingleUseAndMalformedOrForeignRequestsFail(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $code = $this->issueCode($guardian, self::F1, self::S1);
        $this->studentJar($code);

        $replay = [];
        self::assertSame(401, $this->http($replay, 'POST', '/api/auth/student-access', ['code' => $code])->getStatusCode());
        self::assertSame(401, $this->http($replay, 'POST', '/api/auth/student-access',
            ['code' => 'ABCD-EFGH-JKMN-PQ23'])->getStatusCode());
        self::assertSame(400, $this->http($replay, 'POST', '/api/auth/student-access', ['code' => 'nope'])->getStatusCode());
        self::assertSame(400, $this->http($replay, 'POST', '/api/auth/student-access',
            ['code' => $code, 'studentId' => self::S2])->getStatusCode());
        $form = $this->http($replay, 'POST', '/api/auth/student-access', null, ['CONTENT_TYPE' => 'text/plain']);
        self::assertSame(415, $form->getStatusCode());
        self::assertSame(401, $this->http($replay, 'GET', '/api/student/overview')->getStatusCode());
        self::assertSame(409, $this->http($guardian, 'POST', '/api/auth/student-access', ['code' => $code])->getStatusCode());
    }

    public function testReissuingInvalidatesPendingCodeAndRotatesPreviousSession(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $first = $this->studentJar($this->issueCode($guardian, self::F1, self::S1));
        $pending = $this->issueCode($guardian, self::F1, self::S1);
        $latest = $this->issueCode($guardian, self::F1, self::S1);

        $jar = [];
        self::assertSame(401, $this->http($jar, 'POST', '/api/auth/student-access', ['code' => $pending])->getStatusCode());
        $second = $this->studentJar($latest);
        self::assertSame(200, $this->http($second, 'GET', '/api/student/overview')->getStatusCode());
        self::assertSame(401, $this->http($first, 'GET', '/api/student/overview')->getStatusCode());
    }

    public function testExpiredCodeIsRejected(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $code = $this->issueCode($guardian, self::F1, self::S1);
        $this->db->executeStatement(
            "UPDATE student_access_code SET created_at = NOW() - INTERVAL '1 hour',
                 expires_at = NOW() - INTERVAL '1 minute' WHERE student_id = ?",
            [self::S1],
        );

        $jar = [];
        self::assertSame(401, $this->http($jar, 'POST', '/api/auth/student-access', ['code' => $code])->getStatusCode());
    }

    public function testRevocationEndsStudentSessionImmediately(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $student = $this->studentJar($this->issueCode($guardian, self::F1, self::S1));
        $pending = $this->issueCode($guardian, self::F1, self::S1);
        self::assertSame(200, $this->http($student, 'GET', '/api/student/overview')->getStatusCode());

        $revoked = $this->http($guardian, 'DELETE', '/api/families/' . self::F1 . '/demo-students/' . self::S1 . '/access',
            null, $this->csrfHeader($guardian, '/api/auth/student-access-csrf'));
        self::assertSame(200, $revoked->getStatusCode());

        self::assertSame(401, $this->http($student, 'GET', '/api/student/overview')->getStatusCode());
        $jar = [];
        self::assertSame(401, $this->http($jar, 'POST', '/api/auth/student-access', ['code' => $pending])->getStatusCode());
        self::assertSame(0, (int) $this->db->fetchOne(
            "SELECT count(*) FROM family_membership WHERE family_id = ? AND role = 'student'", [self::F1],
        ));
    }

    public function testActivationRequiresCsrfAndOwnFamilyDemoStudent(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $other = $this->guardianJar('spec028-g2@example.invalid');
        $path = static fn (string $family, string $student): string =>
            "/api/families/$family/demo-students/$student/access";

        self::assertSame(403, $this->http($guardian, 'POST', $path(self::F1, self::S1))->getStatusCode());
        self::assertSame(403, $this->http($guardian, 'POST', $path(self::F1, self::S1), null,
            ['HTTP_X_ACADEMIA_CSRF' => str_repeat('a', 64)])->getStatusCode());
        foreach ([[$other, self::F1, self::S1], [$guardian, self::F2, self::S3], [$guardian, self::F1, self::S3]]
            as [$jar, $family, $student]) {
            foreach (['POST', 'DELETE'] as $method) {
                $response = $this->http($jar, $method, $path($family, $student), null,
                    $this->csrfHeader($jar, '/api/auth/student-access-csrf'));
                self::assertSame(404, $response->getStatusCode(), "$method $family $student");
            }
        }
        self::assertSame(0, (int) $this->db->fetchOne('SELECT count(*) FROM student_access_code WHERE family_id IN (?, ?)',
            [self::F1, self::F2]));

        // A guardian CSRF token is single-use.
        $header = $this->csrfHeader($guardian, '/api/auth/student-access-csrf');
        self::assertSame(201, $this->http($guardian, 'POST', $path(self::F1, self::S1), null, $header)->getStatusCode());
        self::assertSame(403, $this->http($guardian, 'POST', $path(self::F1, self::S1), null, $header)->getStatusCode());
    }

    public function testStudentMutationNeedsSingleUseCsrf(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $student = $this->studentJar($this->issueCode($guardian, self::F1, self::S1));
        $path = '/api/student/activities/' . self::OWN;

        self::assertSame(403, $this->http($student, 'PATCH', $path, ['status' => 'completed'])->getStatusCode());
        self::assertSame(403, $this->http($student, 'PATCH', $path, ['status' => 'completed'],
            ['HTTP_X_ACADEMIA_CSRF' => str_repeat('b', 64)])->getStatusCode());
        $header = $this->csrfHeader($student, '/api/auth/student-csrf');
        self::assertSame(200, $this->http($student, 'PATCH', $path, ['status' => 'completed'], $header)->getStatusCode());
        self::assertSame(403, $this->http($student, 'PATCH', $path, ['status' => 'pending'], $header)->getStatusCode());
    }

    public function testStudentMutationRejectsOversizedBodyWithoutSideEffects(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $student = $this->studentJar($this->issueCode($guardian, self::F1, self::S1));
        $path = '/api/student/activities/' . self::OWN;
        $header = $this->csrfHeader($student, '/api/auth/student-csrf');

        $oversized = ['status' => 'completed', 'padding' => str_repeat('x', 2048)];
        self::assertSame(415, $this->http($student, 'PATCH', $path, $oversized, $header)->getStatusCode());
        self::assertSame('pending', $this->db->fetchOne('SELECT status FROM study_activity WHERE id = ?', [self::OWN]));
        // A rejected request does not consume the token.
        self::assertSame(200, $this->http($student, 'PATCH', $path, ['status' => 'completed'], $header)->getStatusCode());
    }

    public function testCodeOnlyAccountNeverSignsInWithPassword(): void
    {
        $guardian = $this->guardianJar('spec028-g1@example.invalid');
        $this->studentJar($this->issueCode($guardian, self::F1, self::S1));
        $email = (string) $this->db->fetchOne(
            'SELECT u.email FROM student_access_account a JOIN app_user u ON u.id = a.user_id WHERE a.student_id = ?',
            [self::S1],
        );
        self::assertStringEndsWith('@student-access.example.invalid', $email);

        $jar = [];
        $login = $this->http($jar, 'POST', '/api/auth/login', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertSame(401, $login->getStatusCode());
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

    /** @param array<string,string> $jar */
    private function issueCode(array &$jar, string $family, string $student): string
    {
        $response = $this->http($jar, 'POST', "/api/families/$family/demo-students/$student/access", null,
            $this->csrfHeader($jar, '/api/auth/student-access-csrf'));
        self::assertSame(201, $response->getStatusCode());

        return (string) self::decoded($response)['code'];
    }

    /** @return array<string,string> */
    private function studentJar(string $code): array
    {
        $jar = [];
        self::assertSame(200, $this->http($jar, 'POST', '/api/auth/student-access', ['code' => $code])->getStatusCode());

        return $jar;
    }

    /** @param array<string,string> $jar @return array<string,string> */
    private function csrfHeader(array &$jar, string $path): array
    {
        return ['HTTP_X_ACADEMIA_CSRF' => (string) self::decoded($this->http($jar, 'GET', $path))['token']];
    }

    /** Row counts any guardian action would change; proves denials had no side effects. @return array<string,mixed> */
    private function guardianStateSnapshot(): array
    {
        $snapshot = ['family' => (int) $this->db->fetchOne('SELECT count(*) FROM family')];
        foreach (['family_membership', 'student_profile', 'demo_student_registration', 'guardian_invitation',
            'study_course', 'study_subject', 'study_topic', 'study_enrollment', 'study_activity',
            'study_private_note', 'student_access_code', 'tutor_daily_usage', 'study_exercise', 'study_exercise_review',
            'academic_access_log'] as $table) {
            $snapshot[$table] = (int) $this->db->fetchOne(
                "SELECT count(*) FROM $table WHERE family_id IN (?, ?)", [self::F1, self::F2],
            );
        }
        $snapshot['completed'] = (int) $this->db->fetchOne(
            "SELECT count(*) FROM study_activity WHERE family_id IN (?, ?) AND status <> 'pending'", [self::F1, self::F2],
        );
        $snapshot['subjectNames'] = $this->db->fetchFirstColumn(
            'SELECT name || (archived_at IS NULL)::text FROM study_subject WHERE family_id IN (?, ?) ORDER BY id',
            [self::F1, self::F2],
        );

        return $snapshot;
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
            ['app_user', ['id' => self::G1, 'email' => 'spec028-g1@example.invalid', 'password_hash' => $hash]],
            ['app_user', ['id' => self::G2, 'email' => 'spec028-g2@example.invalid', 'password_hash' => $hash]],
            ['family', ['id' => self::F1, 'display_name' => 'SPEC028 A']],
            ['family', ['id' => self::F2, 'display_name' => 'SPEC028 B']],
            ['family_membership', ['family_id' => self::F1, 'user_id' => self::G1, 'role' => 'guardian']],
            ['family_membership', ['family_id' => self::F2, 'user_id' => self::G2, 'role' => 'guardian']],
        ];
        foreach ([[self::S1, self::F1, self::G1, 1], [self::S2, self::F1, self::G1, 2], [self::S3, self::F2, self::G2, 3]]
            as [$student, $family, $guardian, $n]) {
            $rows[] = ['student_profile', ['id' => $student, 'family_id' => $family, 'display_name' => "Demo $n"]];
            $rows[] = ['demo_student_registration', ['student_id' => $student, 'family_id' => $family, 'guardian_id' => $guardian]];
        }
        foreach ([[self::F1, 31], [self::F2, 32]] as [$family, $n]) {
            $course = sprintf('00000000-0000-4000-8028-0000000000%d', $n);
            $subject = sprintf('00000000-0000-4000-8028-0000000000%d', $n + 20);
            $rows[] = ['study_course', ['id' => $course, 'family_id' => $family, 'name' => 'Curso']];
            $rows[] = ['study_subject', ['id' => $subject, 'family_id' => $family, 'course_id' => $course, 'name' => 'Asignatura']];
        }
        $subjectA = '00000000-0000-4000-8028-000000000051';
        $subjectB = '00000000-0000-4000-8028-000000000052';
        foreach ([[self::F1, $subjectA, self::S1], [self::F1, $subjectA, self::S2], [self::F2, $subjectB, self::S3]]
            as [$family, $subject, $student]) {
            $rows[] = ['study_enrollment', ['family_id' => $family, 'subject_id' => $subject, 'student_id' => $student]];
        }
        foreach ([
            [self::OWN, self::F1, $subjectA, self::S1, 'assignment', 'Own homework'],
            [self::SIBLING, self::F1, $subjectA, self::S2, 'assignment', 'Sibling homework'],
            [self::OWN_EXAM, self::F1, $subjectA, self::S1, 'exam', 'Own exam'],
            [self::FOREIGN, self::F2, $subjectB, self::S3, 'assignment', 'Foreign homework'],
        ] as [$id, $family, $subject, $student, $kind, $title]) {
            $rows[] = ['study_activity', [
                'id' => $id, 'family_id' => $family, 'subject_id' => $subject, 'student_id' => $student,
                'kind' => $kind, 'title' => $title, 'due_date' => '2027-03-19',
            ]];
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
