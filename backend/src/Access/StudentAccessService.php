<?php

declare(strict_types=1);

namespace AcademIA\Access;

use InvalidArgumentException;

/** Issues, revokes and redeems one-time student codes; only their SHA-256 is persisted. */
final readonly class StudentAccessService
{
    /** Accounts in this reserved domain can never sign in with a password. */
    public const ACCOUNT_DOMAIN = 'student-access.example.invalid';
    public const CODE_TTL_MINUTES = 15;
    // 32 unambiguous symbols x 16 positions = 80 bits of entropy.
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private StudentAccessRepository $repository)
    {
    }

    /** @return string|null formatted code shown once to the guardian; null when inaccessible */
    public function issue(string $guardianId, string $familyId, string $studentId): ?string
    {
        $raw = '';
        for ($i = 0; $i < 16; ++$i) {
            $raw .= self::ALPHABET[random_int(0, 31)];
        }

        $issued = $this->repository->issueCode($guardianId, $familyId, $studentId, self::hash($raw));

        return $issued === true ? implode('-', str_split($raw, 4)) : null;
    }

    public function revoke(string $guardianId, string $familyId, string $studentId): ?bool
    {
        return $this->repository->revoke($guardianId, $familyId, $studentId);
    }

    /** @throws InvalidArgumentException when the code is malformed */
    public function redeem(string $code): ?string
    {
        $normalized = strtoupper(str_replace(['-', ' '], '', $code));
        if (preg_match('/^[A-HJ-NP-Z2-9]{16}$/D', $normalized) !== 1) {
            throw new InvalidArgumentException('Malformed access code.');
        }

        return $this->repository->redeem(self::hash($normalized));
    }

    public static function isStudentAccountEmail(string $email): bool
    {
        return str_ends_with(strtolower($email), '@' . self::ACCOUNT_DOMAIN);
    }

    private static function hash(string $normalized): string
    {
        return hash('sha256', $normalized);
    }
}
