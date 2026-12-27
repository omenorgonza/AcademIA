export type Course = { id: string; name: string; archived: boolean };
export type Subject = { id: string; courseId: string; name: string; archived: boolean };
export type Topic = { id: string; subjectId: string; name: string; archived: boolean; validated: boolean };
export type Enrollment = { subjectId: string; studentId: string };
export type Curriculum = { courses: Course[]; subjects: Subject[]; topics: Topic[]; enrollments: Enrollment[] };
export type Kind = 'course' | 'subject' | 'topic' | 'enrollment';
export type EditableKind = 'course' | 'subject' | 'topic';
export type CurriculumChange = { name: string } | { archived: boolean } | { validated: boolean };

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const validNamed = (value: unknown): value is Course =>
  !!value && typeof value === 'object' && 'id' in value && typeof value.id === 'string'
  && uuid.test(value.id) && 'name' in value && typeof value.name === 'string'
  && (!('archived' in value) || typeof value.archived === 'boolean');
const hasRef = (obj: unknown, ref: string): boolean =>
  !!obj && typeof obj === 'object' && ref in obj
  && typeof (obj as Record<string, unknown>)[ref] === 'string'
  && uuid.test((obj as Record<string, string>)[ref]);
// Servers before SPEC-026 omit the flag: treat those entries as active.
const withFlag = <T extends { archived?: boolean }>(items: T[]): T[] =>
  items.map(item => ({ ...item, archived: item.archived === true }));

/** Active means neither the entry nor its course/subject is archived. */
export function activeSubjects(catalog: Curriculum): Subject[] {
  return catalog.subjects.filter(subject => !subject.archived
    && catalog.courses.some(course => course.id === subject.courseId && !course.archived));
}

export function activeTopics(catalog: Curriculum, subjectId: string): Topic[] {
  if (!activeSubjects(catalog).some(subject => subject.id === subjectId)) return [];
  return catalog.topics.filter(topic => topic.subjectId === subjectId && !topic.archived);
}

export async function getCurriculum(familyId: string): Promise<Curriculum> {
  if (!uuid.test(familyId)) throw new Error('Familia no válida.');
  const response = await fetch(`/api/families/${familyId}/curriculum`, {
    credentials: 'same-origin', cache: 'no-store',
  });
  if (!response.ok) throw new Error('El catálogo educativo no está disponible.');
  const body: unknown = await response.json();
  if (!body || typeof body !== 'object') throw new Error('Respuesta de catálogo inválida.');
  const data = body as Record<string, unknown>;
  if (!Array.isArray(data.courses) || !data.courses.every(validNamed)
    || !Array.isArray(data.subjects) || !data.subjects.every(value => validNamed(value) && hasRef(value, 'courseId'))
    || !Array.isArray(data.topics) || !data.topics.every(value => validNamed(value) && hasRef(value, 'subjectId')
      && (!('validated' in value) || typeof value.validated === 'boolean'))
    || !Array.isArray(data.enrollments)
    || !data.enrollments.every(value => hasRef(value, 'subjectId') && hasRef(value, 'studentId'))) {
    throw new Error('Respuesta de catálogo inválida.');
  }
  const valid = data as Curriculum;
  // SPEC-029: a topic without the flag is not validated for practice.
  const topics = withFlag(valid.topics).map(topic => ({ ...topic, validated: topic.validated === true }));
  return { courses: withFlag(valid.courses), subjects: withFlag(valid.subjects), topics, enrollments: valid.enrollments };
}

async function csrf(): Promise<string> {
  const tokenResponse = await fetch('/api/auth/curriculum-csrf', {
    credentials: 'same-origin', cache: 'no-store',
  });
  if (!tokenResponse.ok) throw new Error('No se ha podido comprobar tu sesión.');
  const tokenBody: unknown = await tokenResponse.json();
  if (!tokenBody || typeof tokenBody !== 'object' || !('token' in tokenBody)
    || typeof tokenBody.token !== 'string' || !/^[a-f0-9]{64}$/.test(tokenBody.token)) {
    throw new Error('Token de seguridad inválido.');
  }
  return tokenBody.token;
}

async function send(path: string, method: 'POST' | 'PATCH' | 'DELETE', payload?: object): Promise<Response> {
  const token = await csrf();
  const headers: Record<string, string> = { 'X-Academia-CSRF': token };
  if (payload) headers['Content-Type'] = 'application/json';
  return fetch(path, {
    method, credentials: 'same-origin', cache: 'no-store', headers,
    ...(payload ? { body: JSON.stringify(payload) } : {}),
  });
}

export async function createCurriculumEntry(familyId: string, kind: Kind,
  payload: Record<string, string>): Promise<string> {
  if (!uuid.test(familyId) || !(['course', 'subject', 'topic', 'enrollment'] as string[]).includes(kind)) {
    throw new Error('Petición de catálogo inválida.');
  }
  const response = await send(`/api/families/${familyId}/curriculum/${kind}`, 'POST', payload);
  if (!response.ok) {
    throw new Error(response.status === 409 ? 'La asignatura ya está vinculada al alumno.'
      : response.status === 400 ? 'Revisa el nombre o la referencia seleccionada.'
        : 'No tienes permiso o el catálogo no está disponible.');
  }
  const body: unknown = await response.json();
  if (!body || typeof body !== 'object' || !('id' in body)
    || typeof body.id !== 'string' || !uuid.test(body.id)) {
    throw new Error('Identificador del catálogo inválido.');
  }
  return body.id;
}

function entryPath(familyId: string, kind: EditableKind, id: string): string {
  if (!uuid.test(familyId) || !uuid.test(id) || !(['course', 'subject', 'topic'] as string[]).includes(kind)) {
    throw new Error('Petición de catálogo inválida.');
  }
  return `/api/families/${familyId}/curriculum/${kind}/${id}`;
}

/** Sends exactly one change: a new name, the archived flag or, for topics, the validated flag. */
export async function updateCurriculumEntry(familyId: string, kind: EditableKind, id: string,
  change: CurriculumChange): Promise<void> {
  if ('validated' in change && kind !== 'topic') throw new Error('Petición de catálogo inválida.');
  const payload = 'name' in change ? { name: change.name }
    : 'validated' in change ? { validated: change.validated === true } : { archived: change.archived === true };
  const response = await send(entryPath(familyId, kind, id), 'PATCH', payload);
  if (!response.ok) {
    throw new Error(response.status === 400 ? 'Revisa el nombre indicado.'
      : 'No tienes permiso o el elemento no está disponible.');
  }
}

export async function deleteCurriculumEntry(familyId: string, kind: EditableKind, id: string): Promise<void> {
  const response = await send(entryPath(familyId, kind, id), 'DELETE');
  if (!response.ok) {
    throw new Error(response.status === 409
      ? 'No se puede eliminar: tiene elementos o actividades asociadas. Puedes archivarlo.'
      : 'No tienes permiso o el elemento no está disponible.');
  }
}
