<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

use DomainException;

/** Does not perform authentication; callers must verify guardian/family authorization. */
final class MaterialReviewPolicy
{
    public function review(StudyMaterial $material, MaterialReview $review): StudyMaterial
    {
        if ($material->id !== $review->materialId) {
            throw new DomainException('Review belongs to another material.');
        }

        if ($material->status !== MaterialStatus::Pending) {
            throw new DomainException('Only pending materials can be reviewed.');
        }

        return new StudyMaterial($material->id, $material->topicId, $review->decision);
    }
}
