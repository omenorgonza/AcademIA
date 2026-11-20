<?php

declare(strict_types=1);

namespace AcademIA\Identity;

interface CredentialHasher
{
    public function hash(string $plaintext): string;

    public function verify(string $hash, string $plaintext): bool;

    public function needsRehash(string $hash): bool;
}
