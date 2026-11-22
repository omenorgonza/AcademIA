import { expect, test, type Page } from '@playwright/test';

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

test('anonymous visitors see demo only; API denies family context', async ({ page, request }) => {
  await page.goto('/');
  await expect(page.getByRole('heading', { name: 'Aprender con un plan claro.' })).toBeVisible();
  await page.getByRole('button', { name: 'Vista de alumno (demo)' }).click();
  await expect(page.getByText('Demostración con datos ficticios.')).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Tu plan de hoy' })).toBeVisible();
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
