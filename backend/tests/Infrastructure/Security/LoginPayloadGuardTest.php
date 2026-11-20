<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Security;

use AcademIA\Infrastructure\Security\LoginPayloadGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class LoginPayloadGuardTest extends TestCase
{
    private function inspect(string $body, string $contentType = 'application/json'): ?int
    {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $request = Request::create('/api/auth/login', 'POST', [], [], [], [
            'CONTENT_TYPE' => $contentType,
        ], $body);
        $event = new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST);
        (new LoginPayloadGuard())->onRequest($event);

        return $event->hasResponse() ? $event->getResponse()->getStatusCode() : null;
    }

    public function testAcceptsWellFormedCredentials(): void
    {
        self::assertNull($this->inspect(
            '{"email":"guardian@example.invalid","password":"Long-example-passphrase-123"}',
        ));
    }

    public function testRejectsBcryptTruncationAndExcessiveBody(): void
    {
        self::assertSame(400, $this->inspect(
            json_encode(['email' => 'guardian@example.invalid', 'password' => str_repeat('x', 73)], JSON_THROW_ON_ERROR),
        ));
        self::assertSame(400, $this->inspect(str_repeat('x', 5000)));
    }

    public function testRejectsWrongContentTypeAndInvalidEmail(): void
    {
        self::assertSame(415, $this->inspect('{}', 'text/plain'));
        self::assertSame(400, $this->inspect('{"email":"missing","password":"valid-long-secret-123"}'));
    }
}
