<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Runtime;

use AcademIA\Infrastructure\Runtime\RuntimeEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Dotenv\Dotenv;

final class RuntimeEnvironmentTest extends TestCase
{
    public function testWithoutVariablesRunsProdWithoutDebug(): void
    {
        $runtime = RuntimeEnvironment::resolve([], []);
        self::assertSame('prod', $runtime->environment);
        self::assertFalse($runtime->debug);
    }

    public function testVersionedDotenvDefaultsToProdWithoutDebug(): void
    {
        $values = (new Dotenv())->parse((string) file_get_contents(dirname(__DIR__, 3) . '/.env'));
        self::assertSame('prod', $values['APP_ENV'] ?? null);
        self::assertArrayNotHasKey('APP_DEBUG', $values);
        self::assertFalse(RuntimeEnvironment::resolve($values)->debug);
    }

    /** @return iterable<string,array{array<string,string>,array<string,string>}> */
    public static function unsafeProd(): iterable
    {
        yield 'synthetic students flag' => [['APP_ENV' => 'prod', 'ACADEMIA_ALLOW_SYNTHETIC_STUDENTS' => 'yes'], []];
        yield 'initial guardian flag' => [['APP_ENV' => 'prod', 'ACADEMIA_ALLOW_INITIAL_GUARDIAN' => 'yes'], []];
        yield 'flag only in getenv' => [['APP_ENV' => 'prod'], ['ACADEMIA_ALLOW_SYNTHETIC_STUDENTS' => 'yes']];
        yield 'flag with odd value' => [[], ['ACADEMIA_ALLOW_SYNTHETIC_STUDENTS' => ' YES ']];
        yield 'debug in prod' => [['APP_ENV' => 'prod', 'APP_DEBUG' => '1'], []];
        yield 'unknown environment' => [['APP_ENV' => 'staging'], []];
        yield 'phpunit kernel env' => [['APP_ENV' => 'phpunit'], []];
    }

    /**
     * @param array<string,string> $server
     * @param array<string,string> $process
     */
    #[DataProvider('unsafeProd')]
    public function testUnsafeConfigurationRefusesToStart(array $server, array $process): void
    {
        $this->expectException(RuntimeException::class);
        RuntimeEnvironment::resolve($server, $process);
    }

    public function testProdAcceptsFlagsExplicitlyOff(): void
    {
        $runtime = RuntimeEnvironment::resolve(
            ['APP_ENV' => 'prod', 'APP_DEBUG' => '0', 'ACADEMIA_ALLOW_SYNTHETIC_STUDENTS' => 'no'],
            ['ACADEMIA_ALLOW_INITIAL_GUARDIAN' => ''],
        );
        self::assertSame('prod', $runtime->environment);
        self::assertFalse($runtime->debug);
    }

    public function testProcessVariablesFillOnlyWhatIsMissing(): void
    {
        $process = ['APP_ENV' => 'test', 'APP_DEBUG' => '0', 'PATH' => '/bin'];
        self::assertSame(['APP_ENV' => 'test', 'APP_DEBUG' => '0'], RuntimeEnvironment::withProcessVariables([], [], $process));
        self::assertSame(['APP_ENV' => 'dev', 'APP_DEBUG' => '0'], RuntimeEnvironment::withProcessVariables(['APP_ENV' => 'dev'], [], $process));
        self::assertSame(['APP_DEBUG' => '0'], RuntimeEnvironment::withProcessVariables([], ['APP_ENV' => 'dev'], $process));
        self::assertSame([], RuntimeEnvironment::withProcessVariables([], [], ['APP_ENV' => ' ']));
    }

    public function testDevAndTestKeepTheirDebugAndPilotFlags(): void
    {
        $flag = ['ACADEMIA_ALLOW_SYNTHETIC_STUDENTS' => 'yes'];
        $dev = RuntimeEnvironment::resolve(['APP_ENV' => 'dev', 'APP_DEBUG' => '1'] + $flag, $flag);
        self::assertSame(['dev', true], [$dev->environment, $dev->debug]);
        $test = RuntimeEnvironment::resolve(['APP_ENV' => 'test', 'APP_DEBUG' => '0'] + $flag, $flag);
        self::assertSame(['test', false], [$test->environment, $test->debug]);
    }
}
