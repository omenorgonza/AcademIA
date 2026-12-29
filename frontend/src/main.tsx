import React from 'react';
import { createRoot } from 'react-dom/client';
import { fetchSession, signIn, signOut, type Session } from './session';
import { fetchMyFamilies, type FamilyContext } from './families';
import { createGuardianFamily } from './create-family';
import { acceptGuardianInvitation, issueGuardianInvitation } from './guardian-invitations';
import { addDemoStudent, deleteDemoStudent, listDemoStudents, type DemoStudent } from './demo-students';
import { CurriculumPanel } from './CurriculumPanel';
import { ActivityPanel } from './ActivityPanel';
import { StudentAccessControls } from './StudentAccessControls';
import { StudentProgressPanel } from './StudentProgressPanel';
import { StudentPrivacyControls } from './StudentPrivacyControls';
import { StudentCodeLogin, StudentHome } from './StudentHome';
import './styles.css';

type PreviewRole = 'guardian' | 'student';
type Activity = {
  subject: string;
  title: string;
  minutes: number;
  category: 'Entrega' | 'Examen' | 'Refuerzo' | 'Lectura';
};

const activities: Activity[] = [
  { subject: 'Matemáticas', title: 'Resolver ejercicios para entregar', minutes: 25, category: 'Entrega' },
  { subject: 'Física y Química', title: 'Preparar examen del viernes', minutes: 35, category: 'Examen' },
  { subject: 'Italiano', title: 'Revisión de verbos irregulares', minutes: 20, category: 'Refuerzo' },
  { subject: 'Lengua', title: 'Lectura y comprensión', minutes: 15, category: 'Lectura' },
];

function DemoDashboard({ role, onExit }: { role: PreviewRole; onExit: () => void }) {
  const [completed, setCompleted] = React.useState<number[]>([]);
  const studentMode = role === 'student';
  const total = activities.reduce((sum, activity) => sum + activity.minutes, 0);
  const finished = activities.reduce(
    (sum, activity, index) => sum + (completed.includes(index) ? activity.minutes : 0),
    0,
  );

  return (
    <main className="layout">
      <header className="app-header">
        <div>
          <p className="eyebrow">AcademIA · Vista ilustrativa</p>
          <h1 tabIndex={-1}>{studentMode ? 'Tu plan de hoy' : 'Seguimiento familiar'}</h1>
          <p>{studentMode ? 'Una sesión a la vez, a tu ritmo.' : 'Una vista clara de tareas y próximas entregas.'}</p>
        </div>
        <button className="button secondary" type="button" onClick={onExit}>Salir de la demo</button>
      </header>

      <div className="notice" role="status">
        <strong>Demostración con datos ficticios.</strong> Esta vista no está vinculada a ningún alumno, cuenta o permiso real.
      </div>

      <div className="role-tabs">
        <span>{studentMode ? 'Vista del alumno · 2.º ESO' : 'Vista del tutor · 2.º ESO'}</span>
      </div>

      <section className="stats" aria-label="Resumen de ejemplo">
        <article><small>Tiempo previsto</small><strong>{total} min</strong></article>
        <article><small>Completado en esta pantalla</small><strong>{finished} min</strong></article>
        <article>
          <small>{studentMode ? 'Kudos de ejemplo' : 'Actividades de ejemplo'}</small>
          <strong>{studentMode ? `${completed.length * 10} ★` : activities.length}</strong>
        </article>
      </section>

      <section>
        <h2>{studentMode ? 'Actividades' : 'Plan de estudio de ejemplo'}</h2>
        <p className="muted">Primero, las entregas y exámenes. Los cambios se pierden al salir de esta pantalla.</p>
        <div className="activities">
          {activities.map((activity, index) => (
            <label className="activity" key={activity.subject}>
              <input
                type="checkbox"
                checked={completed.includes(index)}
                onChange={() => setCompleted(current =>
                  current.includes(index) ? current.filter(i => i !== index) : [...current, index]
                )}
              />
              <span className="activity-details"><b>{activity.subject}</b><span>{activity.title}</span></span>
              <span className="right"><em>{activity.category}</em><small>{activity.minutes} min</small></span>
            </label>
          ))}
        </div>
      </section>

      <aside>
        <h2>{studentMode ? 'Áreas que reforzar' : 'Seguimiento ilustrativo'}</h2>
        <div className="tags"><span>Italiano · alta</span><span>Matemáticas</span><span>Lengua</span></div>
      </aside>
      <footer>No introducir nombres, calificaciones ni información personal en esta demostración.</footer>
    </main>
  );
}

