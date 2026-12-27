<?php

declare(strict_types=1);

namespace AcademIA\Exercises;

/** Replaceable tutor port. It proposes and explains; it never returns a grade or score. */
interface ExerciseProvider
{
    /** @return array{prompt:string,hint:string,model:string} */
    public function propose(string $topicName): array;

    /** @return array{criteria:list<array{criterion:string,met:bool,explanation:string}>,nextStep:string,model:string} */
    public function review(string $topicName, string $prompt, string $answer): array;
}
