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

/** SPEC-026: edit, archive and delete catalog entries through the full HTTP stack on PostgreSQL. */
final class CurriculumEditHttpTest extends TestCase
{
    private const PASSWORD = 'Spec026-test-only-password';
    private const G1 = '00000000-0000-4000-8026-000000000001';
    private const G2 = '00000000-0000-4000-8026-000000000002';
    private const F1 = '00000000-0000-4000-8026-000000000011';
    private const F2 = '00000000-0000-4000-8026-000000000012';
    private const S1 = '00000000-0000-4000-8026-000000000021';
    private const COURSE = '00000000-0000-4000-8026-000000000031';
    private const FOREIGN_COURSE = '00000000-0000-4000-8026-000000000032';
    private const SUBJECT = '00000000-0000-4000-8026-000000000041';
    private const USED_TOPIC = '00000000-0000-4000-8026-000000000051';
    private const FREE_TOPIC = '00000000-0000-4000-8026-000000000052';
    private const ACTIVITY = '00000000-0000-4000-8026-000000000061';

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

    public function testRenameAndArchiveTopicKeepsOldActivityButBlocksNewOnes(): void
    {
        $jar = $this->guardianJar('spec026-g1@example.invalid');
        $topic = $this->entry(self::F1, 'topic', self::USED_TOPIC);

        self::assertSame(200, $this->mutate($jar, 'PATCH', $topic, ['name' => ' Fracciones II '])->getStatusCode());
        self::assertSame(200, $this->mutate($jar, 'PATCH', $topic, ['archived' => true])->getStatusCode());
        $topics = array_column($this->catalog($jar)['topics'], null, 'id');
        self::assertSame('Fracciones II', $topics[self::USED_TOPIC]['name']);
        self::assertTrue($topics[self::USED_TOPIC]['archived']);
        self::assertFalse($topics[self::FREE_TOPIC]['archived']);

        // The existing activity is still listed with its (now archived) topic.
        $listed = self::decoded($this->http($jar, 'GET', '/api/families/' . self::F1 . '/activities'));
        self::assertSame(self::USED_TOPIC, array_column($listed['activities'], 'topicId', 'id')[self::ACTIVITY]);

        self::assertSame(404, $this->addActivity($jar, self::USED_TOPIC)->getStatusCode());
        self::assertSame(201, $this->addActivity($jar, self::FREE_TOPIC)->getStatusCode());
        self::assertSame(201, $this->addActivity($jar, null)->getStatusCode());

        self::assertSame(200, $this->mutate($jar, 'PATCH', $topic, ['archived' => false])->getStatusCode());
        self::assertSame(201, $this->addActivity($jar, self::USED_TOPIC)->getStatusCode());
    }

    public function testArchivedParentsRejectNewChildrenAndActivities(): void
    {
        $jar = $this->guardianJar('spec026-g1@example.invalid');
        $base = '/api/families/' . self::F1 . '/curriculum/';

        self::assertSame(200, $this->mutate($jar, 'PATCH', $base . 'subject/' . self::SUBJECT, ['archived' => true])
            ->getStatusCode());
        self::assertSame(404, $this->mutate($jar, 'POST', $base . 'topic',
            ['subjectId' => self::SUBJECT, 'name' => 'Nuevo'])->getStatusCode());
        self::assertSame(404, $this->addActivity($jar, null)->getStatusCode());

        self::assertSame(200, $this->mutate($jar, 'PATCH', $base . 'subject/' . self::SUBJECT, ['archived' => false])
            ->getStatusCode());
        self::assertSame(200, $this->mutate($jar, 'PATCH', $base . 'course/' . self::COURSE, ['archived' => true])
            ->getStatusCode());
        self::assertSame(404, $this->mutate($jar, 'POST', $base . 'subject',
            ['courseId' => self::COURSE, 'name' => 'Nueva'])->getStatusCode());
        self::assertSame(404, $this->addActivity($jar, null)->getStatusCode());
    }

