<?php

declare(strict_types=1);

namespace AcademIA\Progress;

/**
 * Pure aggregation of a student's progress. Never a grade: only counts of criteria met.
 * A correction the guardian overrode no longer counts towards the criteria.
 */
final class ProgressAggregator
{
    public const MAX_WEEKS = 8;

    /**
     * @param list<array{topicId:string,topicName:string,subjectName:string,status:string,answeredOn:?string,
     *     criteria:list<bool>,review:?string}> $exercises
     * @param list<array{kind:string,status:string,hasNote:bool}> $activities
     * @return array<string,mixed>
     */
    public static function summarize(array $exercises, array $activities, bool $withNotes): array
    {
        $totals = ['proposed' => 0, 'answered' => 0, 'voided' => 0] + self::counters();
        $topics = [];
        $weeks = [];
        foreach ($exercises as $exercise) {
            $totals[$exercise['status']]++;
            $key = $exercise['topicId'];
            $topics[$key] ??= ['topicId' => $key, 'topicName' => $exercise['topicName'],
                'subjectName' => $exercise['subjectName'], 'answered' => 0] + self::counters();
            if ($exercise['status'] !== 'answered' || $exercise['answeredOn'] === null) {
                continue;
            }
            $topics[$key]['answered']++;
            $week = self::weekStart($exercise['answeredOn']);
            $weeks[$week] ??= ['weekStart' => $week, 'answered' => 0] + self::counters();
            $weeks[$week]['answered']++;
            self::count($totals, $exercise);
            self::count($topics[$key], $exercise);
            self::count($weeks[$week], $exercise);
        }

        usort($topics, static fn (array $a, array $b): int =>
            [$a['subjectName'], $a['topicName'], $a['topicId']] <=> [$b['subjectName'], $b['topicName'], $b['topicId']]);
        ksort($weeks);

        return [
            'exercises' => $totals,
            'topics' => $topics,
            'weeks' => array_slice(array_values($weeks), -self::MAX_WEEKS),
            'activities' => self::activities($activities, $withNotes),
        ];
    }

    /** @return array{reviewed:int,overridden:int,criteriaMet:int,criteriaTotal:int} */
    private static function counters(): array
    {
        return ['reviewed' => 0, 'overridden' => 0, 'criteriaMet' => 0, 'criteriaTotal' => 0];
    }

    /** @param array<string,mixed> $bucket @param array<string,mixed> $exercise */
    private static function count(array &$bucket, array $exercise): void
    {
        if ($exercise['review'] !== null) {
            $bucket['reviewed']++;
        }
        if ($exercise['review'] === 'overridden') {
            $bucket['overridden']++;

            return;
        }
        $bucket['criteriaMet'] += count(array_filter($exercise['criteria']));
        $bucket['criteriaTotal'] += count($exercise['criteria']);
    }

    /** ISO week (Monday) of a YYYY-MM-DD date in UTC. */
    private static function weekStart(string $date): string
    {
        $day = new \DateTimeImmutable($date, new \DateTimeZone('UTC'));

        return $day->modify('-' . ((int) $day->format('N') - 1) . ' days')->format('Y-m-d');
    }

    /** @param list<array{kind:string,status:string,hasNote:bool}> $activities @return array<string,mixed> */
    private static function activities(array $activities, bool $withNotes): array
    {
        $summary = ['assignments' => ['completed' => 0, 'total' => 0], 'exams' => ['completed' => 0, 'total' => 0]];
        $noted = 0;
        foreach ($activities as $activity) {
            $kind = $activity['kind'] === 'exam' ? 'exams' : 'assignments';
            $summary[$kind]['total']++;
            $summary[$kind]['completed'] += $activity['status'] === 'completed' ? 1 : 0;
            $noted += $activity['hasNote'] ? 1 : 0;
        }

        // Guardian notes (SPEC-027) stay private: the student does not even see how many exist.
        return $withNotes ? $summary + ['withNote' => $noted] : $summary;
    }
}
