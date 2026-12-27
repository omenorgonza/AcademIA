<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

use InvalidArgumentException;

final readonly class CurriculumService
{
    private const EDITABLE = ['course', 'subject', 'topic'];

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
                $value = self::title($value);
            } elseif (!self::uuid($value)) {
                throw new InvalidArgumentException('Invalid UUID reference.');
            }
            $input[$key] = $value;
        }

        return $this->repository->create($actorId, $familyId, $kind, $input);
    }

    /** Exactly one change: {"name"}, {"archived"} or, for topics only, {"validated"} (SPEC-029). @param array<string,mixed> $input */
    public function update(string $actorId, string $familyId, string $kind, string $id, array $input): ?bool
    {
        self::target($kind, $id);
        if (array_keys($input) === ['name'] && is_string($input['name'])) {
            $change = ['name' => self::title($input['name'])];
        } elseif (array_keys($input) === ['archived'] && is_bool($input['archived'])) {
            $change = ['archived' => $input['archived']];
        } elseif ($kind === 'topic' && array_keys($input) === ['validated'] && is_bool($input['validated'])) {
            $change = ['validated' => $input['validated']];
        } else {
            throw new InvalidArgumentException('Unexpected curriculum change.');
        }

        return $this->repository->update($actorId, $familyId, $kind, $id, $change);
    }

    /** @throws CurriculumHasDependencies */
    public function delete(string $actorId, string $familyId, string $kind, string $id): ?bool
    {
        self::target($kind, $id);

        return $this->repository->delete($actorId, $familyId, $kind, $id);
    }

    private static function target(string $kind, string $id): void
    {
        if (!in_array($kind, self::EDITABLE, true) || !self::uuid($id)) {
            throw new InvalidArgumentException('Unsupported curriculum target.');
        }
    }

    private static function title(string $value): string
    {
        $value = trim($value);
        if (mb_strlen($value, 'UTF-8') < 1 || mb_strlen($value, 'UTF-8') > 80
            || preg_match('/^[\p{L}\p{N} .,()_-]+$/uD', $value) !== 1) {
            throw new InvalidArgumentException('Invalid academic title.');
        }

        return $value;
    }

    private static function uuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $value) === 1;
    }
}
