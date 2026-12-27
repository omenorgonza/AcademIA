<?php

declare(strict_types=1);

namespace AcademIA\Privacy;

use InvalidArgumentException;

/** SPEC-032: export and erasure of a synthetic student's data by a guardian of the family. */
final readonly class StudentDataService
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D';
    private const ALIAS = '/\ADemo [1-9][0-9]{0,2}\z/D';

    public function __construct(private StudentDataRepository $repository)
    {
    }

    /** @return array<string,mixed>|null */
    public function export(string $actorId, string $familyId, string $studentId): ?array
    {
        if (!self::uuids($familyId, $studentId)) {
            return null;
        }

        return $this->repository->exportForGuardian($actorId, strtolower($familyId), strtolower($studentId));
    }

    /**
     * @param array<string,mixed> $input exactly {"confirm": "Demo N"}, the alias typed by the guardian
     * @return bool|null true erased; false confirmation mismatch; null inaccessible
     */
    public function erase(string $actorId, string $familyId, string $studentId, array $input): ?bool
    {
        if (array_keys($input) !== ['confirm'] || !is_string($input['confirm'])
            || preg_match(self::ALIAS, $input['confirm']) !== 1) {
            throw new InvalidArgumentException('Invalid erasure confirmation.');
        }
        if (!self::uuids($familyId, $studentId)) {
            return null;
        }

        return $this->repository->eraseForGuardian($actorId, strtolower($familyId), strtolower($studentId),
            $input['confirm']);
    }

    private static function uuids(string ...$ids): bool
    {
        foreach ($ids as $id) {
            if (preg_match(self::UUID, strtolower($id)) !== 1) {
                return false;
            }
        }

        return true;
    }
}
