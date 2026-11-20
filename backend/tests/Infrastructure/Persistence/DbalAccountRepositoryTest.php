<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Identity\PasswordAuthenticationService;
use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalAccountRepository;
use AcademIA\Infrastructure\Security\SymfonyCredentialHasher;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\TestCase;

final class DbalAccountRepositoryTest extends TestCase
{
    private Connection $connection;
    private PasswordAuthenticationService $service;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if ($url === false || $url === '') {
            self::markTestSkipped('Integration database not configured.');
        }

        $this->connection = ConnectionFactory::create($url);
        $this->connection->beginTransaction();

        $hash = (new SymfonyCredentialHasher())->hash('Long-verified-passphrase-123');
        $this->connection->insert('app_user', [
            'id' => '00000000-0000-4000-8000-000000000901',
            'email' => 'Guardian@Example.invalid',
            'password_hash' => $hash,
        ]);

        $this->service = new PasswordAuthenticationService(
            new DbalAccountRepository($this->connection),
            new SymfonyCredentialHasher(),
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->connection) && $this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    public function testCaseInsensitiveLookupAndCorrectCredentials(): void
    {
        self::assertSame(
            '00000000-0000-4000-8000-000000000901',
            $this->service->authenticate('guardian@example.invalid', 'Long-verified-passphrase-123'),
        );
        self::assertNull($this->service->authenticate(
            'GUARDIAN@EXAMPLE.INVALID',
            'wrong-password-longer-than-twelve',
        ));
    }

    public function testInactiveAccountIsDenied(): void
    {
        $this->connection->update('app_user', ['is_active' => false],
            ['id' => '00000000-0000-4000-8000-000000000901'],
            ['is_active' => ParameterType::BOOLEAN]);

        self::assertNull($this->service->authenticate(
            'guardian@example.invalid',
            'Long-verified-passphrase-123',
        ));
    }

    public function testCaseInsensitiveDuplicateEmailIsRejectedByDatabase(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);
        $this->connection->insert('app_user', [
            'id' => '00000000-0000-4000-8000-000000000902',
            'email' => 'guardian@example.invalid',
            'password_hash' => 'unused',
        ]);
    }
}
