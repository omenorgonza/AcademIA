import React from 'react';
import { signOut } from './session';
import { currentMonday } from './WeeklyPlanPanel';
import { StudentExercises } from './StudentExercises';
import {
  getStudentOverview, getStudentPlan, markAssignment, redeemStudentCode,
  type StudentOverview, type StudentPlanDay,
} from './student-access';

/** Landing card: a student enters only with the one-time code given by their guardian. */
export function StudentCodeLogin({ onAuthenticated }: { onAuthenticated: () => void }) {
  const [code, setCode] = React.useState('');
  const [busy, setBusy] = React.useState(false);
  const [error, setError] = React.useState('');

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy) return;
    setBusy(true);
    setError('');
    try {
      await redeemStudentCode(code);
      setCode('');
      onAuthenticated();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se ha podido entrar.');
    } finally {
      setBusy(false);
    }
  }

  return <section className="login-card" aria-labelledby="student-login-heading">
    <p className="eyebrow">Acceso del alumno</p>
    <h2 id="student-login-heading">Entrar con código</h2>
    <p>Tu tutor te da un código de un solo uso. Caduca a los 15 minutos.</p>
    <form onSubmit={event => { void submit(event); }}>
      <label htmlFor="student-code">Código de acceso del alumno</label>
      <input id="student-code" type="text" autoComplete="off" maxLength={24} required disabled={busy}
        value={code} onChange={event => setCode(event.target.value)}/>
      {error && <p role="alert" className="error-message">{error}</p>}
      <button className="button primary" type="submit" disabled={busy}>{busy ? 'Comprobando…' : 'Entrar como alumno'}</button>
    </form>
  </section>;
}

/** Student session: own plan and own homework only. */
export function StudentHome({ onSignedOut }: { onSignedOut: () => void }) {
  const [overview, setOverview] = React.useState<StudentOverview | null>(null);
  const [days, setDays] = React.useState<StudentPlanDay[]>([]);
  const [error, setError] = React.useState('');
  const [busy, setBusy] = React.useState(false);

  const reload = React.useCallback(async () => {
    try {
      const [own, plan] = await Promise.all([getStudentOverview(), getStudentPlan(currentMonday())]);
      setOverview(own);
      setDays(plan);
      setError('');
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se pudo cargar tu información.');
    }
  }, []);

  React.useEffect(() => { void reload(); }, [reload]);

  async function toggle(id: string, status: 'pending' | 'completed') {
    if (busy) return;
    setBusy(true);
    try {
      await markAssignment(id, status);
      await reload();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se pudo guardar.');
    } finally {
      setBusy(false);
    }
  }

  async function logout() {
    try {
      await signOut();
      onSignedOut();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se ha podido cerrar sesión.');
    }
  }

  return <main className="layout">
    <header className="app-header">
      <div><p className="eyebrow">AcademIA · Sesión de alumno</p>
        <h1>{overview ? `Hola, ${overview.alias}` : 'Tu espacio'}</h1></div>
      <button className="button secondary" type="button" onClick={() => { void logout(); }}>Cerrar sesión</button>
    </header>
    <div className="notice">Perfil ficticio de demostración. Solo ves tu plan, tus deberes y tus ejercicios.</div>
    {error && <p role="alert" className="error-message">{error}</p>}
    <section aria-labelledby="student-plan-heading">
      <h2 id="student-plan-heading">Tu plan de esta semana</h2>
      {days.map(day => <article className="activity" key={day.date}>
        <span className="activity-details"><b>{day.date}</b>
          {day.items.length === 0 && <span>Sin tareas</span>}
          {day.items.map(item => <span key={item.id}>{item.title} · {item.estimatedMinutes} min</span>)}
        </span>
      </article>)}
    </section>
    <section aria-labelledby="student-activities-heading">
      <h2 id="student-activities-heading">Tus deberes y exámenes</h2>
      {overview?.activities.length === 0 && <p>No tienes actividades.</p>}
      {overview?.activities.map(activity => <article className="activity" key={activity.id}>
        <span className="activity-details">
          <b>{activity.title}</b>
          <span>{activity.kind === 'exam' ? 'Examen' : 'Deber'} · {activity.dueDate}</span>
        </span>
        <span className="right">
          <em>{activity.status === 'completed' ? 'Hecho' : 'Pendiente'}</em>
          {activity.kind === 'assignment' && <button className="button secondary" type="button" disabled={busy}
            onClick={() => { void toggle(activity.id, activity.status === 'completed' ? 'pending' : 'completed'); }}>
            {activity.status === 'completed' ? 'Marcar pendiente' : 'Marcar como hecho'}
          </button>}
        </span>
      </article>)}
    </section>
    <StudentExercises/>
  </main>;
}
