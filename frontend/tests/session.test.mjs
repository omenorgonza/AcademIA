import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

function loadClient(fetchMock) {
  const source = readFileSync(new URL('../src/session.ts', import.meta.url), 'utf8');
  const compiled = ts.transpileModule(source, {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
  }).outputText;
  const exports = {};
  runInNewContext(compiled, { exports, fetch: fetchMock });
  return exports;
}

function json(status, data) {
  return { status, ok: status >= 200 && status < 300, json: async () => data };
}

test('401 from /api/auth/me means anonymous, without storing an identity', async () => {
  const calls = [];
  const client = loadClient(async (path, opts) => {
    calls.push({ path, opts });
    return json(401, { error: 'unauthorized' });
  });
  assert.equal(await client.fetchSession(), null);
  assert.equal(calls[0].path, '/api/auth/me');
  assert.equal(calls[0].opts.credentials, 'same-origin');
  assert.equal(calls[0].opts.cache, 'no-store');
});

test('200 requires a valid authenticated response', async () => {
  const client = loadClient(async () => json(200, { authenticated: true, userId: 'test-id' }));
  const session = await client.fetchSession();
  assert.equal(session.authenticated, true);
  assert.equal(session.userId, 'test-id');
});

test('malformed identity is never accepted as authenticated', async () => {
  const client = loadClient(async () => json(200, { authenticated: true }));
  await assert.rejects(client.fetchSession(), /Respuesta de sesión no válida/);
});

test('successful login is not trusted without an independently verified session', async () => {
  const paths = [];
  const client = loadClient(async (path, options) => {
    paths.push([path, options?.method]);
    return path === '/api/auth/login' ? json(200, { authenticated: true }) : json(401, {});
  });

  await assert.rejects(
    client.signIn({ email: 'test@example.invalid', password: 'Long-secret-password-123' }),
    /No se ha podido verificar/,
  );
  assert.deepEqual(paths, [['/api/auth/login', 'POST'], ['/api/auth/me', 'GET']]);
});

test('invalid login never treats 401 as a session', async () => {
  const client = loadClient(async () => json(401, { error: 'invalid credentials' }));
  await assert.rejects(
    client.signIn({ email: 'test@example.invalid', password: 'Long-secret-password-123' }),
    /No se ha podido iniciar sesión/,
  );
});

test('logout is only confirmed when the session is invalidated', async () => {
  const paths = [];
  const client = loadClient(async path => {
    paths.push(path);
    return path === '/api/auth/logout' ? json(200, {}) : json(401, {});
  });

  await client.signOut();
  assert.deepEqual(paths, ['/api/auth/logout', '/api/auth/me']);
});

test('logout rejects a session that remains active', async () => {
  const client = loadClient(async path => path === '/api/auth/logout'
    ? json(200, {})
    : json(200, { authenticated: true, userId: 'still-logged-in' }));
  await assert.rejects(client.signOut(), /No se ha confirmado/);
});
