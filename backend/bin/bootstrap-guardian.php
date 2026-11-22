<?php

declare(strict_types=1);

use AcademIA\Identity\BootstrapInitialGuardian;
use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalInitialGuardianRepository;
use AcademIA\Infrastructure\Security\SymfonyCredentialHasher;

require dirname(__DIR__) . '/vendor/autoload.php';

$environment = getenv('APP_ENV') ?: '';
$dbUrl = getenv('DATABASE_URL') ?: '';
$dbName = parse_url($dbUrl, PHP_URL_PATH);

if (!in_array($environment, ['dev', 'test'], true)
    || getenv('ACADEMIA_ALLOW_INITIAL_GUARDIAN') !== 'yes'
    || !in_array($dbName, ['/academia_dev', '/academia_test'], true)) {
    fwrite(STDERR, "Initial provisioning is restricted to approved development/test databases.\n");
    exit(1);
}

if ($argc !== 3 || !function_exists('stream_isatty') || stream_isatty(STDIN)) {
    fwrite(STDERR, "Usage: pipe a private password via STDIN to bootstrap-guardian.php <email> <family_alias>.\n");
    exit(1);
}

// Password must never appear as an argument, in a URL, log, or the process command line.
$password = stream_get_contents(STDIN, 1024);
if (!is_string($password) || $password === '') {
    fwrite(STDERR, "Missing password on STDIN.\n");
    exit(1);
}
$password = rtrim($password, "\r\n");

try {
    $service = new BootstrapInitialGuardian(
        new DbalInitialGuardianRepository(ConnectionFactory::create($dbUrl)),
        new SymfonyCredentialHasher(),
    );
    $familyId = $service->create($argv[1], $password, $argv[2]);
} catch (\InvalidArgumentException | \DomainException $exception) {
    // Intentionally omit exception details, DB hostname, and user input.
    fwrite(STDERR, "Provisioning rejected: invalid input or guardian already configured.\n");
    exit(1);
} catch (\Throwable) {
    fwrite(STDERR, "Provisioning could not be completed. Verify the isolated database.\n");
    exit(1);
} finally {
    $password = '';
}

fwrite(STDOUT, "Initial guardian and family created: " . $familyId . "\n");
