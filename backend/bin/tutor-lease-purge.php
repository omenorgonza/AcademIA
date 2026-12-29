<?php

declare(strict_types=1);

// SPEC-041 (A-12): purges old tutor provider leases. Idempotent; safe to schedule daily.
// Usage: DATABASE_URL=... php bin/tutor-lease-purge.php [days, default 30]

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderLeaseRetention;

require dirname(__DIR__) . '/vendor/autoload.php';

$url = getenv('DATABASE_URL') ?: '';
$days = $argv[1] ?? '30';
if ($url === '' || preg_match('/\A[0-9]{1,3}\z/D', $days) !== 1) {
    fwrite(STDERR, "Usage: DATABASE_URL=... php bin/tutor-lease-purge.php [days 1-365]\n");
    exit(1);
}

$purged = (new DbalTutorProviderLeaseRetention(ConnectionFactory::create($url)))
    ->purgeOlderThan((int) $days);
fwrite(STDOUT, sprintf("Purged %d tutor provider leases older than %d days.\n", $purged, (int) $days));
