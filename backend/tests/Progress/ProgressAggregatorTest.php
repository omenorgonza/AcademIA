<?php

declare(strict_types=1);

namespace AcademIA\Tests\Progress;

use AcademIA\Progress\ProgressAggregator;
use PHPUnit\Framework\TestCase;

/** SPEC-030: aggregation over synthetic facts only. */
final class ProgressAggregatorTest extends TestCase
{
    private const FRACTIONS = '00000000-0000-4000-8030-000000000051';
    private const VERBS = '00000000-0000-4000-8030-000000000052';

    public function testCountsCriteriaPerTopicAndWeekAndSkipsOverriddenCorrections(): void
    {
        $summary = ProgressAggregator::summarize([
            self::fact(self::FRACTIONS, 'Fracciones', 'Matemáticas', '2027-03-01', [true, false, true]),
            self::fact(self::FRACTIONS, 'Fracciones', 'Matemáticas', '2027-03-07', [true, true, true], 'confirmed'),
            // Overridden by the guardian: counted as reviewed, its automatic criteria no longer count.
            self::fact(self::FRACTIONS, 'Fracciones', 'Matemáticas', '2027-03-08', [false, false, false], 'overridden'),
            self::fact(self::VERBS, 'Verbos', 'Lengua', '2027-03-10', [true, false, false]),
            self::fact(self::VERBS, 'Verbos', 'Lengua', null, [], null, 'proposed'),
            self::fact(self::VERBS, 'Verbos', 'Lengua', null, [], null, 'voided'),
        ], [], false);

        self::assertSame(['proposed' => 1, 'answered' => 4, 'voided' => 1, 'reviewed' => 2, 'overridden' => 1,
            'criteriaMet' => 6, 'criteriaTotal' => 9], $summary['exercises']);
        // Sorted by subject and topic name.
        self::assertSame(['Verbos', 'Fracciones'], array_column($summary['topics'], 'topicName'));
        self::assertSame(['topicId' => self::FRACTIONS, 'topicName' => 'Fracciones', 'subjectName' => 'Matemáticas',
            'answered' => 3, 'reviewed' => 2, 'overridden' => 1, 'criteriaMet' => 5, 'criteriaTotal' => 6], $summary['topics'][1]);
        self::assertSame(1, $summary['topics'][0]['answered']);

        // ISO weeks start on Monday: 2027-03-01 and 2027-03-07 share a week; 08 and 10 are the next one.
        self::assertSame([
            ['weekStart' => '2027-03-01', 'answered' => 2, 'reviewed' => 1, 'overridden' => 0, 'criteriaMet' => 5, 'criteriaTotal' => 6],
            ['weekStart' => '2027-03-08', 'answered' => 2, 'reviewed' => 1, 'overridden' => 1, 'criteriaMet' => 1, 'criteriaTotal' => 3],
        ], $summary['weeks']);
    }

    public function testKeepsOnlyTheMostRecentWeeks(): void
    {
        $facts = [];
        for ($week = 0; $week < ProgressAggregator::MAX_WEEKS + 3; $week++) {
            $facts[] = self::fact(self::FRACTIONS, 'Fracciones', 'Matemáticas',
                (new \DateTimeImmutable('2027-01-04'))->modify("+$week weeks")->format('Y-m-d'), [true]);
        }
        $weeks = ProgressAggregator::summarize($facts, [], false)['weeks'];

        self::assertCount(ProgressAggregator::MAX_WEEKS, $weeks);
        self::assertSame('2027-01-25', $weeks[0]['weekStart']);
        self::assertSame(ProgressAggregator::MAX_WEEKS + 3, ProgressAggregator::summarize($facts, [], false)['exercises']['answered']);
    }

    public function testActivitiesHideGuardianNotesFromTheStudent(): void
    {
        $activities = [
            ['kind' => 'assignment', 'status' => 'completed', 'hasNote' => false],
            ['kind' => 'assignment', 'status' => 'pending', 'hasNote' => false],
            ['kind' => 'exam', 'status' => 'completed', 'hasNote' => true],
        ];
        $expected = ['assignments' => ['completed' => 1, 'total' => 2], 'exams' => ['completed' => 1, 'total' => 1]];

        self::assertSame($expected, ProgressAggregator::summarize([], $activities, false)['activities']);
        self::assertSame($expected + ['withNote' => 1], ProgressAggregator::summarize([], $activities, true)['activities']);
    }

    public function testEmptyHistoryHasZeroCounters(): void
    {
        $summary = ProgressAggregator::summarize([], [], false);

        self::assertSame(0, array_sum($summary['exercises']));
        self::assertSame([[], []], [$summary['topics'], $summary['weeks']]);
    }

    /** @param list<bool> $criteria @return array<string,mixed> */
    private static function fact(
        string $topic, string $topicName, string $subject, ?string $answeredOn, array $criteria,
        ?string $review = null, string $status = 'answered',
    ): array {
        return ['topicId' => $topic, 'topicName' => $topicName, 'subjectName' => $subject, 'status' => $status,
            'answeredOn' => $answeredOn, 'criteria' => $criteria, 'review' => $review];
    }
}
