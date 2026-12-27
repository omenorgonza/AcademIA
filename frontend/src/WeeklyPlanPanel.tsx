import React from 'react';
import type { DemoStudent } from './demo-students';
import { getWeeklyPlan, type WeeklyPlan } from './weekly-plan';

export function currentMonday(): string {
  const today = new Date();
  const monday = new Date(today.getFullYear(), today.getMonth(),
    today.getDate() - ((today.getDay() + 6) % 7));
  return [monday.getFullYear(), String(monday.getMonth() + 1).padStart(2, '0'),
    String(monday.getDate()).padStart(2, '0')].join('-');
}

export function WeeklyPlanPanel({familyId, students}: {familyId: string; students: DemoStudent[]}) {
  const [studentId, setStudentId] = React.useState('');
  const [weekStart, setWeekStart] = React.useState(currentMonday);
  const [minutes, setMinutes] = React.useState(60);
  const [plan, setPlan] = React.useState<WeeklyPlan | null>(null);
  const [error, setError] = React.useState('');
  const [busy, setBusy] = React.useState(false);
  async function generate(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true); setError(''); setPlan(null);
    try { setPlan(await getWeeklyPlan(familyId, studentId, weekStart, minutes)); }
    catch (reason) { setError(reason instanceof Error ? reason.message : 'Error de planificación.'); }
    finally { setBusy(false); }
  }
  return <section aria-labelledby="weekly-heading">
    <h3 id="weekly-heading">Planificación semanal (propuesta)</h3>
    <p>Solo perfiles ficticios. Estimaciones revisables; no se guardan cambios.</p>
    <form onSubmit={event => { void generate(event); }}>
      <label htmlFor="weekly-student">Perfil ficticio</label>
      <select id="weekly-student" required value={studentId} disabled={busy}
        onChange={event => { setStudentId(event.target.value); setPlan(null); }}>
        <option value="">Selecciona un perfil</option>
        {students.map(student => <option key={student.studentId} value={student.studentId}>{student.alias}</option>)}
      </select>
      <label htmlFor="weekly-start">Lunes de la semana</label>
      <input id="weekly-start" type="date" required min="2020-01-01" max="2100-12-31"
        value={weekStart} disabled={busy} onChange={event => { setWeekStart(event.target.value); setPlan(null); }}/>
      <label htmlFor="weekly-minutes">Minutos diarios disponibles</label>
      <input id="weekly-minutes" type="number" min={15} max={180} required
        value={minutes} disabled={busy} onChange={event => { setMinutes(Number(event.target.value)); setPlan(null); }}/>
      <button className="button primary" disabled={busy || !studentId} type="submit">Generar propuesta</button>
    </form>
    {error && <p role="alert" className="error-message">{error}</p>}
    {plan && <div aria-label="Propuesta semanal">
      {plan.days.map(day => <article className="activity" key={day.date}>
        <div className="activity-details"><b>{day.date} · {day.minutesUsed} min</b>
          {day.items.length === 0 && <span>Sin actividades</span>}
          {day.items.map(item => <span key={item.id}>{item.title} · {item.estimatedMinutes} min</span>)}
        </div>
      </article>)}
      <h4>Actividades sin hueco: {plan.unscheduled.length}</h4>
      <ul>{plan.unscheduled.map(item => <li key={item.id}>{item.title} · {item.reason}</li>)}</ul>
    </div>}
  </section>;
}
