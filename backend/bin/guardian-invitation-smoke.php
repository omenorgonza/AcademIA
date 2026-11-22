<?php

declare(strict_types=1);

// Run exclusively in the ephemeral GitHub Actions E2E database after e2e-fixtures.php.
if (getenv('CI') !== 'true' || getenv('APP_ENV') !== 'test'
    || parse_url((string) getenv('DATABASE_URL'), PHP_URL_PATH) !== '/academia_e2e') {
    fwrite(STDERR, "Invitation smoke requires disposable academia_e2e CI database.\n");
    exit(1);
}

require dirname(__DIR__) . '/vendor/autoload.php';

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalGuardianInvitationRepository;

$db = ConnectionFactory::create((string) getenv('DATABASE_URL'));
$repository = new DbalGuardianInvitationRepository($db);
$guardianA = '00000000-0000-4000-8000-000000000711';
$guardianB = '00000000-0000-4000-8000-000000000719';
$familyA = '00000000-0000-4000-8000-000000000713';
$familyB = '00000000-0000-4000-8000-000000000714';
$emailB = 'e2e-second-guardian@example.invalid';

$assert = static function (bool $condition, string $reason): void {
    if (!$condition) {
        throw new RuntimeException($reason);
    }
};

$db->beginTransaction();
try {
    $assert($repository->issue($guardianB, $familyA, 'e2e-guardian@example.invalid') === null,
        'Foreign guardian must not issue invitations');
    $assert($repository->issue($guardianA, $familyA, 'e2e-guardian@example.invalid') === null,
        'Guardian cannot invite self');

    $first = $repository->issue($guardianA, $familyA, $emailB);
    $assert($first !== null, 'Eligible guardian should issue invitation');

    $stored = $db->fetchAssociative(
        'SELECT token_hash, invited_email FROM guardian_invitation WHERE family_id = :family',
        ['family' => $familyA],
    );
    $assert($stored !== false, 'Invitation must exist in PostgreSQL');
    $assert($stored['token_hash'] === hash('sha256', $first['token']), 'Only a token digest may be stored');
    $assert($stored['token_hash'] !== $first['token'], 'Raw bearer must never be stored');

    $assert($repository->accept($guardianA, $first['token']) === null,
        'Wrong recipient cannot accept token');

    $db->executeStatement(
        "UPDATE guardian_invitation SET created_at = NOW() - INTERVAL '2 minutes',
         expires_at = NOW() - INTERVAL '1 minute'
         WHERE token_hash = :hash",
        ['hash' => hash('sha256', $first['token'])],
    );
    $assert($repository->accept($guardianB, $first['token']) === null,
        'Expired token must not be accepted');

    $second = $repository->issue($guardianA, $familyA, $emailB);
    $assert($second !== null, 'Second invitation must be issued');
    $assert($repository->accept($guardianB, $second['token']) === $familyA,
        'Eligible guardian should accept valid invitation');
    $assert($repository->accept($guardianB, $second['token']) === null,
        'A used token cannot be replayed');

    $count = (int) $db->fetchOne(
        'SELECT count(*) FROM family_membership
         WHERE family_id = :family AND user_id = :actor AND role = :role',
        ['family' => $familyA, 'actor' => $guardianB, 'role' => 'guardian'],
    );
    $assert($count === 1, 'Acceptance must create precisely one guardian membership');

    // Max 5 invitations per issuer and family in one hour, even if expired/used.
    for ($i = 0; $i < 3; ++$i) {
        $assert($repository->issue($guardianA, $familyA, 'test' . $i . '@example.invalid') !== null,
            'Invitation should remain within hourly quota');
    }
    try {
        $repository->issue($guardianA, $familyA, 'sixth@example.invalid');
        throw new RuntimeException('Sixth invitation bypassed quota');
    } catch (DomainException) {
        // Quota works.
    }

    fwrite(STDOUT, "Guardian invitation integration smoke passed: hash, expiry, isolation, replay, quota.\n");
} finally {
    // All changes, including nested service transactions, are discarded.
    $db->rollBack();
}
