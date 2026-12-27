<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

interface CurriculumRepository
{
    /** @return array{courses:array,subjects:array,topics:array,enrollments:array}|null */
    public function snapshot(string $actorId, string $familyId): ?array;

    /** @param array<string,string> $data
     * @return string|null new UUID, or null if forbidden/foreign/archived reference
     * @throws \DomainException on duplicate enrollment
     */
    public function create(string $actorId, string $familyId, string $kind, array $data): ?string;

    /** @param array{name:string}|array{archived:bool}|array{validated:bool} $change @return true|null null if forbidden or absent */
    public function update(string $actorId, string $familyId, string $kind, string $id, array $change): ?bool;

    /** @return true|null null if forbidden or absent
     * @throws CurriculumHasDependencies when children, enrollments or activities exist
     */
    public function delete(string $actorId, string $familyId, string $kind, string $id): ?bool;
}
