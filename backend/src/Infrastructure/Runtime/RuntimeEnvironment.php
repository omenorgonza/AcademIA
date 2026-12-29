<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Runtime;

use RuntimeException;

/** SPEC-038: front-controller environment; prod by default and refuses an unsafe prod. */
final class RuntimeEnvironment
{
    public const ENVIRONMENTS = ['prod', 'dev', 'test'];
    /** Pilot switches that must never reach production. */
    public const PILOT_FLAGS = ['ACADEMIA_ALLOW_SYNTHETIC_STUDENTS', 'ACADEMIA_ALLOW_INITIAL_GUARDIAN'];
    private const OFF = ['', '0', 'no', 'false', 'off'];

    private function __construct(public readonly string $environment, public readonly bool $debug)
    {
    }

    /**
     * `php -S` leaves the process environment out of `$_SERVER`; copy APP_ENV/APP_DEBUG so they beat `.env`.
     *
     * @param array<array-key,mixed> $server
     * @param array<array-key,mixed> $env
     * @param array<array-key,mixed> $process real process environment (getenv())
     * @return array<array-key,mixed>
     */
    public static function withProcessVariables(array $server, array $env, array $process): array
    {
        foreach (['APP_ENV', 'APP_DEBUG'] as $name) {
            $value = $process[$name] ?? null;
            if (!isset($server[$name]) && !isset($env[$name]) && is_string($value) && trim($value) !== '') {
                $server[$name] = $value;
            }
        }

        return $server;
    }

    /**
     * @param array<array-key,mixed> $server variables after Dotenv::bootEnv()
     * @param array<array-key,mixed> $process real process environment (getenv())
     */
    public static function resolve(array $server, array $process = []): self
    {
        $environment = self::text($server['APP_ENV'] ?? 'prod');
        if (!in_array($environment, self::ENVIRONMENTS, true)) {
            throw new RuntimeException('APP_ENV must be prod, dev or test.');
        }
        $debug = self::text($server['APP_DEBUG'] ?? '0') === '1';
        if ($environment !== 'prod') {
            return new self($environment, $debug);
        }
        if ($debug) {
            throw new RuntimeException('APP_DEBUG must be off in prod.');
        }
        foreach (self::PILOT_FLAGS as $flag) {
            foreach ([$server, $process] as $source) {
                if (!in_array(strtolower(self::text($source[$flag] ?? '')), self::OFF, true)) {
                    throw new RuntimeException($flag . ' is a pilot flag and is not allowed in prod.');
                }
            }
        }

        return new self('prod', false);
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
