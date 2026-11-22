import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const family = '00000000-0000-4000-8000-000000000713';
const studentId = '00000000-0000-4000-8000-000000000715';
const token = 'c'.repeat(64);
const json = (status, body) => ({ ok: status >= 200 && status < 300, status, json: async () => body });
function client(mock) {
  const source = readFileSync(new URL('../src/demo-students.ts', import.meta.url), 'utf8');
  const result = ts.transpileModule(source, { compilerOptions: {
    module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022,
  } }).outputText;
  const exports = {};
  runInNewContext(result, { exports, fetch: mock });
  return exports;
}

test('a synthetic profile uses fixed alias, acknowledgement and session CSRF', async () => {
  const calls = [];
  const api = client(async (path, options) => {
    calls.push({ path, options });
    return path.endsWith('csrf') ? json(200, { token }) : json(201, { studentId });
  });
  assert.equal(await api.addDemoStudent(family, 7), studentId);
  assert.equal(calls.length, 2);
  assert.equal(calls[1].options.credentials, 'same-origin');
  assert.equal(calls[1].options.headers['X-Academia-CSRF'], token);
  assert.deepEqual(JSON.parse(calls[1].options.body), { alias: 'Demo 7', acknowledged: true });
});

test('prevents invalid numbers before requesting a CSRF token', async () => {
  let calls = 0;
  const api = client(async () => { calls++; return json(200, { token }); });
  await assert.rejects(api.addDemoStudent(family, 0), /inválido/);
  await assert.rejects(api.addDemoStudent(family, 1000), /inválido/);
  assert.equal(calls, 0);
});

test('lists only valid synthetic server records', async () => {
  const api = client(async () => json(200, { students: [{ studentId, alias: 'Demo 1' }] }));
  assert.equal((await api.listDemoStudents(family))[0].alias, 'Demo 1');
  const invalid = client(async () => json(200, { students: [{ studentId, alias: 'Nombre real' }] }));
  await assert.rejects(invalid.listDemoStudents(family), /no válida/);
});

test('deletes synthetic profile via authorized request', async () => {
  const calls = [];
  const api = client(async (path, options) => {
    calls.push([path, options?.method]);
    return path.endsWith('csrf') ? json(200, { token }) : json(200, { deleted: true });
  });
  await api.deleteDemoStudent(family, studentId);
  assert.deepEqual(calls, [['/api/auth/demo-student-csrf', undefined],
    [`/api/families/${family}/demo-students/${studentId}`, 'DELETE']]);
});
