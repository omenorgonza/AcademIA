<?php

declare(strict_types=1);

namespace AcademIA\Identity;

/**
 * Authentication application service; HTTP and session creation are separate.
 * Returns only a verified active actor ID or null, never its password hash.
 */
final readonly class PasswordAuthenticationService
{
    public function __construct(
        private AccountRepository $accounts,
        private CredentialHasher $credentials,
    ) {
    }

    public function authenticate(string $email, string $password): ?string
    {
        // Avoid expensive database work on malformed or arbitrarily large inputs.
        $normalizedEmail = strtolower(trim($email));
        if (strlen($normalizedEmail) > 254
            || filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false
            || strlen($password) < 12
            || strlen($password) > 72
        ) {
            return null;
        }

        $account = $this->accounts->findByEmail($normalizedEmail);
        if ($account === null || !$account->active || $account->passwordHash === '') {
            return null;
        }

        return $this->credentials->verify($account->passwordHash, $password)
            ? $account->id
            : null;
    }
}