function LoginPanel({ onAuthenticated }: { onAuthenticated: (session: Session) => void }) {
  const [email, setEmail] = React.useState('');
  const [password, setPassword] = React.useState('');
  const [busy, setBusy] = React.useState(false);
  const [error, setError] = React.useState('');

  async function submit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy) return;

    setBusy(true);
    setError('');
    try {
      const session = await signIn({ email, password });
      setPassword('');
      onAuthenticated(session);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se ha podido iniciar sesión.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <section className="login-card" aria-labelledby="login-heading">
      <p className="eyebrow">Acceso seguro · En desarrollo</p>
      <h2 id="login-heading">Iniciar sesión</h2>
      <p>El acceso requiere una cuenta creada previamente en el servidor. El registro familiar todavía no está disponible.</p>
      <form onSubmit={submit}>
        <label htmlFor="login-email">Correo electrónico</label>
        <input id="login-email" type="email" autoComplete="username" value={email}
          onChange={event => setEmail(event.target.value)} maxLength={254} required disabled={busy} />
        <label htmlFor="login-password">Contraseña</label>
        <input id="login-password" type="password" autoComplete="current-password" value={password}
          onChange={event => setPassword(event.target.value)} minLength={12} maxLength={72}
          required disabled={busy} />
        {error && <p role="alert" className="error-message">{error}</p>}
        <button className="button primary" type="submit" disabled={busy}>
          {busy ? 'Comprobando…' : 'Entrar'}
        </button>
      </form>
      <p className="muted small">La contraseña no se guarda en el navegador. El servidor gestiona la sesión.</p>
    </section>
  );
}