    public function testDeleteSucceedsOnlyWithoutDependencies(): void
    {
        $jar = $this->guardianJar('spec026-g1@example.invalid');
        foreach ([['topic', self::USED_TOPIC], ['subject', self::SUBJECT], ['course', self::COURSE]] as [$kind, $id]) {
            $response = $this->mutate($jar, 'DELETE', $this->entry(self::F1, $kind, $id));
            self::assertSame(409, $response->getStatusCode(), $kind);
            self::assertSame('has_dependencies', self::decoded($response)['error']);
        }
        self::assertSame(1, (int) $this->db->fetchOne('SELECT count(*) FROM study_activity WHERE id = ?', [self::ACTIVITY]));

        self::assertSame(200, $this->mutate($jar, 'DELETE', $this->entry(self::F1, 'topic', self::FREE_TOPIC))
            ->getStatusCode());
        self::assertNotContains(self::FREE_TOPIC, array_column($this->catalog($jar)['topics'], 'id'));

        $course = self::decoded($this->mutate($jar, 'POST', '/api/families/' . self::F1 . '/curriculum/course',
            ['name' => 'Curso vacío']))['id'];
        self::assertSame(200, $this->mutate($jar, 'DELETE', $this->entry(self::F1, 'course', $course))->getStatusCode());
        self::assertSame(404, $this->mutate($jar, 'DELETE', $this->entry(self::F1, 'course', $course))->getStatusCode());
    }

    public function testMutationsRequireSingleUseCsrfAndStrictJson(): void
    {
        $jar = $this->guardianJar('spec026-g1@example.invalid');
        $topic = $this->entry(self::F1, 'topic', self::FREE_TOPIC);
        $before = $this->catalogState();

        self::assertSame(403, $this->http($jar, 'PATCH', $topic, ['archived' => true])->getStatusCode());
        self::assertSame(403, $this->http($jar, 'DELETE', $topic)->getStatusCode());
        $forged = ['HTTP_X_ACADEMIA_CSRF' => str_repeat('e', 64)];
        self::assertSame(403, $this->http($jar, 'PATCH', $topic, ['archived' => true], $forged)->getStatusCode());
        self::assertSame(403, $this->http($jar, 'DELETE', $topic, null, $forged)->getStatusCode());

        foreach ([['archived' => 'yes'], ['name' => '<i>x</i>'], ['name' => 'Ok', 'archived' => true],
            ['subjectId' => self::SUBJECT]] as $body) {
            self::assertSame(400, $this->mutate($jar, 'PATCH', $topic, $body)->getStatusCode(), json_encode($body));
        }
        $plain = $this->http($jar, 'PATCH', $topic, null, ['CONTENT_TYPE' => 'text/plain']
            + $this->csrfHeader($jar));
        self::assertSame(415, $plain->getStatusCode());
        self::assertSame($before, $this->catalogState());

        $header = $this->csrfHeader($jar);
        self::assertSame(200, $this->http($jar, 'PATCH', $topic, ['archived' => true], $header)->getStatusCode());
        self::assertSame(403, $this->http($jar, 'PATCH', $topic, ['archived' => false], $header)->getStatusCode());
    }

    public function testForeignGuardianStudentAndCrossFamilyIdsGetNotFound(): void
    {
        $owner = $this->guardianJar('spec026-g1@example.invalid');
        $other = $this->guardianJar('spec026-g2@example.invalid');
        $student = $this->studentJar($owner);
        $before = $this->catalogState();
        $forged = ['HTTP_X_ACADEMIA_CSRF' => str_repeat('c', 64)];

        foreach ([['topic', self::FREE_TOPIC], ['subject', self::SUBJECT], ['course', self::COURSE]] as [$kind, $id]) {
            $path = $this->entry(self::F1, $kind, $id);
            self::assertSame(404, $this->mutate($other, 'PATCH', $path, ['archived' => true])->getStatusCode());
            self::assertSame(404, $this->mutate($other, 'DELETE', $path)->getStatusCode());
            self::assertSame(404, $this->http($student, 'PATCH', $path, ['archived' => true], $forged)->getStatusCode());
            self::assertSame(404, $this->http($student, 'DELETE', $path, null, $forged)->getStatusCode());
        }
        // A family the actor guards cannot reach another family's row, and vice versa.
        self::assertSame(404, $this->mutate($owner, 'PATCH', $this->entry(self::F1, 'course', self::FOREIGN_COURSE),
            ['name' => 'Robado'])->getStatusCode());
        self::assertSame(404, $this->mutate($owner, 'DELETE', $this->entry(self::F2, 'course', self::FOREIGN_COURSE))
            ->getStatusCode());
        self::assertSame($before, $this->catalogState());
    }

    private function entry(string $family, string $kind, string $id): string
    {
        return "/api/families/$family/curriculum/$kind/$id";
    }

    /** @param array<string,string> $jar */
    private function mutate(array &$jar, string $method, string $path, ?array $body = null): Response
    {
        return $this->http($jar, $method, $path, $body, $this->csrfHeader($jar));
    }

