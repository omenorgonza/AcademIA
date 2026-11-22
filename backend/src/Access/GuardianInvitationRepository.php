<?php

declare(strict_types=1);

namespace AcademIA\Access;

interface GuardianInvitationRepository
{
    /** @return array{token:string,expiresAt:string}|null */
    public function issue(string $actorId, string $familyId, string $email): ?array;

    /** @return string|null Family ID on success; null for invalid token/actor. */
    public function accept(string $actorId, string $token): ?string;
}
