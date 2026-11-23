<?php

declare(strict_types=1);

namespace AcademIA\Privacy;

use RuntimeException;

/**
 * Explicit secret provisioning. No default keys and no APP_SECRET fallback.
 * Environment values should be supplied by a deployment secret manager.
 */
final class AcademicCipherFromEnvironment
{
    public static function create(): AcademicFieldCipher
    {
        $json = getenv('ACADEMIA_ACADEMIC_KEYS_JSON');
        $active = getenv('ACADEMIA_ACADEMIC_ACTIVE_KEY_ID');
        if (!is_string($json) || $json === '' || !is_string($active) || $active === '') {
            throw new RuntimeException('Academic encryption is not configured.');
        }
        $ring = json_decode($json, true, 8);
        if (!is_array($ring) || array_is_list($ring)) {
            throw new RuntimeException('Academic encryption is not configured.');
        }

        try {
            return new SodiumAcademicFieldCipher($ring, $active);
        } catch (\InvalidArgumentException $exception) {
            throw new RuntimeException('Academic encryption is not configured.', 0, $exception);
        }
    }
}
