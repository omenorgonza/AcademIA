<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Security;

use AcademIA\Infrastructure\Security\DatabaseUser;
use AcademIA\Infrastructure\Security\SessionLifetimePolicy as Policy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** SPEC-040 (A-08): absolute limit per role, idle limit, and fail-closed for unstamped sessions. */
final class SessionLifetimePolicyTest extends TestCase
{
    /** @return iterable<string,array{bool,?int,int,bool}> student, login age (null = no stamp), idle, expired */
    public static function sessions(): iterable
    {
        yield 'fresh guardian' => [false, 60, 60, false];
        yield 'fresh student' => [true, 60, 60, false];
        yield 'guardian under its limit' => [false, Policy::GUARDIAN_MAX - 60, 60, false];
        yield 'guardian at its limit' => [false, Policy::GUARDIAN_MAX, 60, true];
        yield 'student past its shorter limit' => [true, Policy::STUDENT_MAX, 60, true];
        yield 'guardian with the student age' => [false, Policy::STUDENT_MAX, 60, false];
        yield 'guardian idle too long' => [false, Policy::IDLE_MAX + 60, Policy::IDLE_MAX, true];
        yield 'student idle too long' => [true, Policy::IDLE_MAX + 60, Policy::IDLE_MAX, true];
        yield 'session opened before SPEC-040' => [false, null, 60, true];
    }

    #[DataProvider('sessions')]
    public function testSessionExpiresByRoleAgeAndIdleTime(bool $student, ?int $age, int $idle, bool $expired): void
    {
        [$response, $session, $tokens] = self::dispatchAged($student, $age, $idle, true);

        if (!$expired) {
            self::assertNull($response);
            self::assertNotNull($tokens->getToken());

            return;
        }
        self::assertNotNull($response);
        self::assertSame(401, $response->getStatusCode());
        self::assertNull($tokens->getToken());
        self::assertNull($session->get(Policy::STARTED_AT), 'the expired session is wiped');
    }

    public function testRequestsWithoutPreviousSessionOrUserAreIgnored(): void
    {
        self::assertNull(self::dispatchAged(false, Policy::GUARDIAN_MAX * 2, 60, false)[0]);

        $session = new Session(new MockArraySessionStorage());
        $request = Request::create('/api/health', 'GET', [], [$session->getName() => 'session-id']);
        $request->setSession($session);
        $event = new RequestEvent(self::kernel(), $request, HttpKernelInterface::MAIN_REQUEST);
        (new Policy(new TokenStorage()))->onRequest($event);
        self::assertNull($event->getResponse());
    }

    public function testStampRecordsTheLoginTime(): void
    {
        $session = new Session(new MockArraySessionStorage());
        Policy::stamp($session);

        self::assertEqualsWithDelta(time(), $session->get(Policy::STARTED_AT), 2);
        self::assertFalse(Policy::expired($session, true, time()));
    }

    /** @return array{?Response,Session,TokenStorage} */
    private static function dispatchAged(bool $student, ?int $age, int $idle, bool $withCookie): array
    {
        $now = time();
        $storage = new MockArraySessionStorage();
        $storage->setSessionData([
            '_sf2_attributes' => $age === null ? [] : [Policy::STARTED_AT => $now - $age],
            '_sf2_meta' => ['c' => $now - ($age ?? 60), 'u' => $now - $idle, 'l' => 0],
        ]);
        $session = new Session($storage);
        $tokens = new TokenStorage();
        $user = new DatabaseUser('00000000-0000-4000-8040-000000000002', 'x@example.invalid', 'hash', $student);
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $request = Request::create('/api/auth/me', 'GET', [], $withCookie ? [$session->getName() => 'session-id'] : []);
        $request->setSession($session);
        $event = new RequestEvent(self::kernel(), $request, HttpKernelInterface::MAIN_REQUEST);
        (new Policy($tokens))->onRequest($event);

        return [$event->getResponse(), $session, $tokens];
    }

    private static function kernel(): HttpKernelInterface
    {
        return new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        };
    }
}
