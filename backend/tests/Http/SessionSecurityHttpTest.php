<?php

declare(strict_types=1);

namespace AcademIA\Tests\Http;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Security\SessionLifetimePolicy;
use AcademIA\Infrastructure\Security\SymfonyCredentialHasher;
use AcademIA\Kernel;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** SPEC-040: code throttling (A-06), logout CSRF (A-07) and absolute session expiry (A-08) over HTTP. */
final class SessionSecurityHttpTest extends TestCase
{
    private const PASSWORD = 'Spec040-test-only-password';
    private const EMAIL = 'spec040-g1@example.invalid';
    private const GUARDIAN = '00000000-0000-4000-8040-000000000001';
    private const FAMILY = '00000000-0000-4000-8040-000000000011';
    private const STUDENT = '00000000-0000-4000-8040-000000000021';
    private const WRONG_CODE = 'ABCD-EFGH-JKMN-PQ23';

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
        $hash = (new SymfonyCredentialHasher())->hash(self::PASSWORD);
        $this->db->insert('app_user', ['id' => self::GUARDIAN, 'email' => self::EMAIL, 'password_hash' => $hash]);
        $this->db->insert('family', ['id' => self::FAMILY, 'display_name' => 'SPEC040']);
        $this->db->insert('family_membership', ['family_id' => self::FAMILY, 'user_id' => self::GUARDIAN, 'role' => 'guardian']);
        $this->db->insert('student_profile', ['id' => self::STUDENT, 'family_id' => self::FAMILY, 'display_name' => 'Demo 40']);
        $this->db->insert('demo_student_registration',
            ['student_id' => self::STUDENT, 'family_id' => self::FAMILY, 'guardian_id' => self::GUARDIAN]);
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

    public function testCodeGuessesAreLimitedPerClientIp(): void
    {
        $guardian = $this->guardianJar();
        $code = $this->issueCode($guardian);
        // Random benchmarking addresses (198.18.0.0/15): reruns never share the limiter key.
        $attacker = ['REMOTE_ADDR' => '198.18.' . random_int(0, 255) . '.' . random_int(1, 254)];
        $other = ['REMOTE_ADDR' => '198.19.' . random_int(0, 255) . '.' . random_int(1, 254)];

        $jar = [];
        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $response = $this->http($jar, 'POST', '/api/auth/student-access', ['code' => self::WRONG_CODE], $attacker);
            self::assertSame(401, $response->getStatusCode(), "attempt $attempt");
        }
        // Attempt N+1 is refused even with the valid code, which stays unused.
        $blocked = $this->http($jar, 'POST', '/api/auth/student-access', ['code' => $code], $attacker);
        self::assertSame(429, $blocked->getStatusCode());
        self::assertGreaterThanOrEqual(1, (int) $blocked->headers->get('Retry-After'));
        self::assertSame(401, $this->http($jar, 'GET', '/api/auth/me', null, $attacker)->getStatusCode());

