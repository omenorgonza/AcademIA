<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

/**
 * Persistent internal concurrency gate for a future remote LLM transport.
 * A lease has a short expiry, but expiry does NOT cancel remote work.
 */
interface TutorProviderLease
{
    /**
     * Only a newly acquired lease allows dispatch. Duplicate IDs fail closed.
     * Maximum two active leases per provider, one after an open circuit cools.
     */
    public function acquire(string $providerKey, string $leaseId): bool;

    /**
     * Mark a lease released. An identical retry is a no-op (true);
     * an unknown or cross-provider lease must fail closed.
     */
    public function release(string $providerKey, string $leaseId): bool;
}
