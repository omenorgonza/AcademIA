<?php
declare(strict_types=1);
namespace AcademIA\Curriculum;
use InvalidArgumentException;
final class EvaluableMaterialSelector
{
    /**
     * @param list<Topic> $topics
     * @param list<StudyMaterial> $materials
     * @param list<string> $explicitIds
     * @return list<StudyMaterial>
     */
    public function select(string $subjectId, bool $cumulative, array $topics, array $materials, array $explicitIds=[]): array
    {
        $eligible=[]; $seen=[];
        foreach ($topics as $topic) {
            if (isset($seen[$topic->id])) { throw new InvalidArgumentException('Duplicate topic.'); }
            $seen[$topic->id]=true;
            if ($topic->subjectId !== $subjectId || $topic->status === TeachingStatus::NotTaught) { continue; }
            if ($cumulative ? $topic->cumulative : in_array($topic->id, $explicitIds, true)) {
                $eligible[$topic->id]=true;
            }
        }
        $result=[]; $seen=[];
        foreach ($materials as $material) {
            if (isset($seen[$material->id])) { throw new InvalidArgumentException('Duplicate material.'); }
            $seen[$material->id]=true;
            if ($material->status === MaterialStatus::Validated && isset($eligible[$material->topicId])) {
                $result[]=$material;
            }
        }
        return $result;
    }
}
