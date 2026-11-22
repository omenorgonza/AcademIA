export type Course = { id: string; name: string };
export type Subject = { id: string; courseId: string; name: string };
export type Topic = { id: string; subjectId: string; name: string };
export type Enrollment = { subjectId: string; studentId: string };
export type Curriculum = { courses: Course[]; subjects: Subject[]; topics: Topic[]; enrollments: Enrollment[] };
export type Kind = 'course' | 'subject' | 'topic' | 'enrollment';

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const validNamed = (value: unknown): value is Course =>
  !!value && typeof value === 'object' && 'id' in value && typeof value.id === 'string'
  && uuid.test(value.id) && 'name' in value && typeof value.name === 'string';
const hasRef = (obj: unknown, ref: string): boolean =>
  !!obj && typeof obj === 'object' && ref in obj
  && typeof (obj as Record<string, unknown>)[ref] === 'string'
  && uuid.test((obj as Record<string, string>)[ref]);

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
    || !Array.isArray(data.topics) || !data.topics.every(value => validNamed(value) && hasRef(value, 'subjectId'))
    || !Array.isArray(data.enrollments)
    || !data.enrollments.every(value => hasRef(value, 'subjectId') && hasRef(value, 'studentId'))) {
    throw new Error('Respuesta de catálogo inválida.');
  }
  return data as Curriculum;
}

export async function createCurriculumEntry(familyId: string, kind: Kind,
  payload: Record<string, string>): Promise<string> {
  if (!uuid.test(familyId) || !(['course', 'subject', 'topic', 'enrollment'] as string[]).includes(kind)) {
    throw new Error('Petición de catálogo inválida.');
  }
  const tokenResponse = await fetch('/api/auth/curriculum-csrf', {
    credentials: 'same-origin', cache: 'no-store',
  });
  if (!tokenResponse.ok) throw new Error('No se ha podido comprobar tu sesión.');
  const tokenBody: unknown = await tokenResponse.json();
  if (!tokenBody || typeof tokenBody !== 'object' || !('token' in tokenBody)
    || typeof tokenBody.token !== 'string' || !/^[a-f0-9]{64}$/.test(tokenBody.token)) {
    throw new Error('Token de seguridad inválido.');
  }
  const response = await fetch(`/api/families/${familyId}/curriculum/${kind}`, {
    method: 'POST', credentials: 'same-origin', cache: 'no-store',
    headers: { 'Content-Type': 'application/json', 'X-Academia-CSRF': tokenBody.token },
    body: JSON.stringify(payload),
  });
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
