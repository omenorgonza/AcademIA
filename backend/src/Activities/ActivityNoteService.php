<?php

declare(strict_types=1);

namespace AcademIA\Activities;

use AcademIA\Privacy\AcademicNoteRepository;
use InvalidArgumentException;

/** SPEC-027: guardian-only note (grade or comment) per activity, encrypted at rest by the repository. */
final readonly class ActivityNoteService
{
    public const MAX_LENGTH = 500;

    public function __construct(private AcademicNoteRepository $notes)
    {
    }

    /** @param array<string,mixed> $data Exactly {"note": "..."}. False when inaccessible. */
    public function save(string $actorId, string $familyId, string $activityId, array $data): bool
    {
        if (array_keys($data) !== ['note'] || !is_string($data['note']) || !mb_check_encoding($data['note'], 'UTF-8')) {
            throw new InvalidArgumentException('Invalid note.');
        }
        $note = trim($data['note']);
        // Line breaks are allowed; other control characters are not.
        if ($note === '' || mb_strlen($note, 'UTF-8') > self::MAX_LENGTH
            || preg_match('/[\x00-\x09\x0B-\x1F\x7F]/', $note) === 1) {
            throw new InvalidArgumentException('Invalid note.');
        }

        return $this->notes->save($actorId, $familyId, $activityId, $note);
    }

    /** Null when the activity is inaccessible or has no note. */
    public function read(string $actorId, string $familyId, string $activityId): ?string
    {
        return $this->notes->read($actorId, $familyId, $activityId);
    }
}
