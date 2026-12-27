import React from 'react';
import { TutorPanel } from './TutorPanel';
import { WeeklyPlanPanel } from './WeeklyPlanPanel';
import type { FamilyContext } from './families';
import { activeSubjects, activeTopics, getCurriculum, type Curriculum } from './curriculum';
import { listDemoStudents, type DemoStudent } from './demo-students';
import {
  addActivity, deleteActivity, editActivity, getActivityNote, listActivities, saveActivityNote, setActivityStatus,
  type Activity,
} from './activities';
import { ActivityItem } from './ActivityItem';

const empty: Curriculum = { courses: [], subjects: [], topics: [], enrollments: [] };

export function ActivityPanel({ families, catalogVersion = 0 }:
  { families: FamilyContext[]; catalogVersion?: number }) {
  const guardians = families.filter(family => family.role === 'guardian');
  const [familyId, setFamilyId] = React.useState('');
  const familyRef = React.useRef('');
  familyRef.current = familyId;
  const [catalog, setCatalog] = React.useState<Curriculum>(empty);
  const [students, setStudents] = React.useState<DemoStudent[]>([]);
  const [activities, setActivities] = React.useState<Activity[]>([]);
  const [notes, setNotes] = React.useState<Record<string, string | null>>({});
  const [subjectId, setSubjectId] = React.useState('');
  const [studentId, setStudentId] = React.useState('');
  const [topicId, setTopicId] = React.useState('');
  const [kind, setKind] = React.useState<'assignment' | 'exam'>('assignment');
  const [title, setTitle] = React.useState('');
  const [dueDate, setDueDate] = React.useState('');
  const [busy, setBusy] = React.useState(false);
  const [loaded, setLoaded] = React.useState(false);
  const [error, setError] = React.useState('');
  const [notice, setNotice] = React.useState('');
  const selectionRef = React.useRef({ subject: '', topic: '' });
  selectionRef.current = { subject: subjectId, topic: topicId };

  // SPEC-027: decrypted notes are fetched one by one; an unreadable note shows as unavailable.
  async function refresh(family: string, saved?: Activity[]) {
    const rows = saved ?? await listActivities(family);
    setActivities(rows);
    const read = await Promise.all(rows.filter(row => row.hasNote).map(row =>
      getActivityNote(family, row.id).then(text => [row.id, text] as const, () => [row.id, null] as const)));
    if (familyRef.current === family) setNotes(Object.fromEntries(read));
  }

  async function load(family: string) {
    setLoaded(false);
    setError('');
    setNotice('');
    setCatalog(empty);
    setActivities([]);
    setNotes({});
    setStudents([]);
    if (!family) return;
    try {
      const [curriculum, demos, saved] = await Promise.all([
        getCurriculum(family), listDemoStudents(family), listActivities(family),
      ]);
      setCatalog(curriculum);
      setStudents(demos);
      await refresh(family, saved);
      setLoaded(true);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se pudieron cargar las actividades.');
    }
  }

  // CurriculumPanel edited the catalog: reload it and drop selections that are no longer active.
  React.useEffect(() => {
    const requested = familyRef.current;
    if (!catalogVersion || !requested) return;
    getCurriculum(requested).then(result => {
      if (familyRef.current !== requested) return;
      setCatalog(result);
      const { subject, topic } = selectionRef.current;
      if (!activeSubjects(result).some(item => item.id === subject)) {
        setSubjectId('');
        setStudentId('');
        setTopicId('');
      } else if (!activeTopics(result, subject).some(item => item.id === topic)) setTopicId('');
    }).catch(() => {
      if (familyRef.current === requested) setError('No se pudo actualizar el catálogo de actividades.');
    });
  }, [catalogVersion]);

  async function create(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy || !loaded || !familyId) return;
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await addActivity(familyId, { subjectId, studentId, kind, title: title.trim(), dueDate, topicId: topicId || null });
      await refresh(familyId);
      setTitle('');
      setNotice('Actividad guardada correctamente.');
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se pudo crear la actividad.');
    } finally {
      setBusy(false);
    }
  }

  /** Runs one mutation, then rereads activities and notes from the API. True on success. */
  async function run(action: () => Promise<void>, done: string): Promise<boolean> {
    if (busy || !familyId) return false;
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await action();
      await refresh(familyId);
      setNotice(done);
      return true;
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se pudo actualizar la actividad.');
      return false;
    } finally {
      setBusy(false);
    }
  }

  const eligible = catalog.enrollments.filter(item => item.subjectId === subjectId);
  // Past activities keep showing archived topics so their history stays readable.
  const topicLabel = (id: string) => {
    const topic = catalog.topics.find(item => item.id === id);
    return topic ? `${topic.name}${topic.archived ? ' (archivado)' : ''}` : 'Tema';
  };
  if (guardians.length === 0) return null;

  return <section aria-labelledby="activities-heading">
    <h2 id="activities-heading">Deberes y exámenes (demostración)</h2>
    <p>Planifica actividades para perfiles ficticios inscritos. No utilices nombres o datos reales de menores.</p>
    <label htmlFor="activity-family">Familia de actividades</label>
    <select id="activity-family" value={familyId} disabled={busy} onChange={event => {
      const selected = event.target.value;
      setFamilyId(selected);
      setSubjectId('');
      setStudentId('');
      setTopicId('');
      void load(selected);
    }}>
      <option value="">Selecciona una familia</option>
      {guardians.map(f => <option key={f.familyId} value={f.familyId}>{f.familyId}</option>)}
    </select>
    {error && <p role="alert" className="error-message">{error}</p>}
    {notice && <p role="status">{notice}</p>}
    {familyId && loaded && <>
      <form onSubmit={event => { void create(event); }}>
        <label htmlFor="activity-subject">Asignatura</label>
        <select id="activity-subject" value={subjectId} required disabled={busy}
          onChange={event => { setSubjectId(event.target.value); setStudentId(''); setTopicId(''); }}>
          <option value="">Selecciona una asignatura</option>
          {activeSubjects(catalog).map(subject =>
            <option key={subject.id} value={subject.id}>{subject.name}</option>)}
        </select>
        <label htmlFor="activity-topic">Tema (opcional)</label>
        <select id="activity-topic" value={topicId} disabled={busy || !subjectId}
          onChange={event => setTopicId(event.target.value)}>
          <option value="">Sin tema concreto</option>
          {activeTopics(catalog, subjectId).map(topic =>
            <option key={topic.id} value={topic.id}>{topic.name}</option>)}
        </select>
        <label htmlFor="activity-student">Perfil ficticio inscrito</label>
        <select id="activity-student" value={studentId} required disabled={busy}
          onChange={event => setStudentId(event.target.value)}>
          <option value="">Selecciona un perfil</option>
          {students.filter(student => eligible.some(item => item.studentId === student.studentId)).map(student =>
            <option key={student.studentId} value={student.studentId}>{student.alias}</option>)}
        </select>
        <label htmlFor="activity-kind">Tipo de actividad</label>
        <select id="activity-kind" value={kind} disabled={busy}
          onChange={event => setKind(event.target.value as 'assignment' | 'exam')}>
          <option value="assignment">Deberes</option>
          <option value="exam">Examen</option>
        </select>
        <label htmlFor="activity-title">Título de actividad</label>
        <input id="activity-title" maxLength={100} value={title} required disabled={busy}
          onChange={event => setTitle(event.target.value)}/>
        <label htmlFor="activity-date">Fecha de entrega o examen</label>
        <input id="activity-date" type="date" min="2020-01-01" max="2100-12-31"
          value={dueDate} required disabled={busy} onChange={event => setDueDate(event.target.value)}/>
        <button className="button primary" type="submit" disabled={busy || !subjectId || !studentId}>
          Añadir actividad
        </button>
      </form>
      <section aria-label="Actividades guardadas">
        <h3>Actividades guardadas</h3>
        {activities.length === 0 && <p>No hay actividades todavía.</p>}
        {activities.map(activity => <ActivityItem key={activity.id} activity={activity} busy={busy}
          note={notes[activity.id]}
          details={<>
            <span>{catalog.subjects.find(item => item.id === activity.subjectId)?.name ?? 'Asignatura'}
              {' · '}{students.find(item => item.studentId === activity.studentId)?.alias ?? 'Demo'}</span>
            {activity.topicId && <span>Tema: {topicLabel(activity.topicId)}</span>}
          </>}
          onToggle={() => { void run(() => setActivityStatus(familyId, activity.id,
            activity.status === 'pending' ? 'completed' : 'pending'), 'Estado de actividad actualizado.'); }}
          onEdit={edit => run(() => editActivity(familyId, activity.id, edit), 'Actividad actualizada.')}
          onSaveNote={note => run(() => saveActivityNote(familyId, activity.id, note), 'Nota guardada cifrada.')}
          onDelete={() => run(() => deleteActivity(familyId, activity.id), 'Actividad eliminada.')}
        />)}
      </section>
      <WeeklyPlanPanel familyId={familyId} students={students} />
      <TutorPanel key={familyId} familyId={familyId} />
    </>}
  </section>;
}
