<?php

declare(strict_types=1);

namespace AcademIA\Identity;

final readonly class StoredAccount
{
    public function __construct(
        public string $id,
        public string $passwordHash,
        public bool $active,
    ) {
    }
}
