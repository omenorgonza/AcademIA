<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

interface TutorProvider
{
    /** @return array{explanation:string,exercise:string,hint:string,model:string} */
    public function explain(string $topic, string $level): array;
}
