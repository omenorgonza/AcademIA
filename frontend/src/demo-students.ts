export type DemoStudent = { studentId: string; alias: string };

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

async function csrf(): Promise<string> {
  const response = await fetch('/api/auth/demo-student-csrf', {
    credentials: 'same-origin', cache: 'no-store',
  });
  if (!response.ok) throw new Error('No se ha podido verificar la sesión.');
  const data: unknown = await response.json();
  if (!data || typeof data !== 'object' || !('token' in data)
    || typeof data.token !== 'string' || !/^[a-f0-9]{64}$/.test(data.token)) {
    throw new Error('Token de seguridad inválido.');
  }
  return data.token;
}

export async function listDemoStudents(familyId: string): Promise<DemoStudent[]> {
  if (!uuid.test(familyId)) throw new Error('Familia no válida.');
  const response = await fetch(`/api/families/${familyId}/demo-students`, {
    credentials: 'same-origin', cache: 'no-store',
  });
  if (!response.ok) throw new Error('Los perfiles ficticios no están disponibles.');
  const data: unknown = await response.json();
  if (!data || typeof data !== 'object' || !('students' in data)
    || !Array.isArray(data.students)
    || !data.students.every((student: unknown) =>
      student !== null && typeof student === 'object'
      && 'studentId' in student && typeof student.studentId === 'string'
      && uuid.test(student.studentId) && 'alias' in student
      && typeof student.alias === 'string' && /^Demo [1-9][0-9]{0,2}$/.test(student.alias))) {
    throw new Error('Respuesta de alumnos ficticios no válida.');
  }
  return data.students;
}

export async function addDemoStudent(familyId: string, number: number): Promise<string> {
  if (!uuid.test(familyId) || !Number.isInteger(number) || number < 1 || number > 999) {
    throw new Error('Identificador de prueba inválido.');
  }
  const token = await csrf();
  const response = await fetch(`/api/families/${familyId}/demo-students`, {
    method: 'POST', credentials: 'same-origin', cache: 'no-store',
    headers: { 'Content-Type': 'application/json', 'X-Academia-CSRF': token },
    body: JSON.stringify({ alias: `Demo ${number}`, acknowledged: true }),
  });
  if (!response.ok) throw new Error('No se ha podido crear el perfil ficticio.');
  const data: unknown = await response.json();
  if (!data || typeof data !== 'object' || !('studentId' in data)
    || typeof data.studentId !== 'string' || !uuid.test(data.studentId)) {
    throw new Error('Identificador de perfil inválido.');
  }
  return data.studentId;
}

export async function deleteDemoStudent(familyId: string, studentId: string): Promise<void> {
  if (!uuid.test(familyId) || !uuid.test(studentId)) throw new Error('Identificador inválido.');
  const token = await csrf();
  const response = await fetch(`/api/families/${familyId}/demo-students/${studentId}`, {
    method: 'DELETE', credentials: 'same-origin', cache: 'no-store',
    headers: { 'X-Academia-CSRF': token },
  });
  if (!response.ok) throw new Error('No se ha podido eliminar el perfil ficticio.');
}
