<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

/** Deletion refused: subjects, topics, enrollments or activities still depend on the entry. */
final class CurriculumHasDependencies extends \DomainException
{
}