function AuthenticatedHome({ logoutToken, onSignedOut }: { logoutToken: string; onSignedOut: () => void }) {
  const [busy, setBusy] = React.useState(false);
  const [error, setError] = React.useState('');
  const [families, setFamilies] = React.useState<FamilyContext[]>([]);
  const [familiesLoading, setFamiliesLoading] = React.useState(true);
  const [familiesError, setFamiliesError] = React.useState('');
  const [refresh, setRefresh] = React.useState(0);
  const [catalogVersion, setCatalogVersion] = React.useState(0);
  const [newFamilyAlias, setNewFamilyAlias] = React.useState('');
  const [creatingFamily, setCreatingFamily] = React.useState(false);
  const [creationError, setCreationError] = React.useState('');
  const [creationSuccess, setCreationSuccess] = React.useState(false);
  const [inviteFamily, setInviteFamily] = React.useState('');
  const [inviteEmail, setInviteEmail] = React.useState('');
  const [inviteSecret, setInviteSecret] = React.useState('');
  const [receivedSecret, setReceivedSecret] = React.useState('');
  const [inviteError, setInviteError] = React.useState('');
  const [inviteBusy, setInviteBusy] = React.useState(false);
  const [inviteStatus, setInviteStatus] = React.useState('');
  const [demoFamily, setDemoFamily] = React.useState('');
  const [demoNumber, setDemoNumber] = React.useState('1');
  const [demoStudents, setDemoStudents] = React.useState<DemoStudent[]>([]);
  const [demoStatus, setDemoStatus] = React.useState('');
  const [demoError, setDemoError] = React.useState('');
  const [demoBusy, setDemoBusy] = React.useState(false);
  const [demoAcknowledged, setDemoAcknowledged] = React.useState(false);

  React.useEffect(() => {
    const abort = new AbortController();
    setFamiliesLoading(true);
    setFamiliesError('');
    setFamilies([]);
    fetchMyFamilies(abort.signal)
      .then(result => {
        if (!abort.signal.aborted) setFamilies(result);
      })
      .catch((cause: unknown) => {
        if (!abort.signal.aborted) {
          setFamiliesError(cause instanceof Error ? cause.message : 'Error al comprobar los permisos.');
        }
      })
      .finally(() => {
        if (!abort.signal.aborted) setFamiliesLoading(false);
      });

    return () => abort.abort();
  }, [refresh]);

  async function submitFamily(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (creatingFamily) return;

    setCreatingFamily(true);
    setCreationError('');
    setCreationSuccess(false);
    try {
      await createGuardianFamily(newFamilyAlias);
      setNewFamilyAlias('');
      setCreationSuccess(true);
      setRefresh(value => value + 1);
    } catch (cause) {
      setCreationError(cause instanceof Error ? cause.message : 'No se ha podido crear la familia.');
    } finally {
      setCreatingFamily(false);
    }
  }

  async function sendInvitation(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (inviteBusy) return;
    setInviteBusy(true);
    setInviteError('');
    setInviteStatus('');
    setInviteSecret('');
    try {
      const token = await issueGuardianInvitation(inviteFamily, inviteEmail);
      setInviteSecret(token);
      setInviteEmail('');
      setInviteStatus('Invitación generada. Entrégala al destinatario por un canal seguro. No se enviará automáticamente.');
    } catch (cause) {
      setInviteError(cause instanceof Error ? cause.message : 'No se ha podido emitir la invitación.');
    } finally {
      setInviteBusy(false);
    }
  }

  async function redeemInvitation(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (inviteBusy) return;
    setInviteBusy(true);
    setInviteError('');
    setInviteStatus('');
    try {
      await acceptGuardianInvitation(receivedSecret);
      setReceivedSecret('');
      setInviteStatus('Invitación aceptada. Actualizando tus familias…');
      setRefresh(value => value + 1);
    } catch (cause) {
      setInviteError(cause instanceof Error ? cause.message : 'No se ha podido aceptar la invitación.');
    } finally {
      setInviteBusy(false);
    }
  }

  async function loadDemoStudents(familyId: string) {
    setDemoFamily(familyId);
    setDemoError('');
    setDemoStatus('');
    setDemoStudents([]);
    if (!familyId) return;
    try {
      setDemoStudents(await listDemoStudents(familyId));
    } catch (cause) {
      setDemoError(cause instanceof Error ? cause.message : 'No se pudieron consultar los perfiles ficticios.');
    }
  }

  async function submitDemoStudent(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (demoBusy || !demoAcknowledged) return;
    setDemoBusy(true);
    setDemoError('');
    setDemoStatus('');
    try {
      await addDemoStudent(demoFamily, Number(demoNumber));
      setDemoStudents(await listDemoStudents(demoFamily));
      setDemoStatus('Perfil ficticio creado. No se ha registrado ninguna identidad de menor.');
    } catch (cause) {
      setDemoError(cause instanceof Error ? cause.message : 'Error al crear el perfil ficticio.');
    } finally {
      setDemoBusy(false);
    }
  }

  async function removeDemoStudent(studentId: string) {
    if (demoBusy) return;
    setDemoBusy(true);
    setDemoError('');
    setDemoStatus('');
    try {
      await deleteDemoStudent(demoFamily, studentId);
      setDemoStudents(await listDemoStudents(demoFamily));
      setDemoStatus('Perfil ficticio eliminado de la base de datos.');
    } catch (cause) {
      setDemoError(cause instanceof Error ? cause.message : 'Error al eliminar el perfil ficticio.');
    } finally {
      setDemoBusy(false);
    }
  }

  // SPEC-032: the profile and every row of it are gone; refresh the list.
  async function erasedDemoStudent(alias: string) {
    setDemoError('');
    try {
      setDemoStudents(await listDemoStudents(demoFamily));
      setDemoStatus(`Todos los datos de ${alias} se han eliminado de la base de datos.`);
    } catch (cause) {
      setDemoError(cause instanceof Error ? cause.message : 'No se pudieron consultar los perfiles ficticios.');
    }
  }

  async function logout() {
    if (busy) return;
    setBusy(true);
    setError('');
    try {
      await signOut(logoutToken);
      onSignedOut();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se ha podido cerrar sesión.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <main className="layout">
      <header className="app-header">
        <div><p className="eyebrow">AcademIA · Sesión verificada</p><h1 tabIndex={-1}>Sesión iniciada</h1></div>
        <button className="button secondary" type="button" onClick={logout} disabled={busy}>
          {busy ? 'Saliendo…' : 'Cerrar sesión'}
        </button>
      </header>
      <section className="login-card" aria-label="Sesión activa">
        <h2>Autenticación correcta</h2>
        <p>Symfony ha confirmado tu sesión. Los permisos siguientes se consultan directamente al servidor.</p>
        {familiesLoading && <p role="status">Comprobando tus familias…</p>}
        {familiesError && <div className="error-message" role="alert">
          {familiesError}
          <button className="button secondary" type="button" onClick={() => setRefresh(value => value + 1)}>Reintentar</button>
        </div>}
        {!familiesLoading && !familiesError && families.length === 0 &&
          <div className="notice">Tu cuenta aún no tiene una familia activa asignada. No se muestran datos académicos.</div>}
        {!familiesLoading && !familiesError && families.length > 0 &&
          <section aria-label="Tus familias verificadas">
            <h2>Familias vinculadas a tu cuenta</h2>
            <div className="activities">
              {families.map(family => <article className="activity" key={family.familyId}>
                <span className="activity-details">
                  <b>{family.role === 'guardian' ? 'Acceso de tutor verificado' : 'Acceso de alumno verificado'}</b>
                  <span>Familia: <code>{family.familyId}</code></span>
                  <span>La consulta de actividades reales todavía no está habilitada.</span>
                </span>
              </article>)}
            </div>
          </section>}
        {!familiesLoading && !familiesError && families.some(family => family.role === 'guardian') &&
          <section aria-labelledby="create-family-heading">
            <h2 id="create-family-heading">Crear otra familia</h2>
            <p>Disponible solo para tutores ya verificados. Usa un alias ficticio: no introduzcas nombres ni datos personales de menores.</p>
            <form onSubmit={submitFamily}>
              <label htmlFor="new-family-alias">Alias de la familia</label>
              <input id="new-family-alias" type="text" maxLength={80} required
                pattern="[A-Za-z0-9 _-]+" autoComplete="off"
                value={newFamilyAlias} disabled={creatingFamily}
                onChange={event => setNewFamilyAlias(event.target.value)}/>
              <button className="button primary" type="submit" disabled={creatingFamily}>
                {creatingFamily ? 'Creando…' : 'Crear familia'}
              </button>
            </form>
            {creationError && <p className="error-message" role="alert">{creationError}</p>}
            {creationSuccess && <p role="status">Familia creada. Actualizando permisos…</p>}
          </section>}
        {!familiesLoading && !familiesError && families.some(family => family.role === 'guardian') &&
          <section aria-labelledby="invitations-heading">
            <h2 id="invitations-heading">Invitar a otro tutor existente</h2>
            <p>Solo para cuentas de tutores ya existentes. No verifica parentesco ni permite registrar menores. La invitación dura 48 horas.</p>
            <form onSubmit={sendInvitation}>
              <label htmlFor="invite-family">Familia de destino</label>
              <select id="invite-family" value={inviteFamily} required disabled={inviteBusy}
                onChange={event => setInviteFamily(event.target.value)}>
                <option value="">Selecciona una familia</option>
                {families.filter(f => f.role === 'guardian').map(f =>
                  <option key={f.familyId} value={f.familyId}>{f.familyId}</option>)}
              </select>
              <label htmlFor="invite-email">Correo de otro tutor ya registrado</label>
              <input id="invite-email" type="email" value={inviteEmail} required disabled={inviteBusy}
                autoComplete="off" maxLength={254} onChange={event => setInviteEmail(event.target.value)}/>
              <button className="button primary" type="submit" disabled={inviteBusy}>Generar invitación</button>
            </form>
            {inviteSecret && <div className="notice">
              <strong>Código de invitación (solo se muestra ahora)</strong>
              <code style={{ display: 'block', overflowWrap: 'anywhere' }}>{inviteSecret}</code>
              <button className="button secondary" type="button" onClick={() => {
                void navigator.clipboard?.writeText(inviteSecret);
              }}>Copiar código</button>
            </div>}
            <h2>Aceptar una invitación</h2>
            <p>Solo si ya dispones de una cuenta de tutor. Introduce el código recibido por un canal seguro.</p>
            <form onSubmit={redeemInvitation}>
              <label htmlFor="received-invitation">Código recibido</label>
              <input id="received-invitation" type="text" value={receivedSecret} disabled={inviteBusy}
                pattern="[0-9a-f]{64}" maxLength={64} autoComplete="off" required
                onChange={event => setReceivedSecret(event.target.value)}/>
              <button className="button primary" type="submit" disabled={inviteBusy}>Aceptar invitación</button>
            </form>
            {inviteError && <p role="alert" className="error-message">{inviteError}</p>}
            {inviteStatus && <p role="status">{inviteStatus}</p>}
          </section>}
        {!familiesLoading && !familiesError && families.some(family => family.role === 'guardian') &&
          <section aria-labelledby="demo-students-heading">
            <h2 id="demo-students-heading">Perfiles de alumnos ficticios (desarrollo)</h2>
            <p>Esta función requiere activación explícita del backend. Solo utiliza códigos «Demo N»; no introduzcas información real de menores ni interpretes la confirmación como consentimiento legal.</p>
            <label htmlFor="demo-student-family">Familia para pruebas</label>
            <select id="demo-student-family" value={demoFamily} disabled={demoBusy}
              onChange={event => { void loadDemoStudents(event.target.value); }}>
              <option value="">Selecciona una familia</option>
              {families.filter(f => f.role === 'guardian').map(f =>
                <option key={f.familyId} value={f.familyId}>{f.familyId}</option>)}
            </select>
            {demoFamily && <>
              <form onSubmit={submitDemoStudent}>
                <label htmlFor="demo-number">Número ficticio (1–999)</label>
                <input id="demo-number" type="number" min={1} max={999} step={1}
                  value={demoNumber} disabled={demoBusy} required
                  onChange={event => setDemoNumber(event.target.value)}/>
                <label className="demo-confirmation">
                  <input type="checkbox" checked={demoAcknowledged} disabled={demoBusy}
                    onChange={event => setDemoAcknowledged(event.target.checked)}/>
                  Confirmo que no se usarán nombres ni datos reales de menores y que este registro no es consentimiento parental verificado.
                </label>
                <button className="button primary" type="submit" disabled={demoBusy || !demoAcknowledged}>Crear perfil ficticio</button>
              </form>
              <div className="activities">
                {demoStudents.map(student =>
                  <article className="activity activity-managed" key={student.studentId} aria-label={student.alias}>
                    <span className="activity-details"><b>{student.alias}</b><span>Datos exclusivamente ficticios</span></span>
                    <StudentAccessControls familyId={demoFamily} studentId={student.studentId}/>
                    <StudentProgressPanel familyId={demoFamily} studentId={student.studentId} alias={student.alias}/>
                    <StudentPrivacyControls familyId={demoFamily} studentId={student.studentId} alias={student.alias}
                      onErased={() => { void erasedDemoStudent(student.alias); }}/>
                    <button className="button secondary" type="button" disabled={demoBusy}
                      onClick={() => { void removeDemoStudent(student.studentId); }}>Eliminar</button>
                  </article>)}
              </div>
              {demoError && <p className="error-message" role="alert">{demoError}</p>}
              {demoStatus && <p role="status">{demoStatus}</p>}
            </>}
          </section>}
        {!familiesLoading && !familiesError && <CurriculumPanel families={families}
          onCatalogChange={() => setCatalogVersion(version => version + 1)}/>}
        {!familiesLoading && !familiesError && <ActivityPanel families={families} catalogVersion={catalogVersion}/>}
        <div className="notice">Los roles provienen de la membresía almacenada en el servidor. No se muestran datos personales de menores.</div>
        {error && <p role="alert" className="error-message">{error}</p>}
      </section>
    </main>
  );
}

function App() {
  const [session, setSession] = React.useState<Session | null>(null);
  const [loading, setLoading] = React.useState(true);
  const [error, setError] = React.useState('');
  const [preview, setPreview] = React.useState<PreviewRole | null>(null);
  const [retry, setRetry] = React.useState(0);

  React.useEffect(() => {
    const abort = new AbortController();
    setLoading(true);
    setError('');

    fetchSession(abort.signal)
      .then(user => {
        if (!abort.signal.aborted) setSession(user);
      })
      .catch(() => {
        if (!abort.signal.aborted) setError('No se puede conectar con Symfony. Comprueba que la API está iniciada en el puerto 8000.');
      })
      .finally(() => {
        if (!abort.signal.aborted) setLoading(false);
      });

    return () => abort.abort();
  }, [retry]);

  React.useLayoutEffect(() => {
    if (!loading) document.querySelector<HTMLElement>('main h1')?.focus();
  }, [loading, session, preview]);

  if (loading) {
    return <main className="layout"><p role="status">Comprobando sesión con AcademIA…</p></main>;
  }

  if (session) {
    return session.studentAccess
      ? <StudentHome logoutToken={session.logoutToken} onSignedOut={() => setSession(null)} />
      : <AuthenticatedHome logoutToken={session.logoutToken} onSignedOut={() => setSession(null)} />;
  }

  if (preview) {
    return <DemoDashboard role={preview} onExit={() => setPreview(null)} />;
  }

  if (error) {
    return <main className="layout"><h1 tabIndex={-1}>Conexión no disponible</h1><p role="alert">{error}</p>
      <button className="button primary" type="button" onClick={() => setRetry(previous => previous + 1)}>Reintentar</button>
      <p className="muted">La sesión no se puede verificar. Puedes explorar únicamente las vistas con datos ficticios:</p>
      <div className="demo-actions">
        <button className="button secondary" type="button" onClick={() => setPreview('guardian')}>Vista de tutor (demo)</button>
        <button className="button secondary" type="button" onClick={() => setPreview('student')}>Vista de alumno (demo)</button>
      </div>
    </main>;
  }

  return (
    <main className="layout landing">
      <header className="app-header">
        <div><p className="eyebrow">AcademIA</p><h1 tabIndex={-1}>Aprender con un plan claro.</h1>
          <p>Una plataforma familiar de apoyo al estudio, paso a paso.</p></div>
        <span className="pill">Prototipo</span>
      </header>
      <div className="landing-grid">
        <LoginPanel onAuthenticated={setSession} />
        <StudentCodeLogin onAuthenticated={() => setRetry(previous => previous + 1)} />
        <section className="demo-card" aria-labelledby="demo-heading">
          <p className="eyebrow">Descubre el proyecto</p>
          <h2 id="demo-heading">Explorar las vistas de ejemplo</h2>
          <p>Sin cuenta, sin datos reales y sin guardar información personal.</p>
          <div className="demo-actions">
            <button className="button primary" type="button" onClick={() => setPreview('guardian')}>Vista de tutor (demo)</button>
            <button className="button secondary" type="button" onClick={() => setPreview('student')}>Vista de alumno (demo)</button>
          </div>
          <p className="muted small">Estas vistas no dan acceso a recursos de ninguna familia.</p>
        </section>
      </div>
      <footer>Versión de desarrollo. No introducir datos personales de menores hasta completar la seguridad y el consentimiento parental.</footer>
    </main>
  );
}

createRoot(document.getElementById('root')!).render(
  <React.StrictMode><App /></React.StrictMode>,
);
