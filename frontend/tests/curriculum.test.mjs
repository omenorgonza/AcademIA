import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const family = '00000000-0000-4000-8000-000000000713';
const id = '00000000-0000-4000-8000-000000000715';
const token = 'a'.repeat(64);
const respond = (status, data) => ({ status, ok: status >= 200 && status < 300, json: async () => data });
function client(mock) {
  const source = readFileSync(new URL('../src/curriculum.ts', import.meta.url), 'utf8');
  const script = ts.transpileModule(source, { compilerOptions: {
    module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022,
  } }).outputText;
  const exports = {};
  runInNewContext(script, { exports, fetch: mock });
  return exports;
}

test('reads verified curriculum and uses same-origin no-store', async () => {
  const calls = [];
  const data = { courses: [{ id, name: 'ESO' }], subjects: [], topics: [], enrollments: [] };
  const api = client(async (path, options) => {
    calls.push([path, options.credentials, options.cache]);
    return respond(200, data);
  });
  assert.equal((await api.getCurriculum(family)).courses[0].name, 'ESO');
  assert.deepEqual(calls, [[`/api/families/${family}/curriculum`, 'same-origin', 'no-store']]);
});

test('uses dedicated session token and minimal payload for mutation', async () => {
  const calls = [];
  const api = client(async (path, options) => {
    calls.push([path, options]);
    return path.endsWith('csrf') ? respond(200, { token }) : respond(201, { id });
  });
  assert.equal(await api.createCurriculumEntry(family, 'course', { name: 'ESO' }), id);
  assert.equal(calls[1][0], `/api/families/${family}/curriculum/course`);
  assert.equal(calls[1][1].headers['X-Academia-CSRF'], token);
  assert.equal(calls[1][1].credentials, 'same-origin');
  assert.deepEqual(JSON.parse(calls[1][1].body), { name: 'ESO' });
});

test('rejects malicious server payload and invalid CSRF token', async () => {
  const bad = client(async () => respond(200, { courses: [], subjects: 'no', topics: [], enrollments: [] }));
  await assert.rejects(bad.getCurriculum(family), /inválida/);
  const badToken = client(async () => respond(200, { token: 'bad' }));
  await assert.rejects(badToken.createCurriculumEntry(family, 'course', { name: 'ESO' }), /Token de seguridad/);
});

test('SPEC-026: archived flag defaults to false and active helpers hide archived ancestors', async () => {
  const other = '00000000-0000-4000-8000-000000000716';
  const api = client(async () => respond(200, {
    courses: [{ id, name: 'ESO' }, { id: other, name: 'Viejo', archived: true }],
    subjects: [{ id, courseId: id, name: 'Mates', archived: false },
      { id: other, courseId: other, name: 'Antigua', archived: false }],
    topics: [{ id, subjectId: id, name: 'Fracciones', archived: true },
      { id: other, subjectId: id, name: 'Decimales' }],
    enrollments: [],
  }));
  const catalog = await api.getCurriculum(family);
  assert.equal(catalog.courses[0].archived, false);
  // Spread copies vm-realm arrays so strict deep equality compares like with like.
  assert.deepEqual([...api.activeSubjects(catalog)].map(item => item.name), ['Mates']);
  assert.deepEqual([...api.activeTopics(catalog, id)].map(item => item.name), ['Decimales']);
  assert.equal(api.activeTopics(catalog, other).length, 0);
  const forged = client(async () => respond(200, {
    courses: [{ id, name: 'ESO', archived: 'no' }], subjects: [], topics: [], enrollments: [],
  }));
  await assert.rejects(forged.getCurriculum(family), /inválida/);
});

test('SPEC-026: rename, archive and delete send one change with CSRF and map 409', async () => {
  const calls = [];
  let status = 200;
  const api = client(async (path, options) => {
    calls.push([path, options]);
    return path.endsWith('csrf') ? respond(200, { token }) : respond(status, {});
  });
  await api.updateCurriculumEntry(family, 'topic', id, { name: 'Fracciones II' });
  await api.updateCurriculumEntry(family, 'subject', id, { archived: true });
  await api.deleteCurriculumEntry(family, 'course', id);
  assert.equal(calls[1][0], `/api/families/${family}/curriculum/topic/${id}`);
  assert.equal(calls[1][1].method, 'PATCH');
  assert.equal(calls[1][1].headers['X-Academia-CSRF'], token);
  assert.deepEqual(JSON.parse(calls[1][1].body), { name: 'Fracciones II' });
  assert.deepEqual(JSON.parse(calls[3][1].body), { archived: true });
  assert.equal(calls[5][1].method, 'DELETE');
  assert.equal(calls[5][1].body, undefined);
  status = 409;
  await assert.rejects(api.deleteCurriculumEntry(family, 'subject', id), /archivarlo/);
  await assert.rejects(api.deleteCurriculumEntry(family, 'enrollment', id), /inválida/);
  await assert.rejects(api.updateCurriculumEntry(family, 'topic', 'bad', { archived: true }), /inválida/);
});

test('SPEC-029: validated flag defaults to false and is only sent for topics', async () => {
  const calls = [];
  const api = client(async (path, options) => {
    calls.push([path, options]);
    if (path.endsWith('csrf')) return respond(200, { token });
    return path.endsWith('/curriculum') ? respond(200, { courses: [], subjects: [], enrollments: [],
      topics: [{ id, subjectId: id, name: 'Fracciones', validated: true }, { id: family, subjectId: id, name: 'Decimales' }] })
      : respond(200, {});
  });
  const catalog = await api.getCurriculum(family);
  assert.equal(catalog.topics[0].validated, true);
  assert.equal(catalog.topics[1].validated, false);
  await api.updateCurriculumEntry(family, 'topic', id, { validated: true });
  assert.deepEqual(JSON.parse(calls[2][1].body), { validated: true });
  await assert.rejects(api.updateCurriculumEntry(family, 'subject', id, { validated: true }), /inválida/);
  const forged = client(async () => respond(200, { courses: [], subjects: [], enrollments: [],
    topics: [{ id, subjectId: id, name: 'Fracciones', validated: 'yes' }] }));
  await assert.rejects(forged.getCurriculum(family), /inválida/);
});
