<?php

declare(strict_types=1);

namespace AcademIA\Privacy;

interface AcademicFieldCipher
{
    /** Encrypt academic text with field- and tenant-bound authenticated context. */
    public function encrypt(string $plaintext, string $familyId, string $studentId, string $field): string;

    /** Reject malformed, tampered or wrong-context ciphertext without returning plaintext. */
    public function decrypt(string $envelope, string $familyId, string $studentId, string $field): string;
}
