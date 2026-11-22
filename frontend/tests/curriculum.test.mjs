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
