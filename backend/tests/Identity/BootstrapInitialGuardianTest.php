<?php

declare(strict_types=1);

namespace AcademIA\Tests\Identity;

use AcademIA\Identity\BootstrapInitialGuardian;
use AcademIA\Identity\CredentialHasher;
use AcademIA\Identity\InitialGuardianRepository;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BootstrapInitialGuardianTest extends TestCase
{
    private function service(array &$calls): BootstrapInitialGuardian
    {
        $repository = new class($calls) implements InitialGuardianRepository {
            public function __construct(private array &$calls)
            {
            }

            public function createFirstGuardian(string $email, string $passwordHash, string $familyAlias): string
            {
                $this->calls[] = [$email, $passwordHash, $familyAlias];

                return 'first-family';
            }
        };

        $hasher = new class implements CredentialHasher {
            public function hash(string $plaintext): string
            {
                if (strlen($plaintext) < 12 || strlen($plaintext) > 72) {
                    throw new InvalidArgumentException('Invalid password');
                }

                return 'hash-only';
            }

            public function verify(string $hash, string $plaintext): bool
            {
                return false;
            }

            public function needsRehash(string $hash): bool
            {
                return false;
            }
        };

        return new BootstrapInitialGuardian($repository, $hasher);
    }

    public function testCreatesNormalizedGuardianWithOnlyHashedPassword(): void
    {
        $calls = [];
        $service = $this->service($calls);

        self::assertSame('first-family', $service->create(
            '  ADULT@example.invalid  ',
            'a-very-long-private-secret',
            '  Hogar de prueba  ',
        ));
        self::assertSame([['adult@example.invalid', 'hash-only', 'Hogar de prueba']], $calls);
    }

    #[DataProvider('invalidInput')]
    public function testRefusesInvalidInputs(string $email, string $password, string $alias): void
    {
        $calls = [];
        $service = $this->service($calls);
        $this->expectException(InvalidArgumentException::class);
        try {
            $service->create($email, $password, $alias);
        } finally {
            self::assertSame([], $calls);
        }
    }

    public static function invalidInput(): iterable
    {
        yield 'invalid email' => ['bad', 'a-very-long-secret', 'Test'];
        yield 'overlong email' => [str_repeat('a', 260) . '@example.invalid', 'a-very-long-secret', 'Test'];
        yield 'password too short' => ['adult@example.invalid', 'short', 'Test'];
        yield 'password too long' => ['adult@example.invalid', str_repeat('x', 73), 'Test'];
        yield 'alias html' => ['adult@example.invalid', 'a-very-long-secret', '<script>'];
        yield 'blank alias' => ['adult@example.invalid', 'a-very-long-secret', ' '];
        yield 'long alias' => ['adult@example.invalid', 'a-very-long-secret', str_repeat('B', 81)];
        yield 'non-ASCII alias' => ['adult@example.invalid', 'a-very-long-secret', 'Niñez'];
    }
}
