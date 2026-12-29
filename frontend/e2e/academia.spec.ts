import { readFile } from 'node:fs/promises';
import { activate, audit, exitSession, tabTo } from './accessibility';
import { devices, expect, test, type Page } from '@playwright/test';

const FAMILY_A = '00000000-0000-4000-8000-000000000713';
const FAMILY_B = '00000000-0000-4000-8000-000000000714';
const RESOURCE_A = '00000000-0000-4000-8000-000000000716';
const RESOURCE_B = '00000000-0000-4000-8000-000000000717';

async function signIn(page: Page, email: string, password: string) {
  await page.goto('/');
  await page.getByLabel('Correo electrónico').fill(email);
  await page.getByLabel('Contraseña').fill(password);
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Sesión iniciada' })).toBeVisible();
}

test('@mobile anonymous visitors see demo only; API denies family context', async ({ page, request, isMobile }) => {
  await page.goto('/');
  await expect(page.getByRole('heading', { name: 'Aprender con un plan claro.' })).toBeVisible();
  await audit(page);
  const preview = page.getByRole('button', { name: 'Vista de alumno (demo)' });
  if (isMobile) await preview.tap();
  else await activate(page, preview);
  await expect(page.getByText('Demostración con datos ficticios.')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Tu plan de hoy' })).toBeVisible();
  await audit(page);
  const task = page.getByRole('checkbox').first();
  if (isMobile) await task.tap();
  else {
    await tabTo(page, task);
    await page.keyboard.press('Space');
  }
  await expect(task).toBeChecked();
  await expect((await request.get('/api/auth/families')).status()).toBe(401);
});

test('wrong credentials never grant a session', async ({ page }) => {
  await page.goto('/');
  await page.getByLabel('Correo electrónico').fill('e2e-guardian@example.invalid');
  await page.getByLabel('Contraseña').fill('Incorrect-test-password-123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page.getByRole('alert')).toContainText('No se ha podido iniciar sesión');
  await expect(page.getByRole('heading', { name: 'Sesión iniciada' })).toHaveCount(0);
});

test('guardian signs in, sees only verified family, persists reload and signs out', async ({ page }) => {
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  await expect(page.getByText('Acceso de tutor verificado')).toBeVisible();
  await expect(page.getByText(FAMILY_A).first()).toBeVisible();
  await expect(page.getByText(FAMILY_B)).toHaveCount(0);

  const own = await page.request.get(`/api/families/${FAMILY_A}/resources/${RESOURCE_A}/access`);
  expect(own.status()).toBe(200);
  expect((await own.json()).allowed).toBe(true);

  expect((await page.request.get(`/api/families/${FAMILY_B}/resources/${RESOURCE_B}/access`)).status()).toBe(404);

  await page.reload();
  await expect(page.getByText('Acceso de tutor verificado')).toBeVisible();
  await page.getByRole('button', { name: 'Cerrar sesión' }).click();
  await expect(page.getByRole('heading', { name: 'Aprender con un plan claro.' })).toBeVisible();
  expect((await page.request.get('/api/auth/families')).status()).toBe(401);
});

test('SPEC-040: logout needs the session CSRF token; guardian signs out and back in', async ({ page }) => {
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  expect((await page.request.post('/api/auth/logout')).status()).toBe(403);
  expect((await page.request.post('/api/auth/logout', { headers: { 'X-Academia-CSRF': 'f'.repeat(64) } })).status()).toBe(403);
  expect((await page.request.get('/api/auth/me')).status()).toBe(200);

  await page.getByRole('button', { name: 'Cerrar sesión' }).click();
  await expect(page.getByRole('heading', { name: 'Aprender con un plan claro.' })).toBeVisible();
  expect((await page.request.get('/api/auth/me')).status()).toBe(401);

  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  await expect(page.getByText('Acceso de tutor verificado').first()).toBeVisible();
  await page.getByRole('button', { name: 'Cerrar sesión' }).click();
  await expect(page.getByRole('heading', { name: 'Aprender con un plan claro.' })).toBeVisible();
});

test('student role comes from database, not from client-provided query', async ({ page }) => {
  await signIn(page, 'e2e-student@example.invalid', 'Student-E2E-password-123');
  await expect(page.getByText('Acceso de alumno verificado')).toBeVisible();
  await expect(page.getByText('Acceso de tutor verificado')).toHaveCount(0);

  const own = await page.request.get('/api/auth/families?role=guardian');
  expect(own.status()).toBe(200);
  expect(await own.json()).toEqual({ families: [{ familyId: FAMILY_A, role: 'student' }] });
  expect((await page.request.get(`/api/families/${FAMILY_B}/resources/${RESOURCE_B}/access`)).status()).toBe(404);
});

test('guardian creates family in React with CSRF and new verified membership', async ({ page }) => {
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  await expect(page.getByRole('heading', { name: 'Crear otra familia' })).toBeVisible();

  const noCsrf = await page.request.post('/api/families', {
    data: { displayName: 'Should not exist' },
  });
  expect(noCsrf.status()).toBe(403);

  await page.getByLabel('Alias de la familia').fill('Hogar E2E Nuevo');
  await page.getByRole('button', { name: 'Crear familia' }).click();
  await expect(page.getByText('Hogar E2E Nuevo')).toHaveCount(0);
  await expect(page.getByText('Acceso de tutor verificado')).toHaveCount(2);

  const contexts = await page.request.get('/api/auth/families');
  expect(contexts.status()).toBe(200);
  const result = await contexts.json();
  expect(result.families).toHaveLength(2);
  expect(result.families.every((context: { role: string }) => context.role === 'guardian')).toBe(true);
  expect(result.families.some((context: { familyId: string }) => context.familyId === FAMILY_A)).toBe(true);
  expect(result.families.some((context: { familyId: string }) => context.familyId !== FAMILY_A)).toBe(true);
});

test('student cannot create family even with valid session CSRF', async ({ page }) => {
  await signIn(page, 'e2e-student@example.invalid', 'Student-E2E-password-123');
  await expect(page.getByRole('heading', { name: 'Crear otra familia' })).toHaveCount(0);

  const tokenResponse = await page.request.get('/api/auth/family-creation-token');
  expect(tokenResponse.status()).toBe(200);
  const { token } = await tokenResponse.json();
  const response = await page.request.post('/api/families', {
    headers: { 'X-Academia-CSRF': token },
    data: { displayName: 'Forbidden family' },
  });
  expect(response.status()).toBe(403);
});

test('family mutation rejects invalid payload and CSRF replay', async ({ page }) => {
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  const tokenResponse = await page.request.get('/api/auth/family-creation-token');
  const { token } = await tokenResponse.json();
  const invalid = await page.request.post('/api/families', {
    headers: { 'X-Academia-CSRF': token },
    data: { displayName: '<script>alert(1)</script>' },
  });
  expect(invalid.status()).toBe(400);

  const valid = await page.request.post('/api/families', {
    headers: { 'X-Academia-CSRF': token },
    data: { displayName: 'Familia De Prueba' },
  });
  expect(valid.status()).toBe(201);

  const replay = await page.request.post('/api/families', {
    headers: { 'X-Academia-CSRF': token },
    data: { displayName: 'Duplicate Family' },
  });
  expect(replay.status()).toBe(403);

  const massAssignment = await page.request.post('/api/families', {
    headers: { 'X-Academia-CSRF': token },
    data: { displayName: 'Mass assign', role: 'guardian', userId: 'another-user' },
  });
  expect(massAssignment.status()).toBe(400);
});

test('guardian issues one-use invitation; eligible guardian accepts and receives membership', async ({ page }) => {
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  await expect(page.getByRole('heading', { name: 'Invitar a otro tutor existente' })).toBeVisible();
  await page.getByLabel('Familia de destino').selectOption(FAMILY_A);
  await page.getByLabel('Correo de otro tutor ya registrado').fill('e2e-second-guardian@example.invalid');
  await page.getByRole('button', { name: 'Generar invitación' }).click();
  const secret = await page.locator('code').filter({ hasText: /^[0-9a-f]{64}$/ }).textContent();
  expect(secret).toMatch(/^[0-9a-f]{64}$/);
  await page.getByRole('button', { name: 'Cerrar sesión' }).click();

  await signIn(page, 'e2e-second-guardian@example.invalid', 'Second-Guardian-E2E-123');
  await expect(page.getByText(FAMILY_A)).toHaveCount(0);
  await page.getByLabel('Código recibido').fill(secret!);
  await page.getByRole('button', { name: 'Aceptar invitación' }).click();
  await expect(page.getByText(FAMILY_A).first()).toBeVisible();

  const membership = await page.request.get('/api/auth/families');
  expect((await membership.json()).families).toEqual([
    { familyId: FAMILY_A, role: 'guardian' }, { familyId: FAMILY_B, role: 'guardian' },
  ]);

  const csrf = await page.request.get('/api/auth/guardian-invitation-token');
  const { token } = await csrf.json();
  const replay = await page.request.post('/api/guardian-invitations/accept', {
    headers: { 'X-Academia-CSRF': token },
    data: { invitationToken: secret },
  });
  expect(replay.status()).toBe(404);
});

test('student cannot issue or accept guardian invitations', async ({ page }) => {
  await signIn(page, 'e2e-student@example.invalid', 'Student-E2E-password-123');
  await expect(page.getByRole('heading', { name: 'Invitar a otro tutor existente' })).toHaveCount(0);
  const csrf = await page.request.get('/api/auth/guardian-invitation-token');
  const { token } = await csrf.json();
  const attempt = await page.request.post(`/api/families/${FAMILY_A}/guardian-invitations`, {
    headers: { 'X-Academia-CSRF': token },
    data: { email: 'e2e-second-guardian@example.invalid' },
  });
  expect(attempt.status()).toBe(404);
});

test('invitation mutation denies missing CSRF and foreign family issuer', async ({ page }) => {
  // Previous acceptance granted the secondary guardian access to FAMILY_A.
  // The original guardian still has no membership in FAMILY_B.
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  const withoutCsrf = await page.request.post(`/api/families/${FAMILY_A}/guardian-invitations`, {
    data: { email: 'e2e-second-guardian@example.invalid' },
  });
  expect(withoutCsrf.status()).toBe(403);

  const csrf = await page.request.get('/api/auth/guardian-invitation-token');
  const { token } = await csrf.json();
  const foreign = await page.request.post(`/api/families/${FAMILY_B}/guardian-invitations`, {
    headers: { 'X-Academia-CSRF': token },
    data: { email: 'e2e-second-guardian@example.invalid' },
  });
  expect(foreign.status()).toBe(404);
});

test('guardian creates and deletes synthetic student with explicit acknowledgement', async ({ page }) => {
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  await expect(page.getByRole('heading', { name: 'Perfiles de alumnos ficticios (desarrollo)' })).toBeVisible();
  await page.getByLabel('Familia para pruebas').selectOption(FAMILY_A);
  await page.getByLabel('Número ficticio (1–999)').fill('17');
  await expect(page.getByRole('button', { name: 'Crear perfil ficticio' })).toBeDisabled();
  await page.getByLabel(/Confirmo que no se usarán nombres/).check();
  await page.getByRole('button', { name: 'Crear perfil ficticio' }).click();

  const item = page.getByRole('article').filter({ hasText: 'Demo 17' });
  await expect(item).toBeVisible();
  const list = await page.request.get(`/api/families/${FAMILY_A}/demo-students`);
  expect(list.status()).toBe(200);
  const record = (await list.json()).students.find((student: { alias: string }) => student.alias === 'Demo 17');
  expect(record.studentId).toMatch(/^[0-9a-f-]{36}$/);

  const tokenResponse = await page.request.get('/api/auth/demo-student-csrf');
  const { token } = await tokenResponse.json();
  const crossFamily = await page.request.delete(`/api/families/${FAMILY_B}/demo-students/${record.studentId}`, {
    headers: { 'X-Academia-CSRF': token },
  });
  expect(crossFamily.status()).toBe(404);

  // exact: SPEC-032 adds «Eliminar todos los datos de Demo 17» to the same profile.
  await item.getByRole('button', { name: 'Eliminar', exact: true }).click();
  await expect(item).toHaveCount(0);
  const after = await page.request.get(`/api/families/${FAMILY_A}/demo-students`);
  expect((await after.json()).students).toEqual([]);
});

test('student cannot create synthetic profiles with a valid CSRF token', async ({ page }) => {
  await signIn(page, 'e2e-student@example.invalid', 'Student-E2E-password-123');
  await expect(page.getByRole('heading', { name: 'Perfiles de alumnos ficticios (desarrollo)' })).toHaveCount(0);
  const tokenResponse = await page.request.get('/api/auth/demo-student-csrf');
  const { token } = await tokenResponse.json();
  const attempted = await page.request.post(`/api/families/${FAMILY_A}/demo-students`, {
    headers: { 'X-Academia-CSRF': token },
    data: { alias: 'Demo 3', acknowledged: true },
  });
  expect(attempted.status()).toBe(404);
  expect((await page.request.get(`/api/families/${FAMILY_A}/demo-students`)).status()).toBe(404);
});

test('synthetic student mutation forbids missing CSRF, personal names and unacknowledged consent', async ({ page }) => {
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');

  const noCsrf = await page.request.post(`/api/families/${FAMILY_A}/demo-students`, {
    data: { alias: 'Demo 1', acknowledged: true },
  });
  expect(noCsrf.status()).toBe(403);

  const csrfResponse = await page.request.get('/api/auth/demo-student-csrf');
  const { token } = await csrfResponse.json();

  const personal = await page.request.post(`/api/families/${FAMILY_A}/demo-students`, {
    headers: { 'X-Academia-CSRF': token },
    data: { alias: 'Nombre real', acknowledged: true },
  });
  expect(personal.status()).toBe(400);

  const notAcknowledged = await page.request.post(`/api/families/${FAMILY_A}/demo-students`, {
    headers: { 'X-Academia-CSRF': token },
    data: { alias: 'Demo 1', acknowledged: false },
  });
  expect(notAcknowledged.status()).toBe(400);

  const massAssignment = await page.request.post(`/api/families/${FAMILY_A}/demo-students`, {
    headers: { 'X-Academia-CSRF': token },
    data: { alias: 'Demo 1', acknowledged: true, userId: 'other-user', role: 'student' },
  });
  expect(massAssignment.status()).toBe(400);
});

test('guardian builds course subject topic and links a synthetic student through React', async ({ page }) => {
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  await expect(page.getByRole('heading', { name: 'Catálogo educativo familiar (demostración)' })).toBeVisible();

  // A synthetic student must exist before enrollment.
  await page.getByLabel('Familia para pruebas').selectOption(FAMILY_A);
  await page.getByLabel('Número ficticio (1–999)').fill('181');
  await page.getByLabel(/Confirmo que no se usarán nombres/).check();
  await page.getByRole('button', { name: 'Crear perfil ficticio' }).click();
  await expect(page.getByRole('article').filter({ hasText: 'Demo 181' })).toBeVisible();

  await page.getByLabel('Familia del catálogo').selectOption(FAMILY_A);
  await page.getByLabel('Nombre del curso').fill('2 ESO');
  await page.getByRole('button', { name: 'Añadir curso' }).click();
  await expect(page.getByRole('heading', { name: 'Cursos y temarios guardados' })).toBeVisible();
  await page.getByLabel('Curso para la asignatura').selectOption({ label: '2 ESO' });
  await page.getByLabel('Nombre de la asignatura').fill('Matemáticas');
  await page.getByRole('button', { name: 'Añadir asignatura' }).click();
  await page.getByLabel('Asignatura para el tema').selectOption({ label: 'Matemáticas' });
  await page.getByLabel('Nombre del tema').fill('Fracciones');
  await page.getByRole('button', { name: 'Añadir tema' }).click();
  await page.getByLabel('Perfil ficticio para asignatura').selectOption({ label: 'Demo 181' });
  await page.getByRole('button', { name: 'Vincular asignatura a Demo' }).click();

  const view = page.getByRole('region', { name: 'Cursos y temarios guardados' });
  await expect(view.getByText('2 ESO')).toBeVisible();
  await expect(view.getByText('Matemáticas')).toBeVisible();
  await expect(view.getByText('Fracciones')).toBeVisible();
  await expect(view.getByText('Vinculado a Demo 181')).toBeVisible();

  const response = await page.request.get(`/api/families/${FAMILY_A}/curriculum`);
  expect(response.status()).toBe(200);
  const catalog = await response.json();
  expect(catalog.courses.some((course: { name: string }) => course.name === '2 ESO')).toBe(true);
  expect(catalog.subjects.some((subject: { name: string }) => subject.name === 'Matemáticas')).toBe(true);
  expect(catalog.topics.some((topic: { name: string }) => topic.name === 'Fracciones')).toBe(true);
  expect(catalog.enrollments.length).toBeGreaterThan(0);

  await page.reload();
  await page.getByLabel('Familia del catálogo').selectOption(FAMILY_A);
  await expect(page.getByRole('region', { name: 'Cursos y temarios guardados' }).getByText('Fracciones')).toBeVisible();
});

test('curriculum endpoint denies students, missing CSRF and foreign family access', async ({ page }) => {
  await signIn(page, 'e2e-student@example.invalid', 'Student-E2E-password-123');
  await expect(page.getByRole('heading', { name: 'Catálogo educativo familiar (demostración)' })).toHaveCount(0);
  expect((await page.request.get(`/api/families/${FAMILY_A}/curriculum`)).status()).toBe(404);
  const studentToken = await page.request.get('/api/auth/curriculum-csrf');
  const { token } = await studentToken.json();
  const studentPost = await page.request.post(`/api/families/${FAMILY_A}/curriculum/course`, {
    headers: { 'X-Academia-CSRF': token }, data: { name: 'Una asignatura inventada' },
  });
  expect(studentPost.status()).toBe(404);

  await page.getByRole('button', { name: 'Cerrar sesión' }).click();
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  expect((await page.request.get(`/api/families/${FAMILY_B}/curriculum`)).status()).toBe(404);
  expect((await page.request.post(`/api/families/${FAMILY_A}/curriculum/course`, {
    data: { name: 'Sin CSRF' },
  })).status()).toBe(403);

  const csrf = await page.request.get('/api/auth/curriculum-csrf');
  const { token: valid } = await csrf.json();
  expect((await page.request.post(`/api/families/${FAMILY_A}/curriculum/course`, {
    headers: { 'X-Academia-CSRF': valid },
    data: { name: '<script>alert(1)</script>' },
  })).status()).toBe(400);
  expect((await page.request.post(`/api/families/${FAMILY_A}/curriculum/course`, {
    headers: { 'X-Academia-CSRF': valid },
    data: { name: 'Curso', role: 'guardian' },
  })).status()).toBe(400);
});

test('guardian creates and completes assignment and exam end-to-end with persisted status', async ({ page }) => {
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');

  const demoCsrf = await page.request.get('/api/auth/demo-student-csrf');
  const demoToken = (await demoCsrf.json()).token;
  const demo = await page.request.post(`/api/families/${FAMILY_A}/demo-students`, {
    headers: { 'X-Academia-CSRF': demoToken },
    data: { alias: 'Demo 191', acknowledged: true },
  });
  expect(demo.status()).toBe(201);
  const studentId = (await demo.json()).studentId as string;

  async function addCatalog(kind: 'course' | 'subject' | 'enrollment', data: Record<string, string>) {
    const csrf = await page.request.get('/api/auth/curriculum-csrf');
    const token = (await csrf.json()).token;
    const response = await page.request.post(`/api/families/${FAMILY_A}/curriculum/${kind}`, {
      headers: { 'X-Academia-CSRF': token }, data,
    });
    expect(response.status()).toBe(201);
    return (await response.json()).id as string;
  }

  const courseId = await addCatalog('course', { name: 'ESO E2E 19' });
  const subjectId = await addCatalog('subject', { courseId, name: 'Química E2E' });
  await addCatalog('enrollment', { subjectId, studentId });

  await page.getByLabel('Familia de actividades').selectOption(FAMILY_A);
  await expect(page.getByRole('heading', { name: 'Deberes y exámenes (demostración)' })).toBeVisible();
  await page.getByLabel('Asignatura', { exact: true }).selectOption({ label: 'Química E2E' });
  await page.getByLabel('Perfil ficticio inscrito').selectOption({ label: 'Demo 191' });
  await page.getByLabel('Título de actividad').fill('Resolver problemas de química');
  await page.getByLabel('Fecha de entrega o examen').fill('2027-03-17');
  await page.getByRole('button', { name: 'Añadir actividad' }).click();

  const saved = page.getByRole('region', { name: 'Actividades guardadas' });
  const assignment = saved.getByRole('article').filter({ hasText: 'Resolver problemas de química' });
  await expect(assignment.getByText('Pendiente')).toBeVisible();
  await assignment.getByRole('button', { name: 'Marcar realizada' }).click();
  await expect(assignment.getByText('Realizada')).toBeVisible();
  await assignment.getByRole('button', { name: 'Marcar pendiente' }).click();
  await expect(assignment.getByText('Pendiente')).toBeVisible();

  await page.getByLabel('Tipo de actividad').selectOption('exam');
  await page.getByLabel('Título de actividad').fill('Examen de química');
  await page.getByRole('button', { name: 'Añadir actividad' }).click();
  await expect(saved.getByText('Examen de química')).toBeVisible();

  const api = await page.request.get(`/api/families/${FAMILY_A}/activities`);
  expect(api.status()).toBe(200);
  const records = (await api.json()).activities as Array<{ title: string; status: string; kind: string }>;
  expect(records.find(row => row.title === 'Resolver problemas de química')?.status).toBe('pending');
  expect(records.find(row => row.title === 'Examen de química')?.kind).toBe('exam');

  await page.reload();
  await page.getByLabel('Familia de actividades').selectOption(FAMILY_A);
  await expect(page.getByRole('region', { name: 'Actividades guardadas' }).getByText('Examen de química')).toBeVisible();
});

test('student and foreign-family guardians cannot access activity data; mutations require CSRF', async ({ page }) => {
  await signIn(page, 'e2e-student@example.invalid', 'Student-E2E-password-123');
  await expect(page.getByRole('heading', { name: 'Deberes y exámenes (demostración)' })).toHaveCount(0);
  expect((await page.request.get(`/api/families/${FAMILY_A}/activities`)).status()).toBe(404);
  const csrf = await page.request.get('/api/auth/activity-csrf');
  const token = (await csrf.json()).token;
  expect((await page.request.post(`/api/families/${FAMILY_A}/activities`, {
    headers: { 'X-Academia-CSRF': token },
    data: { subjectId: RESOURCE_A, studentId: RESOURCE_A, kind: 'exam',
      title: 'Unauthorized exam', dueDate: '2027-03-17' },
  })).status()).toBe(404);

  await page.getByRole('button', { name: 'Cerrar sesión' }).click();
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');
  expect((await page.request.get(`/api/families/${FAMILY_B}/activities`)).status()).toBe(404);
  const withoutCsrf = await page.request.post(`/api/families/${FAMILY_A}/activities`, {
    data: { subjectId: RESOURCE_A, studentId: RESOURCE_A, kind: 'assignment',
      title: 'No token', dueDate: '2027-03-17' },
  });
  expect(withoutCsrf.status()).toBe(403);

  const newToken = (await (await page.request.get('/api/auth/activity-csrf')).json()).token;
  const invalid = await page.request.post(`/api/families/${FAMILY_A}/activities`, {
    headers: { 'X-Academia-CSRF': newToken },
    data: { subjectId: RESOURCE_A, studentId: RESOURCE_A, kind: 'exam',
      title: 'Invalid date', dueDate: '2027-02-30' },
  });
  expect(invalid.status()).toBe(400);
  const massAssignment = await page.request.post(`/api/families/${FAMILY_A}/activities`, {
    headers: { 'X-Academia-CSRF': newToken },
    data: { subjectId: RESOURCE_A, studentId: RESOURCE_A, kind: 'exam',
      title: 'Untrusted actor', dueDate: '2027-03-17', role: 'guardian' },
  });
  expect(massAssignment.status()).toBe(400);
});

test('SPEC-028: guardian activates access, student marks homework, guardian sees it and revokes', async ({ page, browser }) => {
  // Random Demo N keeps a CI retry from colliding with the first attempt's rows.
  const n = 200 + Math.floor(Math.random() * 700);
  const title = `Deber de fracciones ${n}`;
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');

  async function post(csrfPath: string, path: string, data: Record<string, unknown>) {
    const token = (await (await page.request.get(csrfPath)).json()).token;
    const response = await page.request.post(path, { headers: { 'X-Academia-CSRF': token }, data });
    expect(response.status()).toBe(201);
    return response.json();
  }
  const { studentId } = await post('/api/auth/demo-student-csrf', `/api/families/${FAMILY_A}/demo-students`,
    { alias: `Demo ${n}`, acknowledged: true });
  const course = await post('/api/auth/curriculum-csrf', `/api/families/${FAMILY_A}/curriculum/course`, { name: `Curso ${n}` });
  const subject = await post('/api/auth/curriculum-csrf', `/api/families/${FAMILY_A}/curriculum/subject`,
    { courseId: course.id, name: `Mates ${n}` });
  await post('/api/auth/curriculum-csrf', `/api/families/${FAMILY_A}/curriculum/enrollment`, { subjectId: subject.id, studentId });
  const activity = await post('/api/auth/activity-csrf', `/api/families/${FAMILY_A}/activities`,
    { subjectId: subject.id, studentId, kind: 'assignment', title, dueDate: '2099-12-31' });

  await page.getByLabel('Familia para pruebas').selectOption(FAMILY_A);
  const demo = page.getByRole('article').filter({ hasText: `Demo ${n}` });
  await demo.getByRole('button', { name: 'Activar acceso del alumno' }).click();
  const code = (await demo.getByLabel('Código de acceso del alumno').textContent()) ?? '';
  expect(code).toMatch(/^[A-HJ-NP-Z2-9]{4}(-[A-HJ-NP-Z2-9]{4}){3}$/);

  const studentContext = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' });
  const replayContext = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' });
  try {
    const student = await studentContext.newPage();
    await student.goto('/');
    await student.getByLabel('Código de acceso del alumno').fill(code);
    await student.getByRole('button', { name: 'Entrar como alumno' }).click();
    await expect(student.getByRole('heading', { name: `Hola, Demo ${n}` })).toBeVisible();
    await expect(student.getByRole('region', { name: 'Tu plan de esta semana' }).getByText(title)).toBeVisible();

    const own = student.getByRole('region', { name: 'Tus deberes y exámenes' })
      .getByRole('article').filter({ hasText: title });
    await activate(student, own.getByRole('button', { name: 'Marcar como hecho' }));
    await expect(own.getByText('Hecho', { exact: true })).toBeVisible();
    await expect(own.getByRole('button', { name: 'Marcar pendiente' })).toBeFocused();

    // One-time code, tutor actions and CSRF-less mutations are all refused.
    expect((await replayContext.request.post('/api/auth/student-access', { data: { code } })).status()).toBe(401);
    expect((await student.request.get(`/api/families/${FAMILY_A}/activities`)).status()).toBe(404);
    expect((await student.request.get(`/api/families/${FAMILY_A}/demo-students`)).status()).toBe(404);
    expect((await student.request.patch(`/api/student/activities/${activity.id}`,
      { data: { status: 'pending' } })).status()).toBe(403);

    await page.getByLabel('Familia de actividades').selectOption(FAMILY_A);
    const saved = page.getByRole('region', { name: 'Actividades guardadas' }).getByRole('article').filter({ hasText: title });
    await expect(saved.getByText('Realizada')).toBeVisible();

    await demo.getByRole('button', { name: 'Revocar acceso' }).click();
    await expect(demo.getByRole('status')).toContainText('Acceso revocado');
    expect((await student.request.get('/api/student/overview')).status()).toBe(401);
    await student.reload();
    await expect(student.getByRole('heading', { name: 'Aprender con un plan claro.' })).toBeVisible();
  } finally {
    await studentContext.close();
    await replayContext.close();
  }
});

test('SPEC-026: guardian edits and archives a topic; selector hides it and the old activity stays', async ({ page }) => {
  const n = 200 + Math.floor(Math.random() * 700);
  const title = `Deber SPEC26 ${n}`;
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');

  async function post(csrfPath: string, path: string, data: Record<string, unknown>) {
    const token = (await (await page.request.get(csrfPath)).json()).token;
    const response = await page.request.post(path, { headers: { 'X-Academia-CSRF': token }, data });
    expect(response.status()).toBe(201);
    return response.json();
  }
  const catalog = `/api/families/${FAMILY_A}/curriculum`;
  const { studentId } = await post('/api/auth/demo-student-csrf', `/api/families/${FAMILY_A}/demo-students`,
    { alias: `Demo ${n}`, acknowledged: true });
  const course = await post('/api/auth/curriculum-csrf', `${catalog}/course`, { name: `Curso SPEC26 ${n}` });
  const subject = await post('/api/auth/curriculum-csrf', `${catalog}/subject`,
    { courseId: course.id, name: `Lengua SPEC26 ${n}` });
  const topic = await post('/api/auth/curriculum-csrf', `${catalog}/topic`, { subjectId: subject.id, name: `Tema ${n}` });
  await post('/api/auth/curriculum-csrf', `${catalog}/topic`, { subjectId: subject.id, name: `Tema libre ${n}` });
  await post('/api/auth/curriculum-csrf', `${catalog}/enrollment`, { subjectId: subject.id, studentId });
  await post('/api/auth/activity-csrf', `/api/families/${FAMILY_A}/activities`,
    { subjectId: subject.id, studentId, kind: 'assignment', title, dueDate: '2099-12-30', topicId: topic.id });

  // Open Actividades first with the topic selected, so the panel holds a catalog copy.
  await page.getByLabel('Familia de actividades').selectOption(FAMILY_A);
  await page.getByLabel('Asignatura', { exact: true }).selectOption({ label: `Lengua SPEC26 ${n}` });
  const topics = page.getByLabel('Tema (opcional)', { exact: true });
  await topics.selectOption({ label: `Tema ${n}` });

  // Edit and archive the topic through React.
  await page.getByLabel('Familia del catálogo').selectOption(FAMILY_A);
  const view = page.getByRole('region', { name: 'Cursos y temarios guardados' });
  await view.getByRole('button', { name: `Editar tema Tema ${n}`, exact: true }).click();
  await view.getByLabel(`Nuevo nombre para Tema ${n}`).fill(`Tema editado ${n}`);
  await view.getByRole('button', { name: 'Guardar nombre' }).click();
  await expect(view.getByText(`Tema editado ${n}`, { exact: true })).toBeVisible();
  await view.getByRole('button', { name: `Archivar tema Tema editado ${n}`, exact: true }).click();
  await expect(view.getByText(`Tema editado ${n} (archivado)`, { exact: true })).toBeVisible();

  // Deleting a topic used by an activity is refused (409) and nothing disappears.
  await view.getByRole('button', { name: `Eliminar tema Tema editado ${n}`, exact: true }).click();
  await expect(page.getByRole('region', { name: 'Catálogo educativo familiar (demostración)' })
    .getByRole('alert')).toContainText('No se puede eliminar');
  await expect(view.getByText(`Tema editado ${n} (archivado)`, { exact: true })).toBeVisible();

  // Without reselecting the family, the selector drops the archived topic and clears the choice.
  await expect(page.getByLabel('Asignatura', { exact: true })).toHaveValue(subject.id);
  await expect(topics).toHaveValue('');
  await expect(topics.locator('option', { hasText: `Tema libre ${n}` })).toHaveCount(1);
  await expect(topics.locator('option', { hasText: `Tema editado ${n}` })).toHaveCount(0);
  const saved = page.getByRole('region', { name: 'Actividades guardadas' }).getByRole('article').filter({ hasText: title });
  await expect(saved).toBeVisible();
  await expect(saved.getByText(`Tema: Tema editado ${n} (archivado)`)).toBeVisible();

  const listed = await (await page.request.get(`/api/families/${FAMILY_A}/activities`)).json();
  expect(listed.activities.find((row: { title: string }) => row.title === title)?.topicId).toBe(topic.id);
  const token = (await (await page.request.get('/api/auth/activity-csrf')).json()).token;
  expect((await page.request.post(`/api/families/${FAMILY_A}/activities`, {
    headers: { 'X-Academia-CSRF': token },
    data: { subjectId: subject.id, studentId, kind: 'exam', title: `Nuevo ${n}`, dueDate: '2099-12-30', topicId: topic.id },
  })).status()).toBe(404);
});

test('SPEC-027: guardian creates an exam, edits its date, adds an encrypted note and sees it after reload', async ({ page }) => {
  const n = 200 + Math.floor(Math.random() * 700);
  const title = `Examen SPEC27 ${n}`;
  const note = `Nota ${n}: 8,5 sobre 10`;
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');

  async function post(csrfPath: string, path: string, data: Record<string, unknown>) {
    const token = (await (await page.request.get(csrfPath)).json()).token;
    const response = await page.request.post(path, { headers: { 'X-Academia-CSRF': token }, data });
    expect(response.status()).toBe(201);
    return response.json();
  }
  const catalog = `/api/families/${FAMILY_A}/curriculum`;
  const { studentId } = await post('/api/auth/demo-student-csrf', `/api/families/${FAMILY_A}/demo-students`,
    { alias: `Demo ${n}`, acknowledged: true });
  const course = await post('/api/auth/curriculum-csrf', `${catalog}/course`, { name: `Curso SPEC27 ${n}` });
  const subject = await post('/api/auth/curriculum-csrf', `${catalog}/subject`,
    { courseId: course.id, name: `Física SPEC27 ${n}` });
  await post('/api/auth/curriculum-csrf', `${catalog}/enrollment`, { subjectId: subject.id, studentId });

  // Create the exam through React.
  await page.getByLabel('Familia de actividades').selectOption(FAMILY_A);
  await page.getByLabel('Asignatura', { exact: true }).selectOption({ label: `Física SPEC27 ${n}` });
  await page.getByLabel('Perfil ficticio inscrito').selectOption({ label: `Demo ${n}` });
  await page.getByLabel('Tipo de actividad').selectOption('exam');
  await page.getByLabel('Título de actividad').fill(title);
  await page.getByLabel('Fecha de entrega o examen').fill('2099-11-10');
  await page.getByRole('button', { name: 'Añadir actividad' }).click();
  const saved = page.getByRole('region', { name: 'Actividades guardadas' });
  const exam = saved.getByRole('article').filter({ hasText: title });
  await expect(exam.getByText('Examen · 2099-11-10')).toBeVisible();

  // Edit its date, then add the note.
  await exam.getByRole('button', { name: `Editar actividad ${title}`, exact: true }).click();
  await exam.getByLabel('Nueva fecha').fill('2099-11-24');
  await exam.getByRole('button', { name: 'Guardar cambios' }).click();
  await expect(exam.getByText('Examen · 2099-11-24')).toBeVisible();
  await exam.getByRole('button', { name: `Nota de ${title}`, exact: true }).click();
  await exam.getByLabel('Nota del tutor (se guarda cifrada)').fill(note);
  await exam.getByRole('button', { name: 'Guardar nota' }).click();
  await expect(exam.getByText(`Nota del tutor: ${note}`)).toBeVisible();

  // After a reload both changes come back from PostgreSQL.
  await page.reload();
  await page.getByLabel('Familia de actividades').selectOption(FAMILY_A);
  const reloaded = page.getByRole('region', { name: 'Actividades guardadas' }).getByRole('article').filter({ hasText: title });
  await expect(reloaded.getByText('Examen · 2099-11-24')).toBeVisible();
  await expect(reloaded.getByText(`Nota del tutor: ${note}`)).toBeVisible();

  // The list only flags the note; reading or writing it needs the owner family and CSRF.
  const listed = await (await page.request.get(`/api/families/${FAMILY_A}/activities`)).json();
  const row = listed.activities.find((item: { title: string }) => item.title === title);
  expect(row.hasNote).toBe(true);
  expect(JSON.stringify(row)).not.toContain('8,5');
  expect((await page.request.put(`/api/families/${FAMILY_A}/activities/${row.id}/note`,
    { data: { note: 'Sin token' } })).status()).toBe(403);
  expect((await page.request.get(`/api/families/${FAMILY_B}/activities/${row.id}/note`)).status()).toBe(404);

  // Two-step delete removes the exam and its note.
  await reloaded.getByRole('button', { name: `Eliminar actividad ${title}`, exact: true }).click();
  await reloaded.getByRole('button', { name: 'Confirmar borrado' }).click();
  await expect(page.getByRole('region', { name: 'Actividades guardadas' }).getByRole('article')
    .filter({ hasText: title })).toHaveCount(0);
  expect((await page.request.get(`/api/families/${FAMILY_A}/activities/${row.id}/note`)).status()).toBe(404);
});

test('SPEC-029: student practises a validated topic and sees formative feedback; unvalidated is refused', async ({ page, browser }) => {
  const n = 200 + Math.floor(Math.random() * 700);
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');

  async function post(csrfPath: string, path: string, data?: Record<string, unknown>) {
    const token = (await (await page.request.get(csrfPath)).json()).token;
    const response = await page.request.post(path, { headers: { 'X-Academia-CSRF': token }, data });
    expect(response.status()).toBe(201);
    return response.json();
  }
  const catalog = `/api/families/${FAMILY_A}/curriculum`;
  const { studentId } = await post('/api/auth/demo-student-csrf', `/api/families/${FAMILY_A}/demo-students`,
    { alias: `Demo ${n}`, acknowledged: true });
  const course = await post('/api/auth/curriculum-csrf', `${catalog}/course`, { name: `Curso SPEC29 ${n}` });
  const subject = await post('/api/auth/curriculum-csrf', `${catalog}/subject`, { courseId: course.id, name: `Mates ${n}` });
  const taught = await post('/api/auth/curriculum-csrf', `${catalog}/topic`, { subjectId: subject.id, name: `Proporciones ${n}` });
  const pending = await post('/api/auth/curriculum-csrf', `${catalog}/topic`, { subjectId: subject.id, name: `Pendiente ${n}` });
  await post('/api/auth/curriculum-csrf', `${catalog}/enrollment`, { subjectId: subject.id, studentId });

  // The guardian marks one topic as taught and validated through React.
  await page.getByLabel('Familia del catálogo').selectOption(FAMILY_A);
  const view = page.getByRole('region', { name: 'Cursos y temarios guardados' });
  await view.getByRole('button', { name: `Validar tema Proporciones ${n}`, exact: true }).click();
  await expect(view.getByText(`Proporciones ${n} (validado)`, { exact: true })).toBeVisible();
  const { code } = await post('/api/auth/student-access-csrf', `/api/families/${FAMILY_A}/demo-students/${studentId}/access`);

  const studentContext = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' });
  try {
    const student = await studentContext.newPage();
    await student.goto('/');
    await student.getByLabel('Código de acceso del alumno').fill(code);
    await student.getByRole('button', { name: 'Entrar como alumno' }).click();
    await expect(student.getByRole('heading', { name: `Hola, Demo ${n}` })).toBeVisible();

    const practice = student.getByRole('region', { name: 'Practicar' });
    const topics = practice.getByLabel('Tema para practicar');
    await expect(topics.locator('option', { hasText: `Pendiente ${n}` })).toHaveCount(0);
    await topics.selectOption({ label: `Mates ${n} · Proporciones ${n}` });
    await practice.getByRole('button', { name: 'Pedir ejercicio' }).click();

    const exercise = practice.getByRole('article', { name: `Ejercicio de Proporciones ${n}` });
    await expect(exercise.getByText(`«Proporciones ${n}»`)).toBeVisible();
    await exercise.getByLabel('Tu respuesta').fill(
      'Una proporción compara dos cantidades que cambian a la vez. Por ejemplo, 2 lápices cuestan 4 euros y 4 lápices cuestan 8.');
    await exercise.getByRole('button', { name: 'Enviar respuesta' }).click();
    await expect(exercise.getByText('Corrección formativa')).toBeVisible();
    await expect(exercise.getByRole('list', { name: 'Criterios de la corrección' }).getByRole('listitem')).toHaveCount(3);
    await expect(exercise.getByRole('button', { name: 'Enviar respuesta' })).toHaveCount(0);

    // A topic that is not validated is refused by the API even with a valid student CSRF token.
    const token = (await (await student.request.get('/api/auth/student-csrf')).json()).token;
    expect((await student.request.post('/api/student/exercises', {
      headers: { 'X-Academia-CSRF': token }, data: { topicId: pending.id },
    })).status()).toBe(404);
    expect((await student.request.get(`/api/families/${FAMILY_A}/demo-students/${studentId}/exercises`)).status()).toBe(404);

    // The guardian of the family reads the answer and its feedback.
    const seen = await (await page.request.get(`/api/families/${FAMILY_A}/demo-students/${studentId}/exercises`)).json();
    expect(seen.exercises[0].status).toBe('answered');
    expect(seen.exercises[0].feedback.criteria).toHaveLength(3);

    // A pending exercise is voided once the guardian retires the validation: no answer form is offered.
    await topics.selectOption({ label: `Mates ${n} · Proporciones ${n}` });
    await practice.getByRole('button', { name: 'Pedir ejercicio' }).click();
    await expect(practice.getByRole('button', { name: 'Enviar respuesta' })).toHaveCount(1);
    const retireToken = (await (await page.request.get('/api/auth/curriculum-csrf')).json()).token;
    expect((await page.request.patch(`${catalog}/topic/${taught.id}`, {
      headers: { 'X-Academia-CSRF': retireToken }, data: { validated: false },
    })).status()).toBe(200);
    await student.reload();
    await expect(practice.getByText(/Ejercicio anulado/)).toHaveCount(1);
    await expect(practice.getByRole('button', { name: 'Enviar respuesta' })).toHaveCount(0);
    await expect(practice.getByText('Corrección formativa')).toHaveCount(1);
  } finally {
    await studentContext.close();
  }
});

test('@mobile SPEC-030: SPEC-037 V1: homework, practice and guardian review persist for the student', async ({ page, browser, isMobile, baseURL }, testInfo) => {
  test.setTimeout(90_000);
  const n = (isMobile ? 960 : 950) + testInfo.retry;
  const comment = `Revisión ${n}: buen ejemplo, pero explica qué se mantiene constante.`;
  await page.goto('/');
  await tabTo(page, page.getByLabel('Correo electrónico'));
  await page.keyboard.type('e2e-guardian@example.invalid');
  await tabTo(page, page.getByLabel('Contraseña'));
  await page.keyboard.type('Guardian-E2E-password-123');
  await activate(page, page.getByRole('button', { name: 'Entrar', exact: true }));
  await expect(page.getByRole('heading', { name: 'Sesión iniciada' })).toBeFocused();
  await expect(page.getByLabel('Familia para pruebas')).toBeVisible();
  await audit(page);

  async function post(csrfPath: string, path: string, data?: Record<string, unknown>) {
    const token = (await (await page.request.get(csrfPath)).json()).token;
    const response = await page.request.post(path, { headers: { 'X-Academia-CSRF': token }, data });
    expect(response.status()).toBe(201);
    return response.json();
  }
  const catalog = `/api/families/${FAMILY_A}/curriculum`;
  const { studentId } = await post('/api/auth/demo-student-csrf', `/api/families/${FAMILY_A}/demo-students`,
    { alias: `Demo ${n}`, acknowledged: true });
  const course = await post('/api/auth/curriculum-csrf', `${catalog}/course`, { name: `Curso SPEC30 ${n}` });
  const subject = await post('/api/auth/curriculum-csrf', `${catalog}/subject`, { courseId: course.id, name: `Mates SPEC30 ${n}` });
  const topic = await post('/api/auth/curriculum-csrf', `${catalog}/topic`, { subjectId: subject.id, name: `Proporciones ${n}` });
  await post('/api/auth/curriculum-csrf', `${catalog}/enrollment`, { subjectId: subject.id, studentId });
  const validateToken = (await (await page.request.get('/api/auth/curriculum-csrf')).json()).token;
  expect((await page.request.patch(`${catalog}/topic/${topic.id}`, {
    headers: { 'X-Academia-CSRF': validateToken }, data: { validated: true },
  })).status()).toBe(200);
  const homework = `Deber de proporciones ${n}`;
  const exam = `Examen de proporciones ${n}`;
  for (const [kind, title] of [['assignment', homework], ['exam', exam]]) {
    await post('/api/auth/activity-csrf', `/api/families/${FAMILY_A}/activities`, {
      subjectId: subject.id, studentId, kind, title, dueDate: '2099-12-31', topicId: topic.id,
    });
  }
  const { code } = await post('/api/auth/student-access-csrf', `/api/families/${FAMILY_A}/demo-students/${studentId}/access`);
  const progressPath = `/api/families/${FAMILY_A}/demo-students/${studentId}/progress`;

  const studentContext = await browser.newContext({ ...devices[isMobile ? 'Pixel 5' : 'Desktop Chrome'], baseURL });
  try {
    // The student answers one exercise and sees the automatic correction counted in their progress.
    const student = await studentContext.newPage();
    await student.goto('/');
    await tabTo(student, student.getByLabel('Código de acceso del alumno'));
    await student.keyboard.type(code);
    await activate(student, student.getByRole('button', { name: 'Entrar como alumno' }));
    await expect(student.getByRole('heading', { name: `Hola, Demo ${n}` })).toBeFocused();
    const plan = student.getByRole('region', { name: 'Tu plan de esta semana' });
    await expect(plan.getByText(homework)).toBeVisible();
    const task = student.getByRole('article', { name: homework, exact: true });
    const assessment = student.getByRole('article', { name: exam, exact: true });
    await expect(assessment.getByRole('status')).toHaveText('Pendiente');
    await expect(assessment.getByRole('button')).toHaveCount(0);
    const own = student.getByRole('group', { name: 'Resumen de tu progreso' });
    await expect(own).toContainText('Deberes hechos: 0 de 1');
    await activate(student, task.getByRole('button', { name: 'Marcar como hecho' }));
    await expect(task.getByRole('status')).toHaveText('Hecho');
    await expect(own).toContainText('Deberes hechos: 1 de 1');
    const practice = student.getByRole('region', { name: 'Practicar' });
    const topics = practice.getByLabel('Tema para practicar');
    await expect(topics.locator('option')).toHaveCount(2);
    await audit(student);
    await tabTo(student, topics);
    await student.keyboard.press('ArrowDown');
    await expect(topics).toHaveValue(topic.id);
    await activate(student, practice.getByRole('button', { name: 'Pedir ejercicio' }));
    const exercise = practice.getByRole('article', { name: `Ejercicio de Proporciones ${n}` });
    await expect(exercise.getByLabel('Tu respuesta')).toBeFocused();
    await audit(student);
    await student.keyboard.type(
      'Una proporción compara dos cantidades que cambian a la vez. Por ejemplo, 2 lápices cuestan 4 euros y 4 lápices cuestan 8.');
    await activate(student, exercise.getByRole('button', { name: 'Enviar respuesta' }));
    await expect(exercise.getByText('Corrección formativa')).toBeFocused();
    await expect(own).toContainText('Ejercicios respondidos: 1');
    await expect(own).toContainText('Criterios conseguidos: 3 de 3 criterios');
    await expect(own).toContainText('Correcciones revisadas por el tutor: 0');
    await expect(own).not.toContainText('nota del tutor');

    // The student cannot read the guardian view nor review; the guardian route needs its CSRF token.
    expect((await student.request.get(progressPath)).status()).toBe(404);
    expect((await page.request.get(`/api/families/${FAMILY_B}/demo-students/${studentId}/progress`)).status()).toBe(404);
    const listed = await (await page.request.get(`/api/families/${FAMILY_A}/demo-students/${studentId}/exercises`)).json();
    const reviewPath = `/api/families/${FAMILY_A}/demo-students/${studentId}/exercises/${listed.exercises[0].id}/review`;
    expect((await page.request.post(reviewPath, { data: { decision: 'confirmed' } })).status()).toBe(403);

    // The guardian opens the progress of the profile in React and overrides the correction.
    const family = page.getByLabel('Familia para pruebas');
    await tabTo(page, family);
    const index = await family.locator(`option[value="${FAMILY_A}"]`).evaluate(option => (option as HTMLOptionElement).index);
    for (let i = 0; i < index; i++) await page.keyboard.press('ArrowDown');
    await expect(family).toHaveValue(FAMILY_A);
    const demo = page.getByRole('region', { name: 'Perfiles de alumnos ficticios (desarrollo)' })
      .getByRole('article').filter({ hasText: `Demo ${n}` }).first();
    await activate(page, demo.getByRole('button', { name: `Ver progreso de Demo ${n}`, exact: true }));
    const summary = demo.getByRole('group', { name: `Resumen de Demo ${n}` });
    await expect(summary).toContainText('Ejercicios respondidos: 1');
    await expect(summary).toContainText('Criterios conseguidos: 3 de 3 criterios');
    await expect(summary).toContainText('Deberes hechos: 1 de 1');
    await expect(summary).toContainText('exámenes realizados: 0 de 1');
    await expect(summary).toContainText('Actividades con nota del tutor: 0');
    const review = demo.getByRole('article', { name: `Revisión de Proporciones ${n}` });
    await expect(review.getByText('Sin revisar')).toBeVisible();
    await audit(page);
    await tabTo(page, review.getByLabel('Decisión de la revisión'));
    await page.keyboard.press('ArrowDown');
    await tabTo(page, review.getByLabel('Comentario para el alumno (se guarda cifrado)'));
    await page.keyboard.type(comment);
    await activate(page, review.getByRole('button', { name: 'Guardar revisión' }));
    const history = review.getByRole('list', { name: 'Historial de revisiones' });
    await expect(history.getByRole('listitem')).toHaveCount(1);
    await expect(history).toContainText('e2e-guardian@example.invalid');
    await expect(history).toContainText(comment);
    await expect(summary).toContainText('anuladas por el tutor: 1');
    await expect(summary).toContainText('Criterios conseguidos: sin criterios');

    // After a reload the student sees the tutor's decision and the updated progress, without the reviewer.
    await student.reload();
    await expect(task.getByRole('status')).toHaveText('Hecho');
    await expect(assessment.getByRole('status')).toHaveText('Pendiente');
    const updated = practice.getByRole('article', { name: `Ejercicio de Proporciones ${n}` });
    const note = updated.getByRole('note', { name: 'Revisión del tutor' });
    await expect(note).toContainText('Tu tutor ha anulado esta corrección automática.');
    await expect(note).toContainText(comment);
    await expect(student.getByText('e2e-guardian@example.invalid')).toHaveCount(0);
    await expect(own).toContainText('Correcciones revisadas por el tutor: 1 · anuladas por el tutor: 1');
    await expect(own).toContainText('Criterios conseguidos: sin criterios');
    await audit(student);
    await exitSession(student);
    await exitSession(page);
  } finally {
    await studentContext.close();
  }
});

test('SPEC-032: guardian exports every datum of a synthetic student and then erases them all', async ({ page, browser }) => {
  const n = 200 + Math.floor(Math.random() * 700);
  const note = `Nota privada SPEC32 ${n}`;
  const answer = 'Una proporción compara dos cantidades que cambian a la vez. Por ejemplo, 2 lápices cuestan 4 euros y 4 cuestan 8.';
  await signIn(page, 'e2e-guardian@example.invalid', 'Guardian-E2E-password-123');

  async function send(method: 'post' | 'put' | 'patch', csrfPath: string, path: string, data?: Record<string, unknown>) {
    const token = (await (await page.request.get(csrfPath)).json()).token;
    const response = await page.request[method](path, { headers: { 'X-Academia-CSRF': token }, data });
    expect(response.ok()).toBe(true);
    return response.json();
  }
  const catalog = `/api/families/${FAMILY_A}/curriculum`;
  const { studentId } = await send('post', '/api/auth/demo-student-csrf', `/api/families/${FAMILY_A}/demo-students`,
    { alias: `Demo ${n}`, acknowledged: true });
  const course = await send('post', '/api/auth/curriculum-csrf', `${catalog}/course`, { name: `Curso SPEC32 ${n}` });
  const subject = await send('post', '/api/auth/curriculum-csrf', `${catalog}/subject`,
    { courseId: course.id, name: `Mates SPEC32 ${n}` });
  const topic = await send('post', '/api/auth/curriculum-csrf', `${catalog}/topic`, { subjectId: subject.id, name: `Razones ${n}` });
  await send('post', '/api/auth/curriculum-csrf', `${catalog}/enrollment`, { subjectId: subject.id, studentId });
  await send('patch', '/api/auth/curriculum-csrf', `${catalog}/topic/${topic.id}`, { validated: true });
  const activity = await send('post', '/api/auth/activity-csrf', `/api/families/${FAMILY_A}/activities`,
    { subjectId: subject.id, studentId, kind: 'assignment', title: `Deber SPEC32 ${n}`, dueDate: '2099-12-30' });
  await send('put', '/api/auth/activity-csrf', `/api/families/${FAMILY_A}/activities/${activity.id}/note`, { note });
  const { code } = await send('post', '/api/auth/student-access-csrf', `/api/families/${FAMILY_A}/demo-students/${studentId}/access`);
  const profilePath = `/api/families/${FAMILY_A}/demo-students/${studentId}`;

  const studentContext = await browser.newContext({ baseURL: 'http://127.0.0.1:5173' });
  try {
    // The student answers one exercise; it reads its own data (logged) but never the export.
    const student = studentContext.request;
    expect((await student.post('/api/auth/student-access', { data: { code } })).status()).toBe(200);
    const studentToken = async () => (await (await student.get('/api/auth/student-csrf')).json()).token;
    const proposed = await (await student.post('/api/student/exercises',
      { headers: { 'X-Academia-CSRF': await studentToken() }, data: { topicId: topic.id } })).json();
    expect((await student.post(`/api/student/exercises/${proposed.id}/answer`,
      { headers: { 'X-Academia-CSRF': await studentToken() }, data: { answer } })).status()).toBe(200);
    expect((await student.get('/api/student/progress')).status()).toBe(200);
    expect((await student.get(`${profilePath}/export`)).status()).toBe(404);
    expect((await page.request.get(`/api/families/${FAMILY_B}/demo-students/${studentId}/export`)).status()).toBe(404);

    // The guardian downloads the export from React.
    await page.getByLabel('Familia para pruebas').selectOption(FAMILY_A);
    const demo = page.getByRole('region', { name: 'Perfiles de alumnos ficticios (desarrollo)' })
      .getByRole('article').filter({ hasText: `Demo ${n}` }).first();
    const privacy = demo.getByRole('group', { name: `Privacidad de Demo ${n}` });
    const [download] = await Promise.all([
      page.waitForEvent('download'),
      privacy.getByRole('button', { name: `Exportar datos de Demo ${n}`, exact: true }).click(),
    ]);
    expect(download.suggestedFilename()).toBe(`academia-demo-${n}.json`);
    const exported = JSON.parse(await readFile(await download.path(), 'utf8'));
    expect(exported.student).toMatchObject({ id: studentId, alias: `Demo ${n}` });
    expect(exported.activities.map((item: { note: string }) => item.note)).toEqual([note]);
    expect(exported.exercises.map((item: { answer: string }) => item.answer)).toEqual([answer]);
    expect(exported.accessLog).toContainEqual(expect.objectContaining({ resource: 'progress', actorRole: 'student' }));
    expect(JSON.stringify(exported)).not.toContain(FAMILY_B);
    await expect(privacy.getByRole('status')).toContainText('Exportación descargada: 1 actividades y 1 ejercicios.');

    // Erasure needs the privacy CSRF token and the alias typed exactly.
    expect((await page.request.post(`${profilePath}/erasure`, { data: { confirm: `Demo ${n}` } })).status()).toBe(403);
    await privacy.getByRole('button', { name: `Eliminar todos los datos de Demo ${n}`, exact: true }).click();
    const erase = privacy.getByRole('button', { name: 'Eliminar definitivamente' });
    await privacy.getByLabel(`Escribe «Demo ${n}» para confirmar`).fill(`Demo ${n + 1}`);
    await expect(erase).toBeDisabled();
    await privacy.getByLabel(`Escribe «Demo ${n}» para confirmar`).fill(`Demo ${n}`);
    await erase.click();
    await expect(page.getByRole('status').filter({ hasText: `Todos los datos de Demo ${n} se han eliminado` })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Perfiles de alumnos ficticios (desarrollo)' })
      .getByRole('article').filter({ hasText: `Demo ${n}` })).toHaveCount(0);

    // Nothing remains reachable: export, the activity and its note, and the student's session.
    expect((await page.request.get(`${profilePath}/export`)).status()).toBe(404);
    const listed = await (await page.request.get(`/api/families/${FAMILY_A}/activities`)).json();
    expect(listed.activities.some((item: { id: string }) => item.id === activity.id)).toBe(false);
    expect((await page.request.get(`/api/families/${FAMILY_A}/activities/${activity.id}/note`)).status()).toBe(404);
    expect((await student.get('/api/student/overview')).status()).toBe(401);
  } finally {
    await studentContext.close();
  }
});
