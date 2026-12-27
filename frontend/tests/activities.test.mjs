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

test('SPEC-027: edit, delete and note use CSRF, strict bodies and the note endpoint', async () => {
  const calls = [];
  const api = load(async (path, options) => {
    calls.push([path, options]);
    if (path.endsWith('csrf')) return reply(200, { token: csrf });
    if (path.endsWith('/note') && !options.method) return reply(200, { note: 'Nota 8,5' });
    return reply(200, { id });
  });
  await api.editActivity(family, id, { dueDate: '2027-04-02' });
  await api.editActivity(family, id, { title: '  Examen final ', dueDate: '2027-04-03' });
  await api.saveActivityNote(family, id, '  Nota 8,5 ');
  await api.deleteActivity(family, id);
  assert.equal(await api.getActivityNote(family, id), 'Nota 8,5');
  const mutations = calls.filter(([path]) => !path.endsWith('csrf'));
  assert.deepEqual(mutations.map(([path, options]) => [path, options.method, options.body]), [
    [`/api/families/${family}/activities/${id}`, 'PATCH', JSON.stringify({ dueDate: '2027-04-02' })],
    [`/api/families/${family}/activities/${id}`, 'PATCH', JSON.stringify({ title: 'Examen final', dueDate: '2027-04-03' })],
    [`/api/families/${family}/activities/${id}/note`, 'PUT', JSON.stringify({ note: 'Nota 8,5' })],
    [`/api/families/${family}/activities/${id}`, 'DELETE', undefined],
    [`/api/families/${family}/activities/${id}/note`, undefined, undefined],
  ]);
  for (const [, options] of mutations.slice(0, 4)) assert.equal(options.headers['X-Academia-CSRF'], csrf);
  assert.equal(mutations[3][1].headers['Content-Type'], undefined);
  assert.equal(mutations[4][1].cache, 'no-store');
});

test('SPEC-027: invalid edits, notes and note responses are rejected', async () => {
  const calls = [];
  const api = load(async (path) => { calls.push(path); return reply(200, { token: csrf }); });
  await assert.rejects(api.editActivity(family, id, {}), /inválidos/);
  await assert.rejects(api.editActivity(family, id, { dueDate: '17/03/2027' }), /inválidos/);
  await assert.rejects(api.editActivity(family, 'bad', { title: 'Repaso' }), /inválidos/);
  await assert.rejects(api.saveActivityNote(family, id, '   '), /500/);
  await assert.rejects(api.saveActivityNote(family, id, 'a'.repeat(501)), /500/);
  await assert.rejects(api.deleteActivity(family, 'bad'), /no válida/);
  assert.deepEqual(calls, []);
  const forged = load(async () => reply(200, { note: 7 }));
  await assert.rejects(forged.getActivityNote(family, id), /inválida/);
  const missing = load(async () => reply(404, { error: 'not_found' }));
  await assert.rejects(missing.getActivityNote(family, id), /no disponible/);
  const flagged = load(async () => reply(200, { activities: [{ id, subjectId: id, studentId: id, kind: 'exam',
    title: 'Repaso', dueDate: '2027-02-15', status: 'pending', hasNote: 'yes' }] }));
  await assert.rejects(flagged.listActivities(family), /inválida/);
});