    /** @param array<string,string> $jar */
    private function addActivity(array &$jar, ?string $topic): Response
    {
        $header = ['HTTP_X_ACADEMIA_CSRF' => (string) self::decoded(
            $this->http($jar, 'GET', '/api/auth/activity-csrf'))['token']];
        $body = ['subjectId' => self::SUBJECT, 'studentId' => self::S1, 'kind' => 'assignment',
            'title' => 'Ejercicios', 'dueDate' => '2027-03-19', 'topicId' => $topic];

        return $this->http($jar, 'POST', '/api/families/' . self::F1 . '/activities', $body, $header);
    }

    /** @param array<string,string> $jar @return array<string,mixed> */
    private function catalog(array &$jar): array
    {
        $response = $this->http($jar, 'GET', '/api/families/' . self::F1 . '/curriculum');
        self::assertSame(200, $response->getStatusCode());

        return self::decoded($response);
    }

    /** Names and archive state of every seeded catalog row; proves denials changed nothing. */
    private function catalogState(): array
    {
        $state = [];
        foreach (['study_course', 'study_subject', 'study_topic'] as $table) {
            $state[$table] = $this->db->fetchAllAssociative(
                "SELECT id, name, archived_at FROM $table WHERE family_id IN (?, ?) ORDER BY id", [self::F1, self::F2],
            );
        }

        return $state;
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

    /** Code-only session for Demo 1 (SPEC-028). @param array<string,string> $guardian @return array<string,string> */
    private function studentJar(array &$guardian): array
    {
        $header = ['HTTP_X_ACADEMIA_CSRF' => (string) self::decoded(
            $this->http($guardian, 'GET', '/api/auth/student-access-csrf'))['token']];
        $issued = $this->http($guardian, 'POST', '/api/families/' . self::F1 . '/demo-students/' . self::S1 . '/access',
            null, $header);
        self::assertSame(201, $issued->getStatusCode());
        $jar = [];
        self::assertSame(200, $this->http($jar, 'POST', '/api/auth/student-access',
            ['code' => (string) self::decoded($issued)['code']])->getStatusCode());

        return $jar;
    }

    /** @param array<string,string> $jar @return array<string,string> */
    private function csrfHeader(array &$jar): array
    {
        return ['HTTP_X_ACADEMIA_CSRF' => (string) self::decoded($this->http($jar, 'GET', '/api/auth/curriculum-csrf'))['token']];
    }

    /** @return array<string,mixed> */
    private static function decoded(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, 16, JSON_THROW_ON_ERROR);
    }

    private function seedFixtures(): void
    {
        $hash = (new SymfonyCredentialHasher())->hash(self::PASSWORD);
        foreach ([
            ['app_user', ['id' => self::G1, 'email' => 'spec026-g1@example.invalid', 'password_hash' => $hash]],
            ['app_user', ['id' => self::G2, 'email' => 'spec026-g2@example.invalid', 'password_hash' => $hash]],
            ['family', ['id' => self::F1, 'display_name' => 'SPEC026 A']],
            ['family', ['id' => self::F2, 'display_name' => 'SPEC026 B']],
            ['family_membership', ['family_id' => self::F1, 'user_id' => self::G1, 'role' => 'guardian']],
            ['family_membership', ['family_id' => self::F2, 'user_id' => self::G2, 'role' => 'guardian']],
            ['student_profile', ['id' => self::S1, 'family_id' => self::F1, 'display_name' => 'Demo 1']],
            ['demo_student_registration', ['student_id' => self::S1, 'family_id' => self::F1, 'guardian_id' => self::G1]],
            ['study_course', ['id' => self::COURSE, 'family_id' => self::F1, 'name' => 'Curso']],
            ['study_course', ['id' => self::FOREIGN_COURSE, 'family_id' => self::F2, 'name' => 'Curso ajeno']],
            ['study_subject', ['id' => self::SUBJECT, 'family_id' => self::F1, 'course_id' => self::COURSE,
                'name' => 'Asignatura']],
            ['study_topic', ['id' => self::USED_TOPIC, 'family_id' => self::F1, 'subject_id' => self::SUBJECT,
                'name' => 'Fracciones']],
            ['study_topic', ['id' => self::FREE_TOPIC, 'family_id' => self::F1, 'subject_id' => self::SUBJECT,
                'name' => 'Decimales']],
            ['study_enrollment', ['family_id' => self::F1, 'subject_id' => self::SUBJECT, 'student_id' => self::S1]],
            ['study_activity', ['id' => self::ACTIVITY, 'family_id' => self::F1, 'subject_id' => self::SUBJECT,
                'student_id' => self::S1, 'topic_id' => self::USED_TOPIC, 'kind' => 'assignment',
                'title' => 'Deberes antiguos', 'due_date' => '2027-03-18']],
        ] as [$table, $row]) {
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
