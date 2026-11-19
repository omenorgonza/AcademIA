<?php
declare(strict_types=1);
namespace AcademIA\Curriculum;
enum MaterialStatus: string { case Pending='pending'; case Validated='validated'; case Rejected='rejected'; }
final readonly class StudyMaterial
{
    public function __construct(
        public string $id,
        public string $topicId,
        public MaterialStatus $status,
    ) {}
}
