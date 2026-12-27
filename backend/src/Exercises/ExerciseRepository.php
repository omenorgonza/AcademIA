<?php

declare(strict_types=1);

namespace AcademIA\Exercises;

/**
 * Student methods derive family and student from the account. NULL means forbidden or absent.
 * Answers and feedback are encrypted at rest and decrypted only for the student or a guardian.
 */
interface ExerciseRepository
{
    /** @return list<array{id:string,name:string,subjectName:string}>|null taught, validated and active topics */
    public function practiceTopics(string $studentUserId): ?array;

    /** @return array{name:string}|null */
    public function practiceTopic(string $studentUserId, string $topicId): ?array;

    /** @param array{prompt:string,hint:string,model:string} $proposal @return string|null new exercise id */
    public function saveProposal(string $studentUserId, string $topicId, array $proposal): ?string;

    /** @return array{topicName:string,prompt:string}|null own exercise that is still unanswered */
    public function pendingExercise(string $studentUserId, string $exerciseId): ?array;

    /** @param array<string,mixed> $feedback @return bool|null null when not own or already answered */
    public function saveAnswer(string $studentUserId, string $exerciseId, string $answer, array $feedback): ?bool;

    /** @return list<array<string,mixed>>|null */
    public function listForStudent(string $studentUserId): ?array;

    /** @return list<array<string,mixed>>|null only an active guardian of the family of a demo student */
    public function listForGuardian(string $actorId, string $familyId, string $studentId): ?array;
}
