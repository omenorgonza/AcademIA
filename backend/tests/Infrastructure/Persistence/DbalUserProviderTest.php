<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Security\DatabaseUser;
use AcademIA\Infrastructure\Security\DbalUserProvider;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final class DbalUserProviderTest extends TestCase
{
    private Connection $connection;
    private DbalUserProvider $provider;
    private const ID = '00000000-0000-4000-8000-000000000981';

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if ($url === false || $url === '') {
            self::markTestSkipped('PostgreSQL integration database missing.');
        }

        $this->connection = ConnectionFactory::create($url);
        $this->connection->beginTransaction();
        $this->connection->insert('app_user', [
            'id' => self::ID,
            'email' => 'ActiveGuardian@Example.invalid',
            'password_hash' => 'fake-hash-test-only',
        ]);
        $this->provider = new DbalUserProvider($this->connection);
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            $this->connection->close();
        }
    }

    public function testLoadByEmailAndRefreshById(): void
    {
        $user = $this->provider->loadUserByIdentifier('activeguardian@example.invalid');
        self::assertInstanceOf(DatabaseUser::class, $user);
        self::assertSame(self::ID, $user->getUserIdentifier());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertSame(self::ID, $this->provider->refreshUser($user)->getUserIdentifier());
    }

    public function testDeactivatedAccountCannotRefreshSession(): void
    {
        $user = $this->provider->loadUserByIdentifier('activeguardian@example.invalid');
        $this->connection->update(
            'app_user', ['is_active' => false], ['id' => self::ID],
            ['is_active' => ParameterType::BOOLEAN],
        );

        $this->expectException(UserNotFoundException::class);
        $this->provider->refreshUser($user);
    }

    public function testCodeOnlyStudentAccountLoadsByIdOnlyAndCarriesStudentRole(): void
    {
        $id = '00000000-0000-4000-8000-000000000982';
        $this->connection->insert('app_user', [
            'id' => $id, 'email' => $id . '@student-access.example.invalid', 'password_hash' => 'fake-hash-test-only',
        ]);

        self::assertSame(['ROLE_USER', 'ROLE_STUDENT'], $this->provider->loadUserByIdentifier($id)->getRoles());
        $this->expectException(UserNotFoundException::class);
        $this->provider->loadUserByIdentifier($id . '@Student-Access.example.invalid');
    }

    public function testUnrecognizedIdentifierFailsClosed(): void
    {
        $this->expectException(UserNotFoundException::class);
        $this->provider->loadUserByIdentifier('missing@example.invalid');
    }
}
