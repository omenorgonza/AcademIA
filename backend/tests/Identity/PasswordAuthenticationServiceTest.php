<?php

declare(strict_types=1);

namespace AcademIA\Tests\Identity;

use AcademIA\Identity\AccountRepository;
use AcademIA\Identity\CredentialHasher;
use AcademIA\Identity\PasswordAuthenticationService;
use AcademIA\Identity\StoredAccount;
use PHPUnit\Framework\TestCase;

final class PasswordAuthenticationServiceTest extends TestCase
{
    private const SECRET = 'Long-test-passphrase-123';

    private function service(?StoredAccount $account, array &$queries): PasswordAuthenticationService
    {
        $repository = new class($account, $queries) implements AccountRepository {
            public function __construct(
                private ?StoredAccount $account,
                private array &$queries,
            ) {
            }

            public function findByEmail(string $normalizedEmail): ?StoredAccount
            {
                $this->queries[] = $normalizedEmail;

                return $this->account;
            }
        };

        $hasher = new class implements CredentialHasher {
            public function hash(string $plaintext): string
            {
                return 'hash:' . $plaintext;
            }

            public function verify(string $hash, string $plaintext): bool
            {
                return hash_equals($hash, $this->hash($plaintext));
            }

            public function needsRehash(string $hash): bool
            {
                return false;
            }
        };

        return new PasswordAuthenticationService($repository, $hasher);
    }

    public function testCorrectPasswordForActiveAccountReturnsActorId(): void
    {
        $queries = [];
        $service = $this->service(new StoredAccount('actor-1', 'hash:' . self::SECRET, true), $queries);

        self::assertSame('actor-1', $service->authenticate('  Adult@Example.COM ', self::SECRET));
        self::assertSame(['adult@example.com'], $queries);
    }

    public function testIncorrectPasswordIsRejected(): void
    {
        $queries = [];
        $service = $this->service(new StoredAccount('actor-1', 'hash:' . self::SECRET, true), $queries);

        self::assertNull($service->authenticate('adult@example.com', 'Wrong-test-passphrase-123'));
    }

    public function testInactiveAndMissingAccountsAreRejected(): void
    {
        $queries = [];
        self::assertNull($this->service(new StoredAccount('actor-1', 'hash:' . self::SECRET, false), $queries)
            ->authenticate('adult@example.com', self::SECRET));
        self::assertNull($this->service(null, $queries)
            ->authenticate('adult@example.com', self::SECRET));
    }

    public function testMalformedInputIsRejectedWithoutRepositoryLookup(): void
    {
        $queries = [];
        $service = $this->service(new StoredAccount('actor-1', 'hash:' . self::SECRET, true), $queries);
        self::assertNull($service->authenticate('not-an-email', self::SECRET));
        self::assertNull($service->authenticate(str_repeat('a', 300) . '@example.com', self::SECRET));
        self::assertNull($service->authenticate('adult@example.com', 'short'));
        self::assertNull($service->authenticate('adult@example.com', str_repeat('x', 1000)));
        self::assertSame([], $queries);
    }
}
