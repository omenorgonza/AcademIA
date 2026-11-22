<?php

declare(strict_types=1);

namespace AcademIA\Access;

use InvalidArgumentException;

final readonly class GuardianInvitationService
{
    public function __construct(private GuardianInvitationRepository $repository)
    {
    }

    /** @return array{token:string,expiresAt:string}|null */
    public function issue(string $actorId, string $familyId, string $email): ?array
    {
        $email = strtolower(trim($email));
        if (!preg_match('/^[0-9a-f-]{36}$/iD', $familyId)
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 254) {
            throw new InvalidArgumentException('Invalid invitation input.');
        }

        return $this->repository->issue($actorId, $familyId, $email);
    }

    public function accept(string $actorId, string $token): ?string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new InvalidArgumentException('Invalid invitation token.');
        }

        return $this->repository->accept($actorId, $token);
    }
}
