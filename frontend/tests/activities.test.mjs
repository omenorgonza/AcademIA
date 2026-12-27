import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const family = '00000000-0000-4000-8000-000000000713';
const id = '00000000-0000-4000-8000-000000000715';
const csrf = 'a'.repeat(64);
const reply = (status, data) => ({ status, ok: status >= 200 && status < 300, json: async () => data });
function load(mock) {
  const source = readFileSync(new URL('../src/activities.ts', import.meta.url), 'utf8');
  const code = ts.transpileModule(source, { compilerOptions: {
    module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022,
  } }).outputText;
  const exports = {};
  runInNewContext(code, { exports, fetch: mock });
  return exports;
}

test('list validates server response and same-origin no-store', async () => {
  const calls = [];
  const row = { id, subjectId: id, studentId: id, kind: 'exam',
    title: 'Repaso', dueDate: '2027-02-15', status: 'pending' };
  const api = load(async (path, options) => {
    calls.push([path, options.credentials, options.cache]);
    return reply(200, { activities: [row] });
  });
  assert.equal((await api.listActivities(family))[0].kind, 'exam');
  assert.deepEqual(calls, [[`/api/families/${family}/activities`, 'same-origin', 'no-store']]);
});

test('creation and status mutations use dedicated CSRF and minimum fields', async () => {
  const calls = [];
  const api = load(async (path, options) => {
    calls.push([path, options]);
    return path.endsWith('csrf') ? reply(200, { token: csrf }) : reply(201, { id });
  });
  await api.addActivity(family, {
    subjectId: id, studentId: id, kind: 'assignment', title: 'Ejercicios', dueDate: '2027-02-15',
  });
  await api.setActivityStatus(family, id, 'completed');
  assert.equal(calls[1][1].headers['X-Academia-CSRF'], csrf);
  assert.equal(calls[1][1].method, 'POST');
  assert.deepEqual(JSON.parse(calls[1][1].body), {
    subjectId: id, studentId: id, kind: 'assignment', title: 'Ejercicios', dueDate: '2027-02-15',
  });
  assert.equal(calls[3][1].method, 'PATCH');
  assert.deepEqual(JSON.parse(calls[3][1].body), { status: 'completed' });
});

test('rejects invalid server response and malformed CSRF before mutations', async () => {
  const invalid = load(async () => reply(200, { activities: [{ status: 'intruder' }] }));
  await assert.rejects(invalid.listActivities(family), /inválida/);
  const badCsrf = load(async () => reply(200, { token: 'bad' }));
  await assert.rejects(badCsrf.setActivityStatus(family, id, 'completed'), /seguridad/);
});

test('SPEC-026: optional topic is sent last and validated in both directions', async () => {
  const calls = [];
  const row = { id, subjectId: id, studentId: id, topicId: id, kind: 'exam',
    title: 'Repaso', dueDate: '2027-02-15', status: 'pending' };
  const api = load(async (path, options) => {
    calls.push([path, options]);
    return path.endsWith('csrf') ? reply(200, { token: csrf }) : reply(200, { activities: [row] });
  });
  await api.addActivity(family, {
    subjectId: id, studentId: id, kind: 'assignment', title: 'Ejercicios', dueDate: '2027-02-15', topicId: id,
  });
  assert.deepEqual(Object.keys(JSON.parse(calls[1][1].body)),
    ['subjectId', 'studentId', 'kind', 'title', 'dueDate', 'topicId']);
  assert.equal((await api.listActivities(family))[0].topicId, id);
  await assert.rejects(api.addActivity(family, {
    subjectId: id, studentId: id, kind: 'exam', title: 'X', dueDate: '2027-02-15', topicId: 'bad',
  }), /inválidos/);
  const forged = load(async () => reply(200, { activities: [{ ...row, topicId: 'x' }] }));
  await assert.rejects(forged.listActivities(family), /inválida/);
});
