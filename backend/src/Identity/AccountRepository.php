<?php

declare(strict_types=1);

namespace AcademIA\Identity;

interface AccountRepository
{
    public function findByEmail(string $normalizedEmail): ?StoredAccount;
}
