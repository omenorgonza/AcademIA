<?php

declare(strict_types=1);

namespace AcademIA\Planning;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Deterministic, read-only proposal for synthetic study activities.
 * Durations are estimates; a guardian must review the resulting plan.
 */
final readonly class WeeklyPlanner
{
    /**
     * @param list<array<string, mixed>> $activities Rows from ActivityRepository.
     * @return array{weekStart:string,dailyBudgetMinutes:int,days:list<array{date:string,minutesUsed:int,items:list<array<string,mixed>>}>,unscheduled:list<array<string,mixed>>}
     */
    public function plan(array $activities, string $weekStart, int $dailyBudgetMinutes): array
    {
        $monday = DateTimeImmutable::createFromFormat('!Y-m-d', $weekStart);
        if ($monday === false || $monday->format('Y-m-d') !== $weekStart
            || (int) $monday->format('N') !== 1
            || $weekStart < '2020-01-01' || $weekStart > '2100-12-31'
            || $dailyBudgetMinutes < 15 || $dailyBudgetMinutes > 180) {
            throw new InvalidArgumentException('Invalid week or daily budget.');
        }

        $days = [];
        for ($i = 0; $i < 7; ++$i) {
            $days[] = [
                'date' => $monday->modify("+{$i} days")->format('Y-m-d'),
                'minutesUsed' => 0,
                'items' => [],
            ];
        }

        $pending = [];
        $seen = [];
        foreach ($activities as $activity) {
            if (($activity['status'] ?? null) !== 'pending') {
                continue;
            }
            $id = $activity['id'] ?? null;
            $kind = $activity['kind'] ?? null;
            $dueDate = $activity['dueDate'] ?? null;
            if (!is_string($id) || $id === '' || isset($seen[$id])
                || !in_array($kind, ['assignment', 'exam'], true)
                || !is_string($dueDate)
                || !self::isDate($dueDate)) {
                throw new InvalidArgumentException('Invalid or duplicate activity.');
            }
            $seen[$id] = true;
            $pending[] = [
                'id' => $id,
                'title' => (string) ($activity['title'] ?? ''),
                'kind' => $kind,
                'dueDate' => $dueDate,
                'estimatedMinutes' => $kind === 'exam' ? 45 : 30,
            ];
        }

        // Earliest deadlines first; exam preparation wins only on equal due dates.
        usort($pending, static fn (array $a, array $b): int =>
            ($a['dueDate'] <=> $b['dueDate'])
            ?: (($a['kind'] === 'exam' ? 0 : 1) <=> ($b['kind'] === 'exam' ? 0 : 1))
            ?: ($a['id'] <=> $b['id'])
        );

        $unscheduled = [];
        foreach ($pending as $item) {
            $assigned = false;
            foreach ($days as &$day) {
                if ($day['date'] > $item['dueDate']) {
                    break;
                }
                if ($day['minutesUsed'] + $item['estimatedMinutes'] <= $dailyBudgetMinutes) {
                    $day['items'][] = $item;
                    $day['minutesUsed'] += $item['estimatedMinutes'];
                    $assigned = true;
                    break;
                }
            }
            unset($day);
            if (!$assigned) {
                $unscheduled[] = $item + ['reason' => $item['dueDate'] < $weekStart
                    ? 'overdue' : 'insufficient_capacity_before_deadline'];
            }
        }

        return [
            'weekStart' => $weekStart,
            'dailyBudgetMinutes' => $dailyBudgetMinutes,
            'days' => $days,
            'unscheduled' => $unscheduled,
        ];
    }

    private static function isDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
