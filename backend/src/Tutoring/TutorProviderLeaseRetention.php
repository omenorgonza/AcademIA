<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

/**
 * Retention of provider leases (SPEC-041, A-12). Purging is idempotent and never
 * frees a lease ID for reuse; an unresolved probe lease is never purged.
 */
interface TutorProviderLeaseRetention
{
    /** Deletes leases acquired more than $days days ago; returns the number deleted. */
    public function purgeOlderThan(int $days): int;
}
