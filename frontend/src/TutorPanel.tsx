import React from 'react';
import {tutorExplain, type Topic, type Level, type TutorAnswer} from './tutor';

export function TutorPanel({familyId}: {familyId: string}) {
  const [topic, setTopic] = React.useState<Topic>('fractions');
  const [level, setLevel] = React.useState<Level>('primary');
  const [answer, setAnswer] = React.useState<TutorAnswer | null>(null);
  const [busy, setBusy] = React.useState(false);
  const [error, setError] = React.useState('');
  React.useEffect(() => {setAnswer(null); setError('');}, [familyId]);
  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true); setError(''); setAnswer(null);
    try {setAnswer(await tutorExplain(familyId, topic, level));}
    catch (reason) {setError(reason instanceof Error ? reason.message : 'Error educativo.');}
    finally {setBusy(false);}
  }
  return <section aria-labelledby="tutor-heading">
    <h3 id="tutor-heading">Tutor educativo · simulador local</h3>
    <p>Ejemplos fijos sin modelo generativo ni servicios externos. No introduzcas información de menores.</p>
    <form onSubmit={event => {void submit(event);}}>
      <label htmlFor="tutor-topic">Tema</label>
      <select id="tutor-topic" value={topic} disabled={busy}
        onChange={event => {setTopic(event.target.value as Topic); setAnswer(null);}}>
        <option value="fractions">Fracciones</option><option value="equations">Ecuaciones</option>
        <option value="reading">Comprensión lectora</option>
      </select>
      <label htmlFor="tutor-level">Nivel orientativo</label>
      <select id="tutor-level" value={level} disabled={busy}
        onChange={event => {setLevel(event.target.value as Level); setAnswer(null);}}>
        <option value="primary">Primaria</option><option value="secondary">Secundaria</option>
      </select>
      <button className="button primary" type="submit" disabled={busy}>Ver ejemplo educativo</button>
    </form>
    {error && <p className="error-message" role="alert">{error}</p>}
    {answer && <article className="activity">
      <div className="activity-details">
        <b>Explicación</b><span>{answer.explanation}</span>
        <b>Ejercicio</b><span>{answer.exercise}</span>
        <b>Pista</b><span>{answer.hint}</span>
        <small>Origen: {answer.model} · Revisión humana necesaria</small>
      </div>
    </article>}
  </section>;
}
