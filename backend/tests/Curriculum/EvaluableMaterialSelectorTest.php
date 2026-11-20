<?php
declare(strict_types=1);
namespace AcademIA\Tests\Curriculum;
use AcademIA\Curriculum\{EvaluableMaterialSelector,MaterialStatus,StudyMaterial,TeachingStatus,Topic};
use PHPUnit\Framework\TestCase;
final class EvaluableMaterialSelectorTest extends TestCase
{
    public function testSpecificExamOnlyUsesValidatedAndTaughtMaterial(): void
    {
        $result=(new EvaluableMaterialSelector())->select('math', false, [
            new Topic('a','math',TeachingStatus::Completed),
            new Topic('b','math',TeachingStatus::NotTaught),
            new Topic('c','italian',TeachingStatus::Completed),
        ],[
            new StudyMaterial('1','a',MaterialStatus::Validated),
            new StudyMaterial('2','a',MaterialStatus::Pending),
            new StudyMaterial('3','b',MaterialStatus::Validated),
            new StudyMaterial('4','c',MaterialStatus::Validated),
        ], ['a','b','c']);
        self::assertSame(['1'], array_map(static fn(StudyMaterial $m): string => $m->id,$result));
    }
    public function testInProgressTopicsAreExcludedUntilSpecificCoverageIsApproved(): void
    {
        $result = (new EvaluableMaterialSelector())->select('math', false, [
            new Topic('equations', 'math', TeachingStatus::InProgress),
        ], [
            new StudyMaterial('approved-notes', 'equations', MaterialStatus::Validated),
        ], ['equations']);

        self::assertSame([], $result);
    }

    public function testDuplicateMaterialIdentifiersAreRejected(): void
    {
        $this->expectException(\\InvalidArgumentException::class);

        (new EvaluableMaterialSelector())->select('math', false, [
            new Topic('equations', 'math', TeachingStatus::Completed),
        ], [
            new StudyMaterial('same', 'equations', MaterialStatus::Validated),
            new StudyMaterial('same', 'equations', MaterialStatus::Validated),
        ], ['equations']);
    }

    public function testCumulativeOnlyIncludesMarkedTopics(): void
    {
        $result=(new EvaluableMaterialSelector())->select('math', true, [
            new Topic('a','math',TeachingStatus::Completed,true),
            new Topic('b','math',TeachingStatus::Completed,false),
        ],[
            new StudyMaterial('1','a',MaterialStatus::Validated),
            new StudyMaterial('2','b',MaterialStatus::Validated),
        ]);
        self::assertSame(['1'], array_map(static fn(StudyMaterial $m): string => $m->id,$result));
    }
}
