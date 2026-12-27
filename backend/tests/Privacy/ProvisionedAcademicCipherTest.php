<?php

declare(strict_types=1);

namespace AcademIA\Tests\Privacy;

use AcademIA\Privacy\ProvisionedAcademicCipher;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ProvisionedAcademicCipherTest extends TestCase
{
    private const VARS = ['ACADEMIA_ACADEMIC_KEYS_JSON', 'ACADEMIA_ACADEMIC_ACTIVE_KEY_ID', 'APP_ENV', 'ACADEMIA_ALLOW_SYNTHETIC_STUDENTS'];
    private const FAMILY = '00000000-0000-4000-8029-000000098801';
    private const STUDENT = '00000000-0000-4000-8029-000000098802';

    /** @var array<string,string|false> */
    private array $previous = [];

    protected function setUp(): void
    {
        foreach (self::VARS as $var) {
            $this->previous[$var] = getenv($var);
        }
        putenv('ACADEMIA_ACADEMIC_KEYS_JSON');
        putenv('ACADEMIA_ACADEMIC_ACTIVE_KEY_ID');
    }

    protected function tearDown(): void
    {
        foreach ($this->previous as $var => $value) {
            putenv($value === false ? $var : "$var=$value");
        }
    }

    public function testWithoutKeysOutsideSyntheticPilotFailsClosedOnFirstUse(): void
    {
        putenv('APP_ENV=prod');
        putenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes');
        $cipher = new ProvisionedAcademicCipher();
        $this->expectException(RuntimeException::class);
        $cipher->encrypt('Respuesta', self::FAMILY, self::STUDENT, 'exercise_answer');
    }

    public function testSyntheticPilotUsesMarkedDevOnlyKey(): void
    {
        putenv('APP_ENV=test');
        putenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes');
        $cipher = new ProvisionedAcademicCipher();
        $envelope = $cipher->encrypt('Respuesta', self::FAMILY, self::STUDENT, 'exercise_answer');
        self::assertStringStartsWith('ac1:' . ProvisionedAcademicCipher::SYNTHETIC_KEY_ID . ':', $envelope);
        self::assertSame('Respuesta', $cipher->decrypt($envelope, self::FAMILY, self::STUDENT, 'exercise_answer'));

        putenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=no');
        $this->expectException(RuntimeException::class);
        ProvisionedAcademicCipher::resolve();
    }

    public function testConfiguredKeysAlwaysWin(): void
    {
        putenv('APP_ENV=test');
        putenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes');
        putenv('ACADEMIA_ACADEMIC_KEYS_JSON=' . json_encode(['v_cfg' => base64_encode(str_repeat('k', 32))], JSON_THROW_ON_ERROR));
        putenv('ACADEMIA_ACADEMIC_ACTIVE_KEY_ID=v_cfg');
        $envelope = (new ProvisionedAcademicCipher())->encrypt('Respuesta', self::FAMILY, self::STUDENT, 'exercise_answer');
        self::assertStringStartsWith('ac1:v_cfg:', $envelope);
    }
}
