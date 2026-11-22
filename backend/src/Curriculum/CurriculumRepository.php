<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

interface CurriculumRepository
{
    /** @return array{courses:array,subjects:array,topics:array,enrollments:array}|null */
    public function snapshot(string $actorId, string $familyId): ?array;

    /** @param array<string,string> $data
     * @return string|null new UUID, or null if forbidden/foreign reference
     * @throws \DomainException on duplicate enrollment
     */
    public function create(string $actorId, string $familyId, string $kind, array $data): ?string;
}
