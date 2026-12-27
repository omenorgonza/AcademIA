<?php

declare(strict_types=1);

namespace AcademIA\Tests\Http;

use AcademIA\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class HealthEndpointTest extends TestCase
{
    public function testHealthEndpointRespondsWithSafePayload(): void
    {
        $kernel = new Kernel('test', true);
        $request = Request::create('/api/health', 'GET', ['email' => 'alumno@example.invalid']);

        try {
            $response = $kernel->handle($request);

            self::assertSame(200, $response->getStatusCode());
            self::assertSame(
                ['status' => 'ok', 'service' => 'academia-api'],
                json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR),
            );
            self::assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
        } finally {
            $kernel->shutdown();
        }
    }

    public function testHealthEndpointDoesNotAcceptPostRequests(): void
    {
        $kernel = new Kernel('test', true);
        try {
            $response = $kernel->handle(Request::create('/api/health', 'POST'));
            self::assertSame(405, $response->getStatusCode());
        } finally {
            $kernel->shutdown();
        }
    }
}
