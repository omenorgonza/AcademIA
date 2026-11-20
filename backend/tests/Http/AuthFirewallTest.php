<?php

declare(strict_types=1);

namespace AcademIA\Tests\Http;

use AcademIA\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class AuthFirewallTest extends TestCase
{
    public function testAnonymousIdentityRouteIsProtected(): void
    {
        $kernel = new Kernel('test', false);
        try {
            $response = $kernel->handle(Request::create('/api/auth/me', 'GET'));
            self::assertSame(401, $response->getStatusCode());
            self::assertStringNotContainsString('password', (string) $response->getContent());
        } finally {
            $kernel->shutdown();
        }
    }

    public function testHealthRemainsPublicAfterSecurityBundle(): void
    {
        $kernel = new Kernel('test', false);
        try {
            $response = $kernel->handle(Request::create('/api/health', 'GET'));
            self::assertSame(200, $response->getStatusCode());
        } finally {
            $kernel->shutdown();
        }
    }
}
