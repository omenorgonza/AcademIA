<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Observability;

use AcademIA\Infrastructure\Observability\SafeLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class SafeLoggerTest extends TestCase
{
    public function testExceptionAndNestedPersonalDataNeverReachSink(): void
    {
        $email = 'alumno@example.invalid';
        $sink = $this->createMock(LoggerInterface::class);
        $sink->expects(self::once())->method('log')->with('error', 'academia.exception', []);

        (new SafeLogger($sink))->error("Fallo de acceso de $email", [
            'exception' => new RuntimeException($email),
            'student' => ['email' => $email, 'note' => 'nota sintética'],
            'Authorization' => 'Bearer test-only',
        ]);
    }

    public function testHttpFailureRetainsOnlyStatus(): void
    {
        $sink = $this->createMock(LoggerInterface::class);
        $sink->expects(self::once())->method('log')->with('error', 'academia.http.404', []);
        $exception = new NotFoundHttpException('/alumnos/alumno@example.invalid');

        (new SafeLogger($sink))->error($exception->getMessage(), ['exception' => $exception]);
    }

    public function testUntrustedLevelAndLazyMessageCannotInjectLogContent(): void
    {
        $sink = $this->createMock(LoggerInterface::class);
        $sink->expects(self::once())->method('log')->with('warning', 'academia.log', []);
        $message = $this->createMock(Stringable::class);
        $message->expects(self::never())->method('__toString');

        (new SafeLogger($sink))->log("info\nalumno@example.invalid", $message);
    }
}