        $student = [];
        self::assertSame(200, $this->http($student, 'POST', '/api/auth/student-access', ['code' => $code], $other)
            ->getStatusCode());
    }

    public function testLogoutRequiresTheSessionCsrfTokenForEachRole(): void
    {
        $anonymous = [];
        self::assertSame(403, $this->http($anonymous, 'POST', '/api/auth/logout')->getStatusCode());

        $guardian = $this->guardianJar();
        $student = $this->studentJar($this->issueCode($guardian));
        foreach (['guardian' => $guardian, 'student' => $student] as $role => $jar) {
            self::assertSame(403, $this->http($jar, 'POST', '/api/auth/logout')->getStatusCode(), $role);
            self::assertSame(403, $this->http($jar, 'POST', '/api/auth/logout', null,
                ['HTTP_X_ACADEMIA_CSRF' => str_repeat('a', 64)])->getStatusCode(), $role);
            // The router refuses GET (POST-only route) before the firewall's logout listener runs.
            self::assertSame(405, $this->http($jar, 'GET', '/api/auth/logout')->getStatusCode(), $role);

            $me = $this->http($jar, 'GET', '/api/auth/me');
            self::assertSame(200, $me->getStatusCode(), "$role keeps the session after refused logouts");
            $token = (string) self::decoded($me)['logoutToken'];
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);

            $logout = $this->http($jar, 'POST', '/api/auth/logout', null, ['HTTP_X_ACADEMIA_CSRF' => $token]);
            self::assertLessThan(400, $logout->getStatusCode(), $role);
            self::assertSame(401, $this->http($jar, 'GET', '/api/auth/me')->getStatusCode(), $role);
        }
    }

    public function testExpiredSessionGets401OnTheNextRequestForEachRole(): void
    {
        $guardian = $this->guardianJar();
        $student = $this->studentJar($this->issueCode($guardian));

        // Past the student limit, which is shorter: only the student session ends.
        $this->ageSession($guardian, SessionLifetimePolicy::STUDENT_MAX);
        $this->ageSession($student, SessionLifetimePolicy::STUDENT_MAX);
        self::assertSame(401, $this->http($student, 'GET', '/api/student/overview')->getStatusCode());
        self::assertSame(401, $this->http($student, 'GET', '/api/auth/me')->getStatusCode());
        self::assertSame(200, $this->http($guardian, 'GET', '/api/auth/families')->getStatusCode());

        $this->ageSession($guardian, SessionLifetimePolicy::GUARDIAN_MAX);
        self::assertSame(401, $this->http($guardian, 'GET', '/api/auth/families')->getStatusCode());
        self::assertSame(401, $this->http($guardian, 'GET', '/api/auth/me')->getStatusCode());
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

    /** Moves the login stamp back in the 'phpunit' kernel's mock_file session storage. @param array<string,string> $jar */
    private function ageSession(array $jar, int $seconds): void
    {
        $files = array_values(array_filter(array_map(
            fn (string $id): string => $this->kernel->getCacheDir() . '/sessions/' . $id . '.mocksess', $jar,
        ), 'is_file'));
        self::assertCount(1, $files, 'one stored session per jar');
        $data = unserialize((string) file_get_contents($files[0]), ['allowed_classes' => false]);
        self::assertIsInt($data['_sf2_attributes'][SessionLifetimePolicy::STARTED_AT] ?? null, 'login stamps the session');
        $data['_sf2_attributes'][SessionLifetimePolicy::STARTED_AT] = time() - $seconds;
        file_put_contents($files[0], serialize($data));
    }

    /** @return array<string,string> */
    private function guardianJar(): array
    {
        $jar = [];
        $login = $this->http($jar, 'POST', '/api/auth/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);
        self::assertSame(200, $login->getStatusCode());

        return $jar;
    }

    /** @param array<string,string> $jar */
    private function issueCode(array &$jar): string
    {
        $csrf = self::decoded($this->http($jar, 'GET', '/api/auth/student-access-csrf'))['token'];
        $response = $this->http($jar, 'POST', '/api/families/' . self::FAMILY . '/demo-students/' . self::STUDENT . '/access',
            null, ['HTTP_X_ACADEMIA_CSRF' => (string) $csrf]);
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

    /** @return array<string,mixed> */
    private static function decoded(Response $response): array
    {
        return json_decode((string) $response->getContent(), true, 16, JSON_THROW_ON_ERROR);
    }

    private function removeFixtures(): void
    {
        $users = $this->db->fetchFirstColumn('SELECT user_id FROM student_access_account WHERE family_id = ?', [self::FAMILY]);
        $this->db->executeStatement('DELETE FROM family WHERE id = ?', [self::FAMILY]);
        foreach ([...$users, self::GUARDIAN] as $user) {
            $this->db->delete('app_user', ['id' => $user]);
        }
    }
}
