<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Access\AcademicResource;
use AcademIA\Access\AcademicResourceRepository;
use Doctrine\DBAL\Connection;

final readonly class DbalAcademicResourceRepository implements AcademicResourceRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function findInFamily(string $familyId, string $resourceId): ?AcademicResource
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, family_id, student_id FROM academic_resource
             WHERE family_id = :family AND id = :resource',
            ['family' => $familyId, 'resource' => $resourceId],
        );

        if ($row === false) {
            return null;
        }

        return new AcademicResource($row['id'], $row['family_id'], $row['student_id']);
    }
}
