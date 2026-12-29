/** SPEC-028 client: one-time student codes and the narrow student API. Nothing is stored in the browser. */
export type StudentActivity = {
  id: string; kind: 'assignment' | 'exam'; title: string; dueDate: string; status: 'pending' | 'completed';
};
export type StudentOverview = { alias: string; activities: StudentActivity[] };
export type StudentPlanDay = { date: string; items: Array<{ id: string; title: string; estimatedMinutes: number }> };

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const code = /^[A-HJ-NP-Z2-9]{4}(-[A-HJ-NP-Z2-9]{4}){3}$/;
const date = /^\d{4}-\d{2}-\d{2}$/;
const base = { credentials: 'same-origin', cache: 'no-store' } as const;

async function csrf(path: string): Promise<string> {
  const response = await fetch(path, base);
  if (!response.ok) throw new Error('No se ha podido validar la sesión.');
  const payload: unknown = await response.json();
  if (!payload || typeof payload !== 'object' || !('token' in payload)
    || typeof payload.token !== 'string' || !/^[a-f0-9]{64}$/.test(payload.token)) {
    throw new Error('Token de seguridad inválido.');
  }
  return payload.token;
}

function accessPath(familyId: string, studentId: string): string {
  if (!uuid.test(familyId) || !uuid.test(studentId)) throw new Error('Identificador inválido.');
  return `/api/families/${familyId}/demo-students/${studentId}/access`;
}

export async function activateStudentAccess(familyId: string, studentId: string): Promise<string> {
  const path = accessPath(familyId, studentId);
  const token = await csrf('/api/auth/student-access-csrf');
  const response = await fetch(path, { ...base, method: 'POST', headers: { 'X-Academia-CSRF': token } });
  if (!response.ok) throw new Error('No se ha podido activar el acceso del alumno.');
  const payload: unknown = await response.json();
  if (!payload || typeof payload !== 'object' || !('code' in payload)
    || typeof payload.code !== 'string' || !code.test(payload.code)) {
    throw new Error('Código de acceso no válido.');
  }
  return payload.code;
}

export async function revokeStudentAccess(familyId: string, studentId: string): Promise<void> {
  const path = accessPath(familyId, studentId);
  const token = await csrf('/api/auth/student-access-csrf');
  const response = await fetch(path, { ...base, method: 'DELETE', headers: { 'X-Academia-CSRF': token } });
  if (!response.ok) throw new Error('No se ha podido revocar el acceso del alumno.');
}

export async function redeemStudentCode(input: string): Promise<void> {
  const normalized = input.replace(/\s+/g, '').toUpperCase();
  if (!/^[A-HJ-NP-Z2-9-]{16,19}$/.test(normalized)) throw new Error('El código no tiene un formato válido.');
  const response = await fetch('/api/auth/student-access', {
    ...base, method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ code: normalized }),
  });
  if (!response.ok) {
    throw new Error(response.status === 401
      ? 'Código incorrecto, caducado o ya usado. Pide uno nuevo a tu tutor.'
      : response.status === 429
        ? 'Demasiados intentos. Espera un minuto antes de volver a probar.'
        : 'No se ha podido entrar con el código.');
  }
}

function isActivity(value: unknown): value is StudentActivity {
  if (!value || typeof value !== 'object') return false;
  const item = value as Record<string, unknown>;
  return typeof item.id === 'string' && uuid.test(item.id)
    && (item.kind === 'assignment' || item.kind === 'exam') && typeof item.title === 'string'
    && typeof item.dueDate === 'string' && date.test(item.dueDate)
    && (item.status === 'pending' || item.status === 'completed');
}

export async function getStudentOverview(): Promise<StudentOverview> {
  const response = await fetch('/api/student/overview', base);
  if (!response.ok) throw new Error('Tu acceso no está activo.');
  const payload: unknown = await response.json();
  if (!payload || typeof payload !== 'object' || !('alias' in payload) || typeof payload.alias !== 'string'
    || !/^Demo [1-9][0-9]{0,2}$/.test(payload.alias) || !('activities' in payload)
    || !Array.isArray(payload.activities) || !payload.activities.every(isActivity)) {
    throw new Error('Respuesta del alumno no válida.');
  }
  return { alias: payload.alias, activities: payload.activities };
}

export async function getStudentPlan(weekStart: string): Promise<StudentPlanDay[]> {
  if (!date.test(weekStart)) throw new Error('Semana no válida.');
  const response = await fetch(`/api/student/weekly-plan?${new URLSearchParams({ weekStart })}`, base);
  if (!response.ok) throw new Error('No se pudo cargar tu plan.');
  const payload: unknown = await response.json();
  if (!payload || typeof payload !== 'object' || !('plan' in payload) || !payload.plan
    || typeof payload.plan !== 'object' || !('days' in payload.plan)
    || !Array.isArray(payload.plan.days) || payload.plan.days.length !== 7) {
    throw new Error('Plan no válido.');
  }
  return payload.plan.days as StudentPlanDay[];
}

export async function markAssignment(activityId: string, status: 'pending' | 'completed'): Promise<void> {
  if (!uuid.test(activityId) || !['pending', 'completed'].includes(status)) throw new Error('Estado inválido.');
  const token = await csrf('/api/auth/student-csrf');
  const response = await fetch(`/api/student/activities/${activityId}`, {
    ...base, method: 'PATCH',
    headers: { 'Content-Type': 'application/json', 'X-Academia-CSRF': token },
    body: JSON.stringify({ status }),
  });
  if (!response.ok) throw new Error('No se ha podido guardar el cambio.');
}
