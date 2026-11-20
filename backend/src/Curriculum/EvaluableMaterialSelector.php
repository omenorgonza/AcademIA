<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

use InvalidArgumentException;

/**
 * Chooses approved source materials for assessment.
 * A topic still in progress is excluded until fine-grained approved coverage exists.
 */
final class EvaluableMaterialSelector
{
    /**
     * @param list<Topic> $topics
     * @param list<StudyMaterial> $materials
     * @param list<string> $explicitIds
     * @return list<StudyMaterial>
     */
    public function select(
        string $subjectId,
        bool $cumulative,
        array $topics,
        array $materials,
        array $explicitIds = [],
    ): array {
        if (trim($subjectId) === '') {
            throw new InvalidArgumentException('Subject is required.');
        }

        foreach ($explicitIds as $id) {
            if (!is_string($id) || trim($id) === '') {
                throw new InvalidArgumentException('Topic ids must be non-empty strings.');
            }
        }

        $eligible = [];
        $seenTopics = [];

        foreach ($topics as $topic) {
            if (isset($seenTopics[$topic->id])) {
                throw new InvalidArgumentException('Duplicate topic.');
            }

            $seenTopics[$topic->id] = true;

            // Fail closed: partially taught topics have no validated concept/page scope yet.
            if ($topic->subjectId !== $subjectId || $topic->status !== TeachingStatus::Completed) {
                continue;
            }

            if ($cumulative ? $topic->cumulative : in_array($topic->id, $explicitIds, true)) {
                $eligible[$topic->id] = true;
            }
        }

        $result = [];
        $seenMaterials = [];

        foreach ($materials as $material) {
            if (isset($seenMaterials[$material->id])) {
                throw new InvalidArgumentException('Duplicate material.');
            }

            $seenMaterials[$material->id] = true;

            if ($material->status === MaterialStatus::Validated && isset($eligible[$material->topicId])) {
                $result[] = $material;
            }
        }

        return $result;
    }
}
