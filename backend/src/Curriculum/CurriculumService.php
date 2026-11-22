<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

use InvalidArgumentException;

final readonly class CurriculumService
{
    public function __construct(private CurriculumRepository $repository)
    {
    }

    public function list(string $actorId, string $familyId): ?array
    {
        return $this->repository->snapshot($actorId, $familyId);
    }

    /** @param array<string,mixed> $input */
    public function create(string $actorId, string $familyId, string $kind, array $input): ?string
    {
        $fields = match ($kind) {
            'course' => ['name'],
            'subject' => ['courseId', 'name'],
            'topic' => ['subjectId', 'name'],
            'enrollment' => ['subjectId', 'studentId'],
            default => throw new InvalidArgumentException('Unsupported curriculum kind.'),
        };

        if (array_keys($input) !== $fields) {
            throw new InvalidArgumentException('Unexpected curriculum fields.');
        }
        foreach ($input as $key => $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException('Invalid curriculum field type.');
            }
            if ($key === 'name') {
                $value = trim($value);
                if (mb_strlen($value, 'UTF-8') < 1 || mb_strlen($value, 'UTF-8') > 80
                    || preg_match('/^[\p{L}\p{N} .,()_-]+$/uD', $value) !== 1) {
                    throw new InvalidArgumentException('Invalid academic title.');
                }
            } elseif (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $value) !== 1) {
                throw new InvalidArgumentException('Invalid UUID reference.');
            }
            $input[$key] = $value;
        }

        return $this->repository->create($actorId, $familyId, $kind, $input);
    }
}
