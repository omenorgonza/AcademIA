<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Security;

use AcademIA\Identity\CredentialHasher;
use InvalidArgumentException;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactory;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Symfony adapter for the identity credential contract. Never log plaintext credentials.
 */
final class SymfonyCredentialHasher implements CredentialHasher
{
    private PasswordHasherInterface $hasher;

    public function __construct()
    {
        $factory = new PasswordHasherFactory([
            'primary' => ['algorithm' => 'auto'],
        ]);
        $this->hasher = $factory->getPasswordHasher('primary');
    }

    public function hash(string $plaintext): string
    {
        $this->validateLength($plaintext);

        return $this->hasher->hash($plaintext);
    }

    public function verify(string $hash, string $plaintext): bool
    {
        if ($hash === '' || !$this->isLengthAllowed($plaintext)) {
            return false;
        }

        return $this->hasher->verify($hash, $plaintext);
    }

    public function needsRehash(string $hash): bool
    {
        return $this->hasher->needsRehash($hash);
    }

    private function validateLength(string $plaintext): void
    {
        if (!$this->isLengthAllowed($plaintext)) {
            throw new InvalidArgumentException('Password must be 12 to 72 bytes long.');
        }
    }

    private function isLengthAllowed(string $plaintext): bool
    {
        $length = strlen($plaintext);

        return $length >= 12 && $length <= 72;
    }
}
