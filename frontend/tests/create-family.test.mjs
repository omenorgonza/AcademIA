import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const familyId = '00000000-0000-4000-8000-000000000713';
const token = 'a'.repeat(64);

function loadClient(fetchMock) {
  const source = readFileSync(new URL('../src/create-family.ts', import.meta.url), 'utf8');
  const compiled = ts.transpileModule(source, {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
  }).outputText;
  const exports = {};
  runInNewContext(compiled, { exports, fetch: fetchMock });
  return exports;
}

function response(status, data) {
  return { status, ok: status >= 200 && status < 300, json: async () => data };
}

test('obtains per-session token and sends only alias and CSRF', async () => {
  const calls = [];
  const api = loadClient(async (path, options) => {
    calls.push({ path, options });
    return path.endsWith('token') ? response(200, { token }) : response(201, { familyId });
  });
  assert.equal(await api.createGuardianFamily('  Pruebas  '), familyId);
  assert.equal(calls.length, 2);
  assert.equal(calls[0].path, '/api/auth/family-creation-token');
  assert.equal(calls[0].options.credentials, 'same-origin');
  assert.equal(calls[1].path, '/api/families');
  assert.equal(calls[1].options.method, 'POST');
  assert.equal(calls[1].options.headers['X-Academia-CSRF'], token);
  assert.equal(calls[1].options.credentials, 'same-origin');
  assert.deepEqual(JSON.parse(calls[1].options.body), { displayName: 'Pruebas' });
});

test('rejects malformed token without making a mutation', async () => {
  let calls = 0;
  const api = loadClient(async () => { calls++; return response(200, { token: 'bad' }); });
  await assert.rejects(api.createGuardianFamily('Pruebas'), /Token de seguridad/);
  assert.equal(calls, 1);
});

test('reports server denial and rejects malformed family identifier', async () => {
  const denied = loadClient(async path => path.endsWith('token')
    ? response(200, { token }) : response(403, {}));
  await assert.rejects(denied.createGuardianFamily('Pruebas'), /No tienes autorización/);
  const invalid = loadClient(async path => path.endsWith('token')
    ? response(200, { token }) : response(201, { familyId: 'invalid' }));
  await assert.rejects(invalid.createGuardianFamily('Pruebas'), /respuesta inválida/);
});
