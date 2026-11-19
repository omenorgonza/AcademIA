<?php
declare(strict_types=1);
namespace AcademIA\Curriculum;
enum TeachingStatus: string { case NotTaught='not_taught'; case InProgress='in_progress'; case Completed='completed'; }
final readonly class Topic
{
    public function __construct(
        public string $id,
        public string $subjectId,
        public TeachingStatus $status,
        public bool $cumulative = false,
    ) {}
}
