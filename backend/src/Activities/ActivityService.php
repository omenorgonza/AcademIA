<?php

declare(strict_types=1);

namespace AcademIA\Activities;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class ActivityService
{
    public function __construct(private ActivityRepository $repository)
    {
    }

    public function list(string $actorId, string $familyId): ?array
    {
        return $this->repository->listForGuardian($actorId, $familyId);
    }

    /** @param array<string,mixed> $data */
    public function create(string $actorId, string $familyId, array $data): ?string
    {
        // SPEC-026: optional trailing topicId (UUID or null); older clients omit it.
        $fields = ['subjectId', 'studentId', 'kind', 'title', 'dueDate'];
        if (array_keys($data) !== $fields && array_keys($data) !== [...$fields, 'topicId']) {
            throw new InvalidArgumentException('Unexpected activity fields.');
        }
        $data['topicId'] ??= null;

        foreach (['subjectId', 'studentId', 'topicId'] as $key) {
            if (($key !== 'topicId' || $data[$key] !== null)
                && (!is_string($data[$key]) || !$this->uuid($data[$key]))) {
                throw new InvalidArgumentException('Invalid reference.');
            }
        }

        if (!is_string($data['kind']) || !in_array($data['kind'], ['assignment', 'exam'], true)) {
            throw new InvalidArgumentException('Invalid activity kind.');
        }

        $data['title'] = self::title($data['title']);
        $data['dueDate'] = self::dueDate($data['dueDate']);

        return $this->repository->create($actorId, $familyId, $data);
    }

    /** @param array<string,mixed> $data */
    public function changeStatus(string $actorId, string $familyId, string $activityId, array $data): ?bool
    {
        if (!$this->uuid($activityId) || array_keys($data) !== ['status']
            || !is_string($data['status']) || !in_array($data['status'], ['pending', 'completed'], true)) {
            throw new InvalidArgumentException('Invalid status update.');
        }

        return $this->repository->changeStatus($actorId, $familyId, $activityId, $data['status']);
    }

    /** SPEC-027: only title and due date change. @param array<string,mixed> $data */
    public function edit(string $actorId, string $familyId, string $activityId, array $data): ?bool
    {
        if (!$this->uuid($activityId) || $data === [] || array_diff(array_keys($data), ['title', 'dueDate']) !== []) {
            throw new InvalidArgumentException('Invalid activity edit.');
        }
        $changes = [];
        if (array_key_exists('title', $data)) {
            $changes['title'] = self::title($data['title']);
        }
        if (array_key_exists('dueDate', $data)) {
            $changes['dueDate'] = self::dueDate($data['dueDate']);
        }

        return $this->repository->update($actorId, $familyId, $activityId, $changes);
    }

    public function delete(string $actorId, string $familyId, string $activityId): ?bool
    {
        if (!$this->uuid($activityId)) {
            throw new InvalidArgumentException('Invalid activity.');
        }

        return $this->repository->delete($actorId, $familyId, $activityId);
    }

    private static function title(mixed $title): string
    {
        if (!is_string($title)) {
            throw new InvalidArgumentException('Invalid activity title.');
        }
        $title = trim($title);
        if (mb_strlen($title, 'UTF-8') < 1 || mb_strlen($title, 'UTF-8') > 100
            || preg_match('/^[\p{L}\p{N} .,()_\-:]+$/uD', $title) !== 1) {
            throw new InvalidArgumentException('Invalid activity title.');
        }

        return $title;
    }

    private static function dueDate(mixed $dueDate): string
    {
        if (!is_string($dueDate)
            || preg_match('/^(?:20[2-9][0-9]|2100)-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/D', $dueDate) !== 1) {
            throw new InvalidArgumentException('Invalid due date.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDate);
        if (!$date || $date->format('Y-m-d') !== $dueDate || $dueDate > '2100-12-31') {
            throw new InvalidArgumentException('Invalid calendar date.');
        }

        return $dueDate;
    }

    private function uuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $value) === 1;
    }
}
