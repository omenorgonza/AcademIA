<?php

declare(strict_types=1);

namespace AcademIA\Tests\Curriculum;

use AcademIA\Curriculum\MaterialReview;
use AcademIA\Curriculum\MaterialReviewPolicy;
use AcademIA\Curriculum\MaterialStatus;
use AcademIA\Curriculum\StudyMaterial;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MaterialReviewPolicyTest extends TestCase
{
    public function testPendingMaterialCanBeApprovedWithoutMutatingOriginal(): void
    {
        $material = new StudyMaterial('notes1', 'algebra', MaterialStatus::Pending);
        $review = new MaterialReview('notes1', 'guardian1', MaterialStatus::Validated, hash('sha256', 'approved text'));

        $result = (new MaterialReviewPolicy())->review($material, $review);

        self::assertSame(MaterialStatus::Validated, $result->status);
        self::assertSame(MaterialStatus::Pending, $material->status);
    }

    public function testRejectedMaterialsCannotBeApprovedWithoutNewReviewCycle(): void
    {
        $this->expectException(DomainException::class);
        (new MaterialReviewPolicy())->review(
            new StudyMaterial('notes1', 'algebra', MaterialStatus::Rejected),
            new MaterialReview('notes1', 'guardian1', MaterialStatus::Validated, hash('sha256', 'text')),
        );
    }

    public function testReviewMustMatchMaterial(): void
    {
        $this->expectException(DomainException::class);
        (new MaterialReviewPolicy())->review(
            new StudyMaterial('notes1', 'algebra', MaterialStatus::Pending),
            new MaterialReview('notes2', 'guardian1', MaterialStatus::Validated, hash('sha256', 'text')),
        );
    }

    public function testReviewRequiresContentHash(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new MaterialReview('notes1', 'guardian1', MaterialStatus::Validated, 'invalid');
    }

    public function testPendingCannotBeFinalDecision(): void
    {
        $this->expectException(DomainException::class);
        new MaterialReview('notes1', 'guardian1', MaterialStatus::Pending, hash('sha256', 'text'));
    }
}
