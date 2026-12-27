import React from 'react';
import {
  answerExercise, getStudentPractice, MAX_ANSWER, requestExercise, type Exercise, type PracticeTopic,
} from './exercises';

/** SPEC-029: practise validated topics and read formative, explained feedback (never a grade). */
export function StudentExercises({ onChange }: { onChange?: () => void }) {
  const [topics, setTopics] = React.useState<PracticeTopic[]>([]);
  const [exercises, setExercises] = React.useState<Exercise[]>([]);
  const [topicId, setTopicId] = React.useState('');
  const [drafts, setDrafts] = React.useState<Record<string, string>>({});
  const [busy, setBusy] = React.useState(false);
  const [error, setError] = React.useState('');

  const reload = React.useCallback(async () => {
    const practice = await getStudentPractice();
    setTopics(practice.topics);
    setExercises(practice.exercises);
  }, []);

  React.useEffect(() => {
    reload().catch(cause => setError(cause instanceof Error ? cause.message : 'No se pudieron cargar tus ejercicios.'));
  }, [reload]);

  const [focusId, setFocusId] = React.useState('');
  React.useLayoutEffect(() => {
    if (focusId && !busy) {
      document.getElementById(focusId)?.focus();
      setFocusId('');
    }
  }, [focusId, busy]);

  async function run(action: () => Promise<string>) {
    if (busy) return;
    setBusy(true);
    setError('');
    try {
      const target = await action();
      await reload();
      setFocusId(target);
      onChange?.();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se ha podido completar la acción.');
    } finally {
      setBusy(false);
    }
  }

  return <section aria-labelledby="student-exercises-heading">
    <h2 id="student-exercises-heading">Practicar</h2>
    <p>Solo aparecen los temas que tu tutor ha marcado como impartidos y validados. La corrección te explica qué mejorar; no es una nota.</p>
    {error && <p role="alert" className="error-message">{error}</p>}
    <form onSubmit={event => { event.preventDefault(); void run(async () => `answer-${await requestExercise(topicId)}`); }}>
      <label htmlFor="practice-topic">Tema para practicar</label>
      <select id="practice-topic" value={topicId} required disabled={busy} onChange={event => setTopicId(event.target.value)}>
        <option value="">Selecciona un tema</option>
        {topics.map(topic => <option key={topic.id} value={topic.id}>{topic.subjectName} · {topic.name}</option>)}
      </select>
      <button className="button primary" type="submit" disabled={busy || !topicId}>Pedir ejercicio</button>
    </form>
    {topics.length === 0 && <p>Todavía no hay temas validados para practicar.</p>}
    {exercises.map(exercise => <article className="activity" key={exercise.id} aria-label={`Ejercicio de ${exercise.topicName}`}>
      <div className="activity-details">
        <b>{exercise.topicName}</b>
        <span>{exercise.prompt}</span>
        <span>Pista: {exercise.hint}</span>
        {exercise.status === 'proposed' && <form onSubmit={event => {
          event.preventDefault();
          void run(async () => {
            await answerExercise(exercise.id, drafts[exercise.id] ?? '');
            return `feedback-${exercise.id}`;
          });
        }}>
          <label htmlFor={`answer-${exercise.id}`}>Tu respuesta</label>
          <textarea id={`answer-${exercise.id}`} maxLength={MAX_ANSWER} required disabled={busy} rows={4}
            value={drafts[exercise.id] ?? ''}
            onChange={event => setDrafts(current => ({ ...current, [exercise.id]: event.target.value }))}/>
          <button className="button primary" type="submit" disabled={busy}>Enviar respuesta</button>
        </form>}
        {exercise.status === 'voided' && <span>Ejercicio anulado: el tema ya no está validado o ha cambiado. Pide uno nuevo cuando vuelva a estar disponible.</span>}
        {exercise.feedback && <>
          <span>Tu respuesta: {exercise.answer}</span>
          <h3 id={`feedback-${exercise.id}`} tabIndex={-1}>Corrección formativa</h3>
          <ul aria-label="Criterios de la corrección">
            {exercise.feedback.criteria.map(item => <li key={item.criterion}>
              {item.met ? '✔ Conseguido' : '✎ Por mejorar'}: {item.explanation}
            </li>)}
          </ul>
          <span>{exercise.feedback.nextStep}</span>
        </>}
        {/* SPEC-030: the newest review of your tutor replaces or confirms the automatic correction. */}
        {exercise.review && <span role="note" aria-label="Revisión del tutor">
          {exercise.review.decision === 'confirmed'
            ? 'Tu tutor ha revisado y confirmado esta corrección.'
            : 'Tu tutor ha anulado esta corrección automática.'}
          {exercise.review.comment && ` Comentario del tutor: ${exercise.review.comment}`}
        </span>}
      </div>
    </article>)}
  </section>;
}
