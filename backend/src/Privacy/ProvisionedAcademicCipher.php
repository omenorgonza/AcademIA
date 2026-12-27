<?php

declare(strict_types=1);

namespace AcademIA\Privacy;

use RuntimeException;

/**
 * Lazily resolves the cipher on first use, so routes that never encrypt still boot.
 * Configured keys always win; only the dev/test synthetic pilot may use the public dev-only key.
 */
final class ProvisionedAcademicCipher implements AcademicFieldCipher
{
    public const SYNTHETIC_KEY_ID = 'synthetic_dev_only';

    private ?AcademicFieldCipher $inner = null;

    public function encrypt(string $plaintext, string $familyId, string $studentId, string $field): string
    {
        return $this->inner()->encrypt($plaintext, $familyId, $studentId, $field);
    }

    public function decrypt(string $envelope, string $familyId, string $studentId, string $field): string
    {
        return $this->inner()->decrypt($envelope, $familyId, $studentId, $field);
    }

    public static function resolve(): AcademicFieldCipher
    {
        $keys = getenv('ACADEMIA_ACADEMIC_KEYS_JSON');
        if (is_string($keys) && $keys !== '') {
            return AcademicCipherFromEnvironment::create();
        }
        if (!in_array(getenv('APP_ENV'), ['dev', 'test'], true) || getenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS') !== 'yes') {
            throw new RuntimeException('Academic encryption is not configured.');
        }
        // Publicly derivable on purpose: it protects only fictional Demo N data, never real records.
        $key = base64_encode(hash('sha256', 'academia-synthetic-pilot-dev-only-key', true));

        return new SodiumAcademicFieldCipher([self::SYNTHETIC_KEY_ID => $key], self::SYNTHETIC_KEY_ID);
    }

    private function inner(): AcademicFieldCipher
    {
        return $this->inner ??= self::resolve();
    }
}
