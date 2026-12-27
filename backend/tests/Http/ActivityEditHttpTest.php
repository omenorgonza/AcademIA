<?php

declare(strict_types=1);

namespace AcademIA\Tests\Http;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Security\SymfonyCredentialHasher;
use AcademIA\Kernel;
use AcademIA\Privacy\SodiumAcademicFieldCipher;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** SPEC-027: edit and delete activities and keep an encrypted guardian note, over HTTP on PostgreSQL. */
final class ActivityEditHttpTest extends TestCase
{
    private const PASSWORD = 'Spec027-test-only-password';
    private const KEY_ID = 'spec027_test_only';
    private const NOTE = 'Nota 8,5: repasar ecuaciones';
    private const G1 = '00000000-0000-4000-8027-000000000001';
    private const G2 = '00000000-0000-4000-8027-000000000002';
    private const MEMBER = '00000000-0000-4000-8027-000000000003';
    private const F1 = '00000000-0000-4000-8027-000000000011';
    private const F2 = '00000000-0000-4000-8027-000000000012';
    private const S1 = '00000000-0000-4000-8027-000000000021';
    private const S2 = '00000000-0000-4000-8027-000000000022';
    private const S_MEMBER = '00000000-0000-4000-8027-000000000023';
    private const EXAM = '00000000-0000-4000-8027-000000000061';
    private const HOMEWORK = '00000000-0000-4000-8027-000000000062';
    private const FOREIGN = '00000000-0000-4000-8027-000000000063';
    private const ENV = ['ACADEMIA_ALLOW_SYNTHETIC_STUDENTS', 'ACADEMIA_ACADEMIC_KEYS_JSON', 'ACADEMIA_ACADEMIC_ACTIVE_KEY_ID'];

