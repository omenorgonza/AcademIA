<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Tutoring;

use AcademIA\Tutoring\TutorProviderLease;

final class FakeLeases implements TutorProviderLease
{
    public int $acquired = 0;
    public int $released = 0;
    public string $lastId = '';

    public function __construct(private bool $grant = true)
    {
    }

    public function acquire(string $providerKey, string $leaseId): bool
    {
        if (preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D', $leaseId) !== 1) {
            throw new \LogicException('Lease ID is not a UUID v4.');
        }
        $this->lastId = $leaseId;
        $this->acquired += $this->grant ? 1 : 0;

        return $this->grant;
    }

    public function release(string $providerKey, string $leaseId): bool
    {
        ++$this->released;

        return $leaseId === $this->lastId;
    }
}
