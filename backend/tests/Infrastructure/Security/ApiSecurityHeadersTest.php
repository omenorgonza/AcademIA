<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Security;

use AcademIA\Infrastructure\Security\ApiSecurityHeaders;
use AcademIA\Kernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/** SPEC-036: defensive headers on every API response, including denials from the firewall. */
final class ApiSecurityHeadersTest extends TestCase
{
    public function testPublicAndDeniedApiResponsesCarryTheHeaders(): void
    {
        $kernel = new Kernel('test', false);
        try {
            foreach ([['/api/health', 200], ['/api/auth/me', 401], ['/api/health', 405, 'POST']] as $case) {
                $response = $kernel->handle(Request::create($case[0], $case[2] ?? 'GET'));
                self::assertSame($case[1], $response->getStatusCode(), $case[0]);
                self::assertApiHeaders($response);
            }
        } finally {
            $kernel->shutdown();
        }
    }

    public function testOnlyMainApiResponsesAreChanged(): void
    {
        $apiSub = $this->filteredResponse('/api/health', HttpKernelInterface::SUB_REQUEST);
        $frontend = $this->filteredResponse('/index.html', HttpKernelInterface::MAIN_REQUEST);
        $lookalike = $this->filteredResponse('/apiary', HttpKernelInterface::MAIN_REQUEST);

        foreach ([$apiSub, $frontend, $lookalike] as $response) {
            self::assertFalse($response->headers->has('Content-Security-Policy'));
        }
        self::assertApiHeaders($this->filteredResponse('/api', HttpKernelInterface::MAIN_REQUEST));
    }

    private function filteredResponse(string $path, int $type): Response
    {
        $response = new Response();
        $event = new ResponseEvent(
            $this->createStub(HttpKernelInterface::class), Request::create($path), $type, $response,
        );
        (new ApiSecurityHeaders())->onResponse($event);

        return $response;
    }

    private static function assertApiHeaders(Response $response): void
    {
        foreach (ApiSecurityHeaders::HEADERS as $name => $value) {
            self::assertSame($value, $response->headers->get($name), $name);
        }
    }
}
