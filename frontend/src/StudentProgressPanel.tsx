import React from 'react';
import {
  getGuardianExercises, MAX_REVIEW_COMMENT, reviewExercise, type GuardianExercise, type ReviewDecision,
} from './exercises';
import { getGuardianProgress, type ProgressSummary } from './progress';
import { ProgressSummaryView } from './ProgressSummaryView';

const decisionLabel = (decision: ReviewDecision) =>
  decision === 'confirmed' ? 'Corrección confirmada por el tutor' : 'Corrección anulada por el tutor';

type Props = { familyId: string; studentId: string; alias: string };

/** SPEC-030: the guardian follows a Demo N profile and confirms or overrides each automatic correction. */
export function StudentProgressPanel({ familyId, studentId, alias }: Props) {
  const [open, setOpen] = React.useState(false);
  const [summary, setSummary] = React.useState<ProgressSummary | null>(null);
  const [exercises, setExercises] = React.useState<GuardianExercise[]>([]);
  const [busy, setBusy] = React.useState(false);
  const [error, setError] = React.useState('');

  const reload = React.useCallback(async () => {
    const [progress, list] = await Promise.all([
      getGuardianProgress(familyId, studentId), getGuardianExercises(familyId, studentId)]);
    setSummary(progress);
    setExercises(list.filter(exercise => exercise.status === 'answered'));
  }, [familyId, studentId]);

  /** Runs an action and reloads both views; false when something failed (the message is shown). */
  async function run(action: () => Promise<unknown>): Promise<boolean> {
    if (busy) return false;
    setBusy(true);
    setError('');
    try {
      await action();
      await reload();
      return true;
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se ha podido completar la acción.');
      return false;
    } finally {
      setBusy(false);
    }
  }

  return <div className="activity-form">
    <button className="button secondary" type="button" aria-disabled={busy} aria-expanded={open}
      onClick={() => { if (busy) return; const next = !open; setOpen(next); if (next) void run(() => Promise.resolve()); }}>
      {open ? `Ocultar progreso de ${alias}` : `Ver progreso de ${alias}`}
    </button>
    {open && <section aria-label={`Progreso de ${alias}`}>
      {error && <p role="alert" className="error-message">{error}</p>}
      {summary && <ProgressSummaryView summary={summary} label={`Resumen de ${alias}`}/>}
      {summary && exercises.length === 0 && <p>Todavía no hay ejercicios respondidos que revisar.</p>}
      {exercises.map(exercise => <ReviewItem key={exercise.id} exercise={exercise} busy={busy}
        onReview={(decision, comment) => run(() => reviewExercise(familyId, studentId, exercise.id, decision, comment))}/>)}
    </section>}
  </div>;
}

type ItemProps = {
  exercise: GuardianExercise; busy: boolean;
  onReview: (decision: ReviewDecision, comment: string) => Promise<boolean>;
};

function ReviewItem({ exercise, busy, onReview }: ItemProps) {
  const [decision, setDecision] = React.useState<ReviewDecision>('confirmed');
  const [comment, setComment] = React.useState('');
  const id = exercise.id;

  return <article className="activity activity-managed" aria-label={`Revisión de ${exercise.topicName}`}>
    <span className="activity-details">
      <b>{exercise.topicName}</b>
      <span>{exercise.prompt}</span>
      <span>Respuesta del alumno: {exercise.answer}</span>
      <ul aria-label="Corrección automática">
        {exercise.feedback?.criteria.map(item => <li key={item.criterion}>
          {item.met ? '✔ Conseguido' : '✎ Por mejorar'}: {item.explanation}
        </li>)}
      </ul>
      <span role="status">{exercise.review ? decisionLabel(exercise.review.decision) : 'Sin revisar'}</span>
      {exercise.reviews.length > 0 && <ol aria-label="Historial de revisiones">
        {exercise.reviews.map((entry, index) => <li key={index}>
          {entry.reviewedAt} · {entry.reviewer ?? 'cuenta eliminada'} · {decisionLabel(entry.decision)}
          {entry.comment && ` · «${entry.comment}»`}
        </li>)}
      </ol>}
    </span>
    <form className="activity-form" onSubmit={event => {
      event.preventDefault();
      void onReview(decision, comment).then(saved => { if (saved) setComment(''); });
    }}>
      <label htmlFor={`review-decision-${id}`}>Decisión de la revisión</label>
      <select id={`review-decision-${id}`} value={decision} disabled={busy}
        onChange={event => setDecision(event.target.value as ReviewDecision)}>
        <option value="confirmed">Confirmar la corrección</option>
        <option value="overridden">Anular la corrección</option>
      </select>
      <label htmlFor={`review-comment-${id}`}>Comentario para el alumno (se guarda cifrado)</label>
      <textarea id={`review-comment-${id}`} rows={3} maxLength={MAX_REVIEW_COMMENT} disabled={busy}
        required={decision === 'overridden'} value={comment} onChange={event => setComment(event.target.value)}/>
      <button className="button primary" type="submit" disabled={busy}>Guardar revisión</button>
    </form>
  </article>;
}
