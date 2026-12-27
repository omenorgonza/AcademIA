<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Security;

use AcademIA\Infrastructure\Security\DatabaseUser;
use AcademIA\Infrastructure\Security\StudentSessionBoundary;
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

final class StudentSessionBoundaryTest extends TestCase
{
    /** @return iterable<string,array{string,string}> */
    public static function guardianRoutes(): iterable
    {
        $family = '00000000-0000-4000-8000-000000000001';
        yield 'families' => ['GET', '/api/auth/families'];
        yield 'create family' => ['POST', '/api/families'];
        yield 'activities' => ['GET', "/api/families/$family/activities"];
        yield 'activity csrf' => ['GET', '/api/auth/activity-csrf'];
        yield 'demo students' => ['POST', "/api/families/$family/demo-students"];
        yield 'self activation' => ['POST', "/api/families/$family/demo-students/$family/access"];
        yield 'guardian access csrf' => ['GET', '/api/auth/student-access-csrf'];
        yield 'redeem again' => ['POST', '/api/auth/student-access'];
        yield 'curriculum' => ['GET', "/api/families/$family/curriculum"];
        yield 'weekly plan' => ['GET', "/api/families/$family/weekly-plan"];
        yield 'tutor' => ['POST', "/api/families/$family/tutor/explain"];
        yield 'invitation accept' => ['POST', '/api/guardian-invitations/accept'];
        yield 'unknown future route' => ['GET', '/api/anything-new'];
    }

    #[DataProvider('guardianRoutes')]
    public function testStudentSessionIsDeniedEverythingOutsideItsApi(string $method, string $path): void
    {
        $response = self::dispatch(true, $method, $path);

        self::assertNotNull($response);
        self::assertSame(404, $response->getStatusCode());
    }

    public function testStudentSessionReachesOnlyItsAllowList(): void
    {
        foreach (['/api/auth/me', '/api/auth/logout', '/api/auth/student-csrf', '/api/student/overview',
            '/api/student/activities/00000000-0000-4000-8000-000000000001'] as $path) {
            self::assertNull(self::dispatch(true, 'GET', $path), $path);
        }
    }

    public function testGuardianSessionsAreUntouched(): void
    {
        self::assertNull(self::dispatch(false, 'GET', '/api/auth/families'));
    }

    private static function dispatch(bool $student, string $method, string $path): ?Response
    {
        $tokens = new TokenStorage();
        $user = new DatabaseUser('00000000-0000-4000-8000-000000000002', 'x@example.invalid', 'hash', $student);
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $session = new Session(new MockArraySessionStorage());
        $request = Request::create($path, $method, [], [$session->getName() => 'session-id']);
        $request->setSession($session);
        $kernel = new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        };
        $event = new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST);
        (new StudentSessionBoundary($tokens))->onRequest($event);

        return $event->getResponse();
    }
}
