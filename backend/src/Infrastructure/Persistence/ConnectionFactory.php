<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use InvalidArgumentException;

final class ConnectionFactory
{
    public static function create(string $dsn): Connection
    {
        if (trim($dsn) === '') {
            throw new InvalidArgumentException('DATABASE_URL is required.');
        }

        $parser = new DsnParser([
            'postgresql' => 'pdo_pgsql',
            'postgres' => 'pdo_pgsql',
        ]);

        return DriverManager::getConnection($parser->parse($dsn));
    }
}
