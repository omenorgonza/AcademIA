/** SPEC-032 client: export and erasure of all the data of a Demo N profile. Nothing is kept in the browser. */
export const EXPORT_FORMAT = 'academia-student-export/1';
export type StudentExport = {
  format: typeof EXPORT_FORMAT;
  student: { id: string; alias: string };
  activities: unknown[];
  exercises: unknown[];
  accessLog: unknown[];
  [section: string]: unknown;
};

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const alias = /^Demo [1-9][0-9]{0,2}$/;
const base = { credentials: 'same-origin', cache: 'no-store' } as const;

function studentPath(familyId: string, studentId: string, suffix: string): string {
  if (!uuid.test(familyId) || !uuid.test(studentId)) throw new Error('Identificador inválido.');
  return `/api/families/${familyId}/demo-students/${studentId}/${suffix}`;
}

export function isStudentExport(value: unknown, studentId: string): value is StudentExport {
  const item = (value ?? {}) as Record<string, unknown>;
  const student = (item.student ?? {}) as Record<string, unknown>;
  return item.format === EXPORT_FORMAT && typeof student.id === 'string'
    && student.id.toLowerCase() === studentId.toLowerCase() && typeof student.alias === 'string'
    && alias.test(student.alias) && ['activities', 'exercises', 'accessLog'].every(key => Array.isArray(item[key]));
}

export async function exportStudentData(familyId: string, studentId: string): Promise<StudentExport> {
  const response = await fetch(studentPath(familyId, studentId, 'export'), base);
  if (!response.ok) throw new Error('No se han podido exportar los datos.');
  const payload: unknown = await response.json();
  if (!isStudentExport(payload, studentId)) throw new Error('Exportación no válida.');
  return payload;
}

export function exportFileName(profile: string): string {
  return `academia-${profile.toLowerCase().replace(' ', '-')}.json`;
}

/** The guardian types the alias to confirm; the server compares it with the stored profile. */
export async function eraseStudentData(familyId: string, studentId: string, confirm: string): Promise<void> {
  const path = studentPath(familyId, studentId, 'erasure');
  if (!alias.test(confirm)) throw new Error('Escribe el nombre del perfil, por ejemplo «Demo 1».');
  const tokenResponse = await fetch('/api/auth/privacy-csrf', base);
  const tokenPayload: unknown = tokenResponse.ok ? await tokenResponse.json() : null;
  const token = (tokenPayload ?? {}) as Record<string, unknown>;
  if (typeof token.token !== 'string' || !/^[a-f0-9]{64}$/.test(token.token)) {
    throw new Error('No se ha podido validar la sesión.');
  }
  const response = await fetch(path, {
    ...base, method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Academia-CSRF': token.token },
    body: JSON.stringify({ confirm }),
  });
  if (response.status === 409) throw new Error('La confirmación no coincide con el perfil.');
  if (!response.ok) throw new Error('No se han podido eliminar los datos.');
}
