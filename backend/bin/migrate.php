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
$files = glob(dirname(__DIR__) . '/migrations/Version*.sql');
if ($files === false || $files === []) {
    throw new RuntimeException('Migration files unavailable.');
}
sort($files, SORT_STRING);

foreach ($files as $file) {
    $sql = file_get_contents($file);
    if ($sql === false) {
        throw new RuntimeException('Migration file unreadable.');
    }

    $connection->executeStatement($sql);
}

fwrite(STDOUT, "Development/test schema files applied.\n");
