import React from 'react';
import type { ProgressSummary } from './progress';

const criteria = (met: number, total: number) => total === 0 ? 'sin criterios' : `${met} de ${total} criterios`;

/** SPEC-030: same summary for the student and the guardian; counts of criteria, never a grade. */
export function ProgressSummaryView({ summary, label }: { summary: ProgressSummary; label: string }) {
  const { exercises, activities } = summary;
  return <div className="activity-details" role="group" aria-label={label}>
    <span>Ejercicios respondidos: {exercises.answered} · pendientes: {exercises.proposed} · anulados: {exercises.voided}</span>
    <span>Criterios conseguidos: {criteria(exercises.criteriaMet, exercises.criteriaTotal)}</span>
    <span>Correcciones revisadas por el tutor: {exercises.reviewed} · anuladas por el tutor: {exercises.overridden}</span>
    <span>Deberes hechos: {activities.assignments.completed} de {activities.assignments.total} ·
      exámenes realizados: {activities.exams.completed} de {activities.exams.total}</span>
    {activities.withNote !== undefined && <span>Actividades con nota del tutor: {activities.withNote}</span>}
    {summary.topics.length > 0 && <ul aria-label="Progreso por tema">
      {summary.topics.map(topic => <li key={topic.topicId}>
        {topic.subjectName} · {topic.topicName}: {topic.answered} respondidos, {criteria(topic.criteriaMet, topic.criteriaTotal)}
        {topic.reviewed > 0 && `, ${topic.reviewed} revisados`}
      </li>)}
    </ul>}
    {summary.weeks.length > 0 && <ul aria-label="Evolución semanal">
      {summary.weeks.map(week => <li key={week.weekStart}>
        Semana del {week.weekStart}: {week.answered} respondidos, {criteria(week.criteriaMet, week.criteriaTotal)}
      </li>)}
    </ul>}
  </div>;
}
