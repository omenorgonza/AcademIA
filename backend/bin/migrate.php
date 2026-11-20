<?php

declare(strict_types=1);

use AcademIA\Infrastructure\Persistence\ConnectionFactory;

require dirname(__DIR__) . '/vendor/autoload.php';

$url = getenv('DATABASE_URL') ?: '';
$environment = getenv('APP_ENV') ?: '';

if ($url === '' || !in_array($environment, ['dev', 'test'], true)) {
    fwrite(STDERR, "Migrations require DATABASE_URL and APP_ENV=dev or test.\n");
    exit(1);
}

$connection = ConnectionFactory::create($url);
$sql = file_get_contents(dirname(__DIR__) . '/migrations/Version202611200001.sql');

if ($sql === false) {
    throw new RuntimeException('Migration file unavailable.');
}

$connection->executeStatement($sql);
fwrite(STDOUT, "Initial schema applied to development/test database.\n");
