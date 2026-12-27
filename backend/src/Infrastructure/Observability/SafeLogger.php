<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Observability;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Stringable;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class SafeLogger extends AbstractLogger
{
    private const LEVELS = [
        LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL, LogLevel::ERROR,
        LogLevel::WARNING, LogLevel::NOTICE, LogLevel::INFO, LogLevel::DEBUG,
    ];

    public function __construct(private readonly LoggerInterface $sink)
    {
    }

    public function log($level, string|Stringable $message, array $context = []): void
    {
        if (!in_array($level, self::LEVELS, true)) {
            $level = LogLevel::WARNING;
        }

        // Never stringify input or forward exception objects to the formatter.
        $exception = $context['exception'] ?? null;
        $event = $exception instanceof Throwable ? 'exception' : 'log';
        if ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();
            if ($status >= 400 && $status <= 599) {
                $event = 'http.'.$status;
            }
        }
        $this->sink->log($level, 'academia.'.$event, []);
    }
}
