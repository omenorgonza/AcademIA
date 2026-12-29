<?php

declare(strict_types=1);

namespace AcademIA\Tests\Http;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/** SPEC-038: runs public/index.php in a clean process, as a deployment would. */
final class FrontControllerEnvironmentTest extends TestCase
{
    public function testWithoutVariablesServesProdWithoutDebugTraces(): void
    {
        // A non-debug kernel never refreshes its cache, so start from a clean one.
        (new Filesystem())->remove(dirname(__DIR__, 2) . '/var/cache/prod');
        [$code, $out] = $this->runFrontController([]);
        self::assertSame(0, $code);
        self::assertStringContainsString('404 Not Found', $out);
        self::assertStringNotContainsString('No route found', $out);
        self::assertStringNotContainsString('RouterListener', $out);
    }

    public function testProdWithPilotFlagRefusesToStart(): void
    {
        [$code, $out] = $this->runFrontController(['APP_ENV' => 'prod', 'ACADEMIA_ALLOW_SYNTHETIC_STUDENTS' => 'yes']);
        self::assertSame(1, $code);
        self::assertSame('', $out);
    }

    public function testTestEnvironmentKeepsDebugByDefault(): void
    {
        [$code, $out] = $this->runFrontController(['APP_ENV' => 'test', 'ACADEMIA_ALLOW_SYNTHETIC_STUDENTS' => 'yes']);
        self::assertSame(0, $code);
        self::assertStringContainsString('No route found', $out);
    }

    public function testBuiltInServerHonoursProcessEnvironment(): void
    {
        // Regression: under `php -S` the process APP_ENV is absent from $_SERVER, so `.env` (prod) used to win.
        $backend = dirname(__DIR__, 2);
        $port = random_int(18100, 18900);
        $env = ['PATH' => (string) getenv('PATH'), 'APP_ENV' => 'test', 'APP_DEBUG' => '0', 'ACADEMIA_ALLOW_SYNTHETIC_STUDENTS' => 'yes'];
        if (is_string(getenv('DATABASE_URL'))) {
            $env['DATABASE_URL'] = getenv('DATABASE_URL');
        }
        $command = [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $backend . '/public', $backend . '/public/index.php'];
        $server = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $backend, $env);
        self::assertIsResource($server);
        try {
            $body = false;
            $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
            for ($try = 0; $try < 50 && $body === false; ++$try) {
                usleep(200_000);
                $body = @file_get_contents('http://127.0.0.1:' . $port . '/api/health', false, $context);
            }
            self::assertIsString($body);
            self::assertStringContainsString('academia-api', $body);
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }

    /**
     * @param array<string,string> $variables
     * @return array{int,string}
     */
    private function runFrontController(array $variables): array
    {
        $backend = dirname(__DIR__, 2);
        if (!isset($variables['APP_ENV']) && is_file($backend . '/.env.local')) {
            self::markTestSkipped('A local .env.local may override the versioned default.');
        }
        // Under the CLI SAPI Symfony renders errors as a CLI dump; web=1 mimics a web server.
        $env = $variables + ['PATH' => (string) getenv('PATH'), 'APP_RUNTIME_MODE' => 'web=1', 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/spec-038-missing'];
        if (is_string(getenv('DATABASE_URL'))) {
            $env['DATABASE_URL'] = getenv('DATABASE_URL');
        }
        $process = proc_open([PHP_BINARY, $backend . '/public/index.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $backend, $env);
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out];
    }
}