    private Connection $db;
    private Kernel $kernel;
    /** @var array<string,string|false> */
    private array $previousEnv = [];

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if ($url === false || $url === '' || !in_array(getenv('APP_ENV'), ['dev', 'test'], true)) {
            self::markTestSkipped('PostgreSQL integration database not configured.');
        }
        foreach (self::ENV as $name) {
            $this->previousEnv[$name] = getenv($name);
        }
        putenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes');
        $this->useKey(self::testKey());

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
        foreach ($this->previousEnv as $name => $value) {
            putenv($value === false ? $name : "$name=$value");
        }
    }

    public function testGuardianEditsTitleAndDateThenDeletesActivityAndItsNote(): void
    {
        $jar = $this->guardianJar('spec027-g1@example.invalid');
        $path = $this->activityPath(self::F1, self::EXAM);

        self::assertSame(200, $this->mutate($jar, 'PATCH', $path, ['dueDate' => '2027-04-02'])->getStatusCode());
        self::assertSame(['Examen de mates', '2027-04-02', 'exam', 'pending'], $this->listed($jar)[self::EXAM]);
        self::assertSame(200, $this->mutate($jar, 'PATCH', $path,
            ['title' => ' Examen final ', 'dueDate' => '2027-04-03'])->getStatusCode());
        self::assertSame(['Examen final', '2027-04-03', 'exam', 'pending'], $this->listed($jar)[self::EXAM]);
        // SPEC-019 status contract is unchanged.
        $status = $this->mutate($jar, 'PATCH', $path, ['status' => 'completed']);
        self::assertSame(['id' => self::EXAM, 'status' => 'completed'], self::decoded($status));

        self::assertSame(200, $this->mutate($jar, 'PUT', $path . '/note', ['note' => self::NOTE])->getStatusCode());
        $deleted = $this->mutate($jar, 'DELETE', $path);
        self::assertSame(['id' => self::EXAM], self::decoded($deleted));
        self::assertArrayNotHasKey(self::EXAM, $this->listed($jar));
        self::assertArrayHasKey(self::HOMEWORK, $this->listed($jar));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT count(*) FROM study_private_note WHERE activity_id = ?',
            [self::EXAM]));

        self::assertSame(404, $this->mutate($jar, 'DELETE', $path)->getStatusCode());
        self::assertSame(404, $this->mutate($jar, 'PATCH', $path, ['title' => 'Otra'])->getStatusCode());
        self::assertSame(404, $this->http($jar, 'GET', $path . '/note')->getStatusCode());
    }

    public function testNoteIsStoredOnlyAsCiphertextAndReadableWithEnvironmentKey(): void
    {
        $jar = $this->guardianJar('spec027-g1@example.invalid');
        $note = $this->activityPath(self::F1, self::EXAM) . '/note';
        self::assertSame(404, $this->http($jar, 'GET', $note)->getStatusCode());
        self::assertFalse($this->hasNote($jar, self::EXAM));

        self::assertSame(200, $this->mutate($jar, 'PUT', $note, ['note' => self::NOTE])->getStatusCode());
        $row = (string) $this->db->fetchOne(
            'SELECT row_to_json(n)::text FROM study_private_note n WHERE activity_id = ?', [self::EXAM],
        );
        $ciphertext = (string) $this->db->fetchOne('SELECT ciphertext FROM study_private_note WHERE activity_id = ?',
            [self::EXAM]);
        self::assertStringStartsWith('ac1:' . self::KEY_ID . ':', $ciphertext);
        foreach (['repasar', 'ecuaciones', '8,5'] as $fragment) {
            self::assertStringNotContainsString($fragment, $row);
        }
        self::assertTrue($this->hasNote($jar, self::EXAM));
        self::assertFalse($this->hasNote($jar, self::HOMEWORK));

        // A fresh kernel (as after a reload) decrypts with the environment key.
        $jar = $this->rebootAndLogin();
        $read = $this->http($jar, 'GET', $note);
        self::assertSame(['note' => self::NOTE], self::decoded($read));
        // The session listener adds max-age=0/must-revalidate; what matters is private and no-store.
        self::assertTrue($read->headers->hasCacheControlDirective('no-store'));
        self::assertTrue($read->headers->hasCacheControlDirective('private'));
        self::assertSame(self::NOTE, $this->cipher(self::testKey())->decrypt($ciphertext, self::F1, self::S1, 'private_note'));

        try {
            $this->cipher(base64_encode(str_repeat('w', 32)))->decrypt($ciphertext, self::F1, self::S1, 'private_note');
            self::fail('A different key must not decrypt the note.');
        } catch (RuntimeException) {
        }
        // Another environment key, or the synthetic fallback, fails closed without leaking the note.
        foreach ([base64_encode(str_repeat('w', 32)), null] as $key) {
            $this->useKey($key);
            $jar = $this->rebootAndLogin();
            $denied = $this->http($jar, 'GET', $note);
            self::assertSame(503, $denied->getStatusCode());
            self::assertStringNotContainsString('repasar', (string) $denied->getContent());
        }
    }

    public function testMutationsRequireSingleUseCsrfStrictJsonAndValidFields(): void
    {
        $jar = $this->guardianJar('spec027-g1@example.invalid');
        $path = $this->activityPath(self::F1, self::EXAM);
        $before = $this->activityState();
        $forged = ['HTTP_X_ACADEMIA_CSRF' => str_repeat('e', 64)];

        foreach ([[], $forged] as $header) {
            self::assertSame(403, $this->http($jar, 'PATCH', $path, ['dueDate' => '2027-05-01'], $header)->getStatusCode());
            self::assertSame(403, $this->http($jar, 'DELETE', $path, null, $header)->getStatusCode());
            self::assertSame(403, $this->http($jar, 'PUT', $path . '/note', ['note' => 'Bien'], $header)->getStatusCode());
        }
        foreach ([[], ['kind' => 'assignment'], ['studentId' => self::S2], ['title' => '<b>x</b>'],
            ['dueDate' => '2027-02-30'], ['title' => 'Ok', 'status' => 'completed']] as $body) {
            self::assertSame(400, $this->mutate($jar, 'PATCH', $path, $body)->getStatusCode(), json_encode($body));
        }
        foreach ([['note' => ''], ['note' => '   '], ['note' => str_repeat('a', 501)], ['note' => 5],
            ['note' => "Bien\x07"], ['note' => 'Bien', 'studentId' => self::S1], ['Bien']] as $body) {
            self::assertSame(400, $this->mutate($jar, 'PUT', $path . '/note', $body)->getStatusCode(), json_encode($body));
        }
        foreach (['PATCH' => $path, 'PUT' => $path . '/note'] as $method => $target) {
            $plain = $this->http($jar, $method, $target, null, ['CONTENT_TYPE' => 'text/plain'] + $this->csrfHeader($jar));
            self::assertSame(415, $plain->getStatusCode(), $method);
        }
        self::assertSame($before, $this->activityState());

        $header = $this->csrfHeader($jar);
        self::assertSame(200, $this->http($jar, 'PUT', $path . '/note', ['note' => 'Bien'], $header)->getStatusCode());
        self::assertSame(403, $this->http($jar, 'PUT', $path . '/note', ['note' => 'Otra'], $header)->getStatusCode());
        self::assertSame(403, $this->http($jar, 'DELETE', $path, null, $header)->getStatusCode());
        self::assertSame(1, (int) $this->db->fetchOne('SELECT count(*) FROM study_activity WHERE id = ?', [self::EXAM]));
    }

    public function testForeignGuardianStudentRolesAndCrossFamilyIdsGetNotFound(): void
    {
        $owner = $this->guardianJar('spec027-g1@example.invalid');
        self::assertSame(200, $this->mutate($owner, 'PUT', $this->activityPath(self::F1, self::EXAM) . '/note',
            ['note' => self::NOTE])->getStatusCode());
        $before = $this->activityState();
        $forged = ['HTTP_X_ACADEMIA_CSRF' => str_repeat('c', 64)];
        $other = $this->guardianJar('spec027-g2@example.invalid');
        $member = $this->guardianJar('spec027-member@example.invalid');
        $student = $this->studentJar($owner);

        $path = $this->activityPath(self::F1, self::EXAM);
        foreach (['other guardian' => $other, 'student member' => $member] as $label => $jar) {
            self::assertSame(404, $this->mutate($jar, 'PATCH', $path, ['dueDate' => '2027-05-01'])->getStatusCode(), $label);
            self::assertSame(404, $this->mutate($jar, 'DELETE', $path)->getStatusCode(), $label);
            self::assertSame(404, $this->mutate($jar, 'PUT', $path . '/note', ['note' => 'Robada'])->getStatusCode(), $label);
            self::assertSame(404, $this->http($jar, 'GET', $path . '/note')->getStatusCode(), $label);
        }
        foreach ([['PATCH', $path, ['title' => 'Robada']], ['DELETE', $path, null],
            ['PUT', $path . '/note', ['note' => 'Robada']], ['GET', $path . '/note', null]] as [$method, $target, $body]) {
            self::assertSame(404, $this->http($student, $method, $target, $body, $forged)->getStatusCode(), "student $method");
        }
        // The owner cannot reach another family's activity through either family path.
        foreach ([$this->activityPath(self::F1, self::FOREIGN), $this->activityPath(self::F2, self::FOREIGN)] as $foreign) {
            self::assertSame(404, $this->mutate($owner, 'PATCH', $foreign, ['title' => 'Robada'])->getStatusCode());
            self::assertSame(404, $this->mutate($owner, 'DELETE', $foreign)->getStatusCode());
            self::assertSame(404, $this->mutate($owner, 'PUT', $foreign . '/note', ['note' => 'Robada'])->getStatusCode());
            self::assertSame(404, $this->http($owner, 'GET', $foreign . '/note')->getStatusCode());
        }
        self::assertSame($before, $this->activityState());
    }

    private function activityPath(string $family, string $id): string
    {
        return "/api/families/$family/activities/$id";
    }

    /** @param array<string,string> $jar @return array<string,list<mixed>> */
    private function listed(array &$jar): array
    {
        $response = $this->http($jar, 'GET', '/api/families/' . self::F1 . '/activities');
        self::assertSame(200, $response->getStatusCode());
        $rows = [];
        foreach (self::decoded($response)['activities'] as $row) {
            $rows[$row['id']] = [$row['title'], $row['dueDate'], $row['kind'], $row['status']];
        }

        return $rows;
    }

    /** @param array<string,string> $jar */
    private function hasNote(array &$jar, string $activity): bool
    {
        $rows = self::decoded($this->http($jar, 'GET', '/api/families/' . self::F1 . '/activities'))['activities'];

        return array_column($rows, 'hasNote', 'id')[$activity];
    }

    /** Every activity column and note ciphertext of both families; proves denials changed nothing. */
    private function activityState(): array
    {
        return [
            $this->db->fetchAllAssociative('SELECT * FROM study_activity WHERE family_id IN (?, ?) ORDER BY id',
                [self::F1, self::F2]),
            $this->db->fetchAllAssociative('SELECT * FROM study_private_note WHERE family_id IN (?, ?) ORDER BY activity_id',
                [self::F1, self::F2]),
        ];
    }

    private static function testKey(): string
    {
        return base64_encode(str_repeat('k', 32));
    }

    private function cipher(string $key): SodiumAcademicFieldCipher
    {
        return new SodiumAcademicFieldCipher([self::KEY_ID => $key], self::KEY_ID);
    }

    /** Null clears the keyring so the dev/test synthetic fallback key applies. */
    private function useKey(?string $key): void
    {
        if ($key === null) {
            putenv('ACADEMIA_ACADEMIC_KEYS_JSON');
            putenv('ACADEMIA_ACADEMIC_ACTIVE_KEY_ID');
            return;
        }
        putenv('ACADEMIA_ACADEMIC_KEYS_JSON=' . json_encode([self::KEY_ID => $key], JSON_THROW_ON_ERROR));
        putenv('ACADEMIA_ACADEMIC_ACTIVE_KEY_ID=' . self::KEY_ID);
    }

    /** @return array<string,string> */
    private function rebootAndLogin(): array
    {
        $this->kernel->shutdown();
        $this->kernel = new Kernel('phpunit', false);

        return $this->guardianJar('spec027-g1@example.invalid');
    }

    /** @param array<string,string> $jar */
    private function mutate(array &$jar, string $method, string $path, ?array $body = null): Response
    {
        return $this->http($jar, $method, $path, $body, $this->csrfHeader($jar));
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
        return ['HTTP_X_ACADEMIA_CSRF' => (string) self::decoded($this->http($jar, 'GET', '/api/auth/activity-csrf'))['token']];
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
        foreach ([[self::G1, 'g1'], [self::G2, 'g2'], [self::MEMBER, 'member']] as [$id, $name]) {
            $rows[] = ['app_user', ['id' => $id, 'email' => "spec027-$name@example.invalid", 'password_hash' => $hash]];
        }
        $rows[] = ['family', ['id' => self::F1, 'display_name' => 'SPEC027 A']];
        $rows[] = ['family', ['id' => self::F2, 'display_name' => 'SPEC027 B']];
        $rows[] = ['family_membership', ['family_id' => self::F1, 'user_id' => self::G1, 'role' => 'guardian']];
        $rows[] = ['family_membership', ['family_id' => self::F2, 'user_id' => self::G2, 'role' => 'guardian']];
        // A password account with the student role in F1 (not a guardian).
        $rows[] = ['student_profile', ['id' => self::S_MEMBER, 'family_id' => self::F1, 'user_id' => self::MEMBER,
            'display_name' => 'Demo 3']];
        $rows[] = ['family_membership', ['family_id' => self::F1, 'user_id' => self::MEMBER, 'role' => 'student',
            'student_id' => self::S_MEMBER]];
        foreach ([[self::F1, self::S1, self::G1, 1], [self::F2, self::S2, self::G2, 2]] as [$family, $student, $guardian, $n]) {
            $course = "00000000-0000-4000-8027-00000000003$n";
            $subject = "00000000-0000-4000-8027-00000000004$n";
            $rows[] = ['student_profile', ['id' => $student, 'family_id' => $family, 'display_name' => "Demo $n"]];
            $rows[] = ['demo_student_registration', ['student_id' => $student, 'family_id' => $family, 'guardian_id' => $guardian]];
            $rows[] = ['study_course', ['id' => $course, 'family_id' => $family, 'name' => 'Curso']];
            $rows[] = ['study_subject', ['id' => $subject, 'family_id' => $family, 'course_id' => $course, 'name' => 'Mates']];
            $rows[] = ['study_enrollment', ['family_id' => $family, 'subject_id' => $subject, 'student_id' => $student]];
        }
        foreach ([
            [self::EXAM, self::F1, 1, self::S1, 'exam', 'Examen de mates'],
            [self::HOMEWORK, self::F1, 1, self::S1, 'assignment', 'Deberes de mates'],
            [self::FOREIGN, self::F2, 2, self::S2, 'exam', 'Examen ajeno'],
        ] as [$id, $family, $n, $student, $kind, $title]) {
            $rows[] = ['study_activity', ['id' => $id, 'family_id' => $family,
                'subject_id' => "00000000-0000-4000-8027-00000000004$n", 'student_id' => $student,
                'kind' => $kind, 'title' => $title, 'due_date' => '2027-03-18']];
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
        foreach ([...$users, self::G1, self::G2, self::MEMBER] as $user) {
            $this->db->delete('app_user', ['id' => $user]);
        }
    }
}
