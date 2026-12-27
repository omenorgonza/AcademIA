<?php

declare(strict_types=1);

namespace AcademIA\Activities;

interface ActivityRepository
{
    /** @return list<array<string,string>>|null Null means unauthorized */
    public function listForGuardian(string $actorId, string $familyId): ?array;

    /** @param array<string,string|null> $payload topicId may be null. Returns new UUID or null when inaccessible. */
    public function create(string $actorId, string $familyId, array $payload): ?string;

    /** @return bool|null True if activity exists and was updated, null for inaccessible. */
    public function changeStatus(string $actorId, string $familyId, string $activityId, string $status): ?bool;
}
