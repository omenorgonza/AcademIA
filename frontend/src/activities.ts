export type Activity = {
  id: string;
  subjectId: string;
  studentId: string;
  kind: 'assignment' | 'exam';
  title: string;
  dueDate: string;
  status: 'pending' | 'completed';
  topicId?: string | null;
  hasNote?: boolean;
};
export type ActivityEdit = { title?: string; dueDate?: string };
export const NOTE_MAX_LENGTH = 500;
export type NewActivity = Omit<Activity, 'id' | 'status'>;
const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const date = /^(?:20[2-9][0-9]|2100)-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/;

function isActivity(value: unknown): value is Activity {
  if (!value || typeof value !== 'object') return false;
  const item = value as Record<string, unknown>;
  return typeof item.id === 'string' && uuid.test(item.id)
    && typeof item.subjectId === 'string' && uuid.test(item.subjectId)
    && typeof item.studentId === 'string' && uuid.test(item.studentId)
    && (item.kind === 'assignment' || item.kind === 'exam')
    && typeof item.title === 'string'
    && typeof item.dueDate === 'string' && date.test(item.dueDate)
    && (item.status === 'pending' || item.status === 'completed')
    && (item.topicId === undefined || item.topicId === null
      || (typeof item.topicId === 'string' && uuid.test(item.topicId)))
    && (item.hasNote === undefined || typeof item.hasNote === 'boolean');
}

export async function listActivities(familyId: string): Promise<Activity[]> {
  if (!uuid.test(familyId)) throw new Error('Familia no válida.');
  const response = await fetch(`/api/families/${familyId}/activities`, {
    credentials: 'same-origin', cache: 'no-store',
  });
  if (!response.ok) throw new Error('No se pudieron consultar las actividades.');
  const payload: unknown = await response.json();
  if (!payload || typeof payload !== 'object' || !('activities' in payload)
      || !Array.isArray(payload.activities) || !payload.activities.every(isActivity)) {
    throw new Error('Respuesta de actividades inválida.');
  }
  return payload.activities;
}

async function csrf(): Promise<string> {
  const response = await fetch('/api/auth/activity-csrf', {
    credentials: 'same-origin', cache: 'no-store',
  });
  if (!response.ok) throw new Error('No se ha podido validar la sesión.');
  const payload: unknown = await response.json();
  if (!payload || typeof payload !== 'object' || !('token' in payload)
      || typeof payload.token !== 'string' || !/^[a-f0-9]{64}$/.test(payload.token)) {
    throw new Error('Token de seguridad inválido.');
  }
  return payload.token;
}

async function mutate(familyId: string, path: string, method: 'POST' | 'PATCH' | 'PUT' | 'DELETE',
  data?: Record<string, string>): Promise<void> {
  if (!uuid.test(familyId)) throw new Error('Familia no válida.');
  const token = await csrf();
  // DELETE carries no body, so it sends no JSON content type either.
  const response = await fetch(`/api/families/${familyId}/activities${path}`, {
    method, credentials: 'same-origin', cache: 'no-store',
    headers: data ? { 'Content-Type': 'application/json', 'X-Academia-CSRF': token } : { 'X-Academia-CSRF': token },
    ...(data ? { body: JSON.stringify(data) } : {}),
  });
  if (!response.ok) throw new Error(response.status === 400
    ? 'Comprueba los campos y la fecha.'
    : 'No tienes permiso o la actividad no está disponible.');
}

export async function addActivity(familyId: string, activity: NewActivity): Promise<void> {
  if (!uuid.test(activity.subjectId) || !uuid.test(activity.studentId)
      || !['assignment', 'exam'].includes(activity.kind)
      || typeof activity.title !== 'string'
      || !date.test(activity.dueDate)
      || (activity.topicId && !uuid.test(activity.topicId))) throw new Error('Datos de actividad inválidos.');
  // topicId is optional and goes last, as the API expects; omitted when no topic is chosen.
  await mutate(familyId, '', 'POST', {
    subjectId: activity.subjectId,
    studentId: activity.studentId,
    kind: activity.kind,
    title: activity.title,
    dueDate: activity.dueDate,
    ...(activity.topicId ? { topicId: activity.topicId } : {}),
  });
}

export async function setActivityStatus(familyId: string, activityId: string,
  status: 'pending' | 'completed'): Promise<void> {
  if (!uuid.test(activityId) || !['pending', 'completed'].includes(status)) {
    throw new Error('Estado de actividad inválido.');
  }
  await mutate(familyId, `/${activityId}`, 'PATCH', { status });
}

// SPEC-027: only title and date are editable; kind, subject, student and topic stay fixed.
export async function editActivity(familyId: string, activityId: string, edit: ActivityEdit): Promise<void> {
  const data: Record<string, string> = {};
  if (edit.title !== undefined) data.title = edit.title.trim();
  if (edit.dueDate !== undefined) data.dueDate = edit.dueDate;
  if (!uuid.test(activityId) || Object.keys(data).length === 0
      || (data.title !== undefined && (data.title.length < 1 || data.title.length > 100))
      || (data.dueDate !== undefined && !date.test(data.dueDate))) throw new Error('Datos de actividad inválidos.');
  await mutate(familyId, `/${activityId}`, 'PATCH', data);
}

export async function deleteActivity(familyId: string, activityId: string): Promise<void> {
  if (!uuid.test(activityId)) throw new Error('Actividad no válida.');
  await mutate(familyId, `/${activityId}`, 'DELETE');
}

export async function saveActivityNote(familyId: string, activityId: string, note: string): Promise<void> {
  const text = note.trim();
  if (!uuid.test(activityId) || text.length < 1 || text.length > NOTE_MAX_LENGTH) {
    throw new Error('La nota debe tener entre 1 y 500 caracteres.');
  }
  await mutate(familyId, `/${activityId}/note`, 'PUT', { note: text });
}

export async function getActivityNote(familyId: string, activityId: string): Promise<string> {
  if (!uuid.test(familyId) || !uuid.test(activityId)) throw new Error('Actividad no válida.');
  const response = await fetch(`/api/families/${familyId}/activities/${activityId}/note`, {
    credentials: 'same-origin', cache: 'no-store',
  });
  if (!response.ok) throw new Error('Nota no disponible.');
  const payload: unknown = await response.json();
  if (!payload || typeof payload !== 'object' || !('note' in payload) || typeof payload.note !== 'string') {
    throw new Error('Respuesta de nota inválida.');
  }
  return payload.note;
}
