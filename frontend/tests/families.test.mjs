import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

function client(fetchMock) {
  const text = readFileSync(new URL('../src/families.ts', import.meta.url), 'utf8');
  const code = ts.transpileModule(text, {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022 },
  }).outputText;
  const exports = {};
  runInNewContext(code, { exports, fetch: fetchMock });
  return exports;
}

const familyId = '00000000-0000-4000-8000-000000000993';
function response(status, data) {
  return { status, ok: status >= 200 && status < 300, json: async () => data };
}

test('fetches only same-origin authenticated family contexts', async () => {
  const calls = [];
  const api = client(async (path, options) => {
    calls.push([path, options.method, options.credentials, options.cache]);
    return response(200, { families: [{ familyId, role: 'guardian' }] });
  });
  const families = await api.fetchMyFamilies();
  assert.equal(families[0].role, 'guardian');
  assert.deepEqual(calls, [['/api/auth/families', 'GET', 'same-origin', 'no-store']]);
});

test('empty active memberships are an ordinary state', async () => {
  const api = client(async () => response(200, { families: [] }));
  assert.equal((await api.fetchMyFamilies()).length, 0);
});

test('rejects unsupported or fabricated server roles', async () => {
  const api = client(async () => response(200, { families: [{ familyId, role: 'admin' }] }));
  await assert.rejects(api.fetchMyFamilies(), /respuesta de familias no es válida/);
});

test('rejects invalid family UUID', async () => {
  const api = client(async () => response(200, { families: [{ familyId: 'invalid', role: 'student' }] }));
  await assert.rejects(api.fetchMyFamilies(), /respuesta de familias no es válida/);
});

test('rejects anonymous session and server failures', async () => {
  await assert.rejects(client(async () => response(401, {})).fetchMyFamilies(), /sesión ha caducado/);
  await assert.rejects(client(async () => response(500, {})).fetchMyFamilies(), /permisos familiares/);
});
