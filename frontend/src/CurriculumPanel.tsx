import React from 'react';
import type { FamilyContext } from './families';
import { listDemoStudents, type DemoStudent } from './demo-students';
import { CurriculumEntry } from './CurriculumEntry';
import {
  activeSubjects, createCurriculumEntry, deleteCurriculumEntry, getCurriculum, updateCurriculumEntry,
  type Curriculum, type EditableKind,
} from './curriculum';

const empty: Curriculum = { courses: [], subjects: [], topics: [], enrollments: [] };

export function CurriculumPanel({ families, onCatalogChange }:
  { families: FamilyContext[]; onCatalogChange?: () => void }) {
  const guardians = families.filter(family => family.role === 'guardian');
  const [familyId, setFamilyId] = React.useState('');
  const [catalog, setCatalog] = React.useState<Curriculum>(empty);
  const [students, setStudents] = React.useState<DemoStudent[]>([]);
  const [courseId, setCourseId] = React.useState('');
  const [subjectId, setSubjectId] = React.useState('');
  const [studentId, setStudentId] = React.useState('');
  const [courseName, setCourseName] = React.useState('');
  const [subjectName, setSubjectName] = React.useState('');
  const [topicName, setTopicName] = React.useState('');
  const [busy, setBusy] = React.useState(false);
  const [error, setError] = React.useState('');
  const [notice, setNotice] = React.useState('');
  const [loaded, setLoaded] = React.useState(false);

  async function load(id: string) {
    setError('');
    setNotice('');
    setCatalog(empty);
    setStudents([]);
    setLoaded(false);
    if (!id) return;
    try {
      const [result, demoStudents] = await Promise.all([getCurriculum(id), listDemoStudents(id)]);
      setCatalog(result);
      setStudents(demoStudents);
      setLoaded(true);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se ha podido cargar el catálogo.');
    }
  }

  async function add(event: React.FormEvent<HTMLFormElement>, kind: 'course' | 'subject' | 'topic' | 'enrollment') {
    event.preventDefault();
    if (busy || !familyId || !loaded) return;
    let payload: Record<string, string>;
    if (kind === 'course') payload = { name: courseName.trim() };
    else if (kind === 'subject') payload = { courseId, name: subjectName.trim() };
    else if (kind === 'topic') payload = { subjectId, name: topicName.trim() };
    else payload = { subjectId, studentId };
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await createCurriculumEntry(familyId, kind, payload);
      onCatalogChange?.();
      const result = await getCurriculum(familyId);
      setCatalog(result);
      setNotice(kind === 'enrollment' ? 'Asignatura vinculada al perfil ficticio.'
        : 'Elemento educativo guardado.');
      if (kind === 'course') setCourseName('');
      if (kind === 'subject') setSubjectName('');
      if (kind === 'topic') setTopicName('');
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se ha podido guardar.');
    } finally {
      setBusy(false);
    }
  }

  // Rename, archive/restore or delete, then reload and drop selections that are no longer usable.
  async function change(action: () => Promise<void>, success: string): Promise<boolean> {
    if (busy || !familyId || !loaded) return false;
    setBusy(true);
    setError('');
    setNotice('');
    try {
      await action();
      onCatalogChange?.();
      const result = await getCurriculum(familyId);
      setCatalog(result);
      if (!result.courses.some(course => course.id === courseId && !course.archived)) setCourseId('');
      if (!activeSubjects(result).some(subject => subject.id === subjectId)) setSubjectId('');
      setNotice(success);
      return true;
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : 'No se ha podido actualizar el catálogo.');
      return false;
    } finally {
      setBusy(false);
    }
  }

  const entry = (kind: EditableKind, item: { id: string; name: string; archived: boolean; validated?: boolean }) =>
    <CurriculumEntry kind={kind} name={item.name} archived={item.archived} busy={busy} validated={item.validated}
      onValidate={kind !== 'topic' ? undefined : validated => {
        void change(() => updateCurriculumEntry(familyId, kind, item.id, { validated }),
          validated ? 'Tema validado: el alumno ya puede practicarlo.' : 'Validación retirada.');
      }}
      onRename={name => change(() => updateCurriculumEntry(familyId, kind, item.id, { name }),
        kind === 'topic' && item.validated ? 'Nombre actualizado: vuelve a validar el tema.' : 'Nombre actualizado.')}
      onArchive={archived => { void change(() => updateCurriculumEntry(familyId, kind, item.id, { archived }),
        archived ? 'Archivado: ya no se ofrece para nuevas actividades ni para practicar.'
          : `Elemento restaurado. Vuelve a validar ${kind === 'topic' ? 'el tema' : 'sus temas'} para practicar.`); }}
      onDelete={() => { void change(() => deleteCurriculumEntry(familyId, kind, item.id), 'Elemento eliminado.'); }}/>;

  if (guardians.length === 0) return null;
  return <section aria-labelledby="curriculum-heading">
    <h2 id="curriculum-heading">Catálogo educativo familiar (demostración)</h2>
    <p>Organiza cursos, asignaturas y temas de ejemplo. Solo se pueden asociar a perfiles Demo N; no introduzcas información personal de menores.</p>
    <label htmlFor="curriculum-family">Familia del catálogo</label>
    <select id="curriculum-family" value={familyId} disabled={busy} onChange={event => {
      setFamilyId(event.target.value);
      setCourseId('');
      setSubjectId('');
      setStudentId('');
      void load(event.target.value);
    }}>
      <option value="">Selecciona una familia</option>
      {guardians.map(family => <option key={family.familyId} value={family.familyId}>{family.familyId}</option>)}
    </select>
    {error && <p className="error-message" role="alert">{error}</p>}
    {notice && <p role="status">{notice}</p>}
    {familyId && loaded && <>
      <form onSubmit={event => { void add(event, 'course'); }}>
        <label htmlFor="curriculum-course-name">Nombre del curso</label>
        <input id="curriculum-course-name" maxLength={80} value={courseName}
          onChange={event => setCourseName(event.target.value)} disabled={busy} required/>
        <button className="button secondary" type="submit" disabled={busy}>Añadir curso</button>
      </form>
      <form onSubmit={event => { void add(event, 'subject'); }}>
        <label htmlFor="curriculum-course">Curso para la asignatura</label>
        <select id="curriculum-course" value={courseId} required disabled={busy}
          onChange={event => { setCourseId(event.target.value); setSubjectId(''); }}>
          <option value="">Selecciona un curso</option>
          {catalog.courses.filter(course => !course.archived).map(course =>
            <option key={course.id} value={course.id}>{course.name}</option>)}
        </select>
        <label htmlFor="curriculum-subject-name">Nombre de la asignatura</label>
        <input id="curriculum-subject-name" maxLength={80} value={subjectName}
          onChange={event => setSubjectName(event.target.value)} disabled={busy} required/>
        <button className="button secondary" type="submit" disabled={busy}>Añadir asignatura</button>
      </form>
      <form onSubmit={event => { void add(event, 'topic'); }}>
        <label htmlFor="curriculum-subject">Asignatura para el tema</label>
        <select id="curriculum-subject" value={subjectId} required disabled={busy}
          onChange={event => setSubjectId(event.target.value)}>
          <option value="">Selecciona una asignatura</option>
          {activeSubjects(catalog).filter(subject => subject.courseId === courseId).map(subject =>
            <option key={subject.id} value={subject.id}>{subject.name}</option>)}
        </select>
        <label htmlFor="curriculum-topic-name">Nombre del tema</label>
        <input id="curriculum-topic-name" maxLength={80} value={topicName}
          onChange={event => setTopicName(event.target.value)} disabled={busy} required/>
        <button className="button secondary" type="submit" disabled={busy}>Añadir tema</button>
      </form>
      <form onSubmit={event => { void add(event, 'enrollment'); }}>
        <label htmlFor="curriculum-student">Perfil ficticio para asignatura</label>
        <select id="curriculum-student" value={studentId} required disabled={busy}
          onChange={event => setStudentId(event.target.value)}>
          <option value="">Selecciona un perfil ficticio</option>
          {students.map(student => <option key={student.studentId}
            value={student.studentId}>{student.alias}</option>)}
        </select>
        <button className="button secondary" type="submit" disabled={busy || !subjectId || !studentId}>
          Vincular asignatura a Demo
        </button>
      </form>
      <section aria-label="Cursos y temarios guardados">
        <h3>Cursos y temarios guardados</h3>
        {catalog.courses.length === 0 && <p>Todavía no hay cursos.</p>}
        {catalog.courses.map(course => <article key={course.id} className="activity">
          <div className="activity-details">
            {entry('course', course)}
            {catalog.subjects.filter(subject => subject.courseId === course.id).map(subject =>
              <div key={subject.id}>
                {entry('subject', subject)}
                {catalog.topics.filter(topic => topic.subjectId === subject.id).map(topic =>
                  <React.Fragment key={topic.id}>{entry('topic', topic)}</React.Fragment>)}
                {catalog.enrollments.filter(item => item.subjectId === subject.id).map(item =>
                  <span key={item.studentId}>Vinculado a {students.find(student =>
                    student.studentId === item.studentId)?.alias ?? 'Demo'}</span>)}
              </div>)}
          </div>
        </article>)}
      </section>
    </>}
  </section>;
}
