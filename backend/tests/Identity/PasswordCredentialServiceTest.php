<?php

declare(strict_types=1);

namespace AcademIA\Tests\Identity;

use AcademIA\Infrastructure\Security\SymfonyCredentialHasher;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PasswordCredentialServiceTest extends TestCase
{
    public function testHashesAndVerifiesButNeverPersistsPlaintext(): void
    {
        $service = new SymfonyCredentialHasher();
        $plaintext = 'A-long-test-passphrase-123';
        $hash = $service->hash($plaintext);

        self::assertNotSame($plaintext, $hash);
        self::assertTrue($service->verify($hash, $plaintext));
        self::assertFalse($service->verify($hash, 'Different-password-123'));
    }

    public function testTwoHashesOfTheSamePasswordDiffer(): void
    {
        $service = new SymfonyCredentialHasher();
        $password = 'Another-example-passphrase-123';

        self::assertNotSame($service->hash($password), $service->hash($password));
    }

    public function testShortPasswordsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SymfonyCredentialHasher())->hash('short');
    }

    public function testVeryLongPasswordsAreRejectedWithoutHashing(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new SymfonyCredentialHasher())->hash(str_repeat('a', 1000));
    }

    public function testInvalidLengthNeverAuthenticates(): void
    {
        $service = new SymfonyCredentialHasher();
        $hash = $service->hash('Valid-passphrase-123');

        self::assertFalse($service->verify($hash, ''));
        self::assertFalse($service->verify($hash, str_repeat('x', 1000)));
    }

    public function testNewHashDoesNotNeedRehash(): void
    {
        $service = new SymfonyCredentialHasher();
        self::assertFalse($service->needsRehash($service->hash('Valid-passphrase-123')));
    }
}
