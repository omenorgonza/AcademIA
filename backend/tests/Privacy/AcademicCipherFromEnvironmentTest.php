<?php

declare(strict_types=1);

namespace AcademIA\Tests\Privacy;

use AcademIA\Privacy\AcademicCipherFromEnvironment;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AcademicCipherFromEnvironmentTest extends TestCase
{
    private string|false $previousKeys;
    private string|false $previousActive;

    protected function setUp(): void
    {
        $this->previousKeys = getenv('ACADEMIA_ACADEMIC_KEYS_JSON');
        $this->previousActive = getenv('ACADEMIA_ACADEMIC_ACTIVE_KEY_ID');
    }

    protected function tearDown(): void
    {
        self::restore('ACADEMIA_ACADEMIC_KEYS_JSON', $this->previousKeys);
        self::restore('ACADEMIA_ACADEMIC_ACTIVE_KEY_ID', $this->previousActive);
    }

    public function testMissingKeyFailsClosed(): void
    {
        putenv('ACADEMIA_ACADEMIC_KEYS_JSON');
        putenv('ACADEMIA_ACADEMIC_ACTIVE_KEY_ID');
        $this->expectException(RuntimeException::class);
        AcademicCipherFromEnvironment::create();
    }

    public function testTestOnlyProvisioningRoundTrips(): void
    {
        putenv('ACADEMIA_ACADEMIC_KEYS_JSON=' . json_encode([
            'v_test' => base64_encode(str_repeat('t', 32)),
        ], JSON_THROW_ON_ERROR));
        putenv('ACADEMIA_ACADEMIC_ACTIVE_KEY_ID=v_test');
        $cipher = AcademicCipherFromEnvironment::create();
        $family = '00000000-0000-4000-8000-000000098701';
        $student = '00000000-0000-4000-8000-000000098702';
        $encrypted = $cipher->encrypt('Synthetic', $family, $student, 'private_note');
        self::assertSame('Synthetic', $cipher->decrypt($encrypted, $family, $student, 'private_note'));
    }

    private static function restore(string $name, string|false $original): void
    {
        putenv($original === false ? $name : $name . '=' . $original);
    }
}
