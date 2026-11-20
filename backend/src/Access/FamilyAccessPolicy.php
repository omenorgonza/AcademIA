<?php

declare(strict_types=1);

namespace AcademIA\Access;

/**
 * Pure domain rule; authentication and membership lookup belong in the application layer.
 *
 * This policy must receive a membership loaded by the server, never a role chosen by a client.
 */
final class FamilyAccessPolicy
{
    public function allows(
        string $actorId,
        FamilyMembership $membership,
        AcademicResource $resource,
        AccessAction $action,
    ): bool {
        if ($actorId === '' || $actorId !== $membership->userId || !$membership->active) {
            return false;
        }

        if ($membership->familyId !== $resource->familyId) {
            return false;
        }

        if ($membership->role === FamilyRole::Guardian) {
            return true;
        }

        return $action === AccessAction::Read && $membership->studentId === $resource->studentId;
    }
}
