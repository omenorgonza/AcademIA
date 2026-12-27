import { test, afterEach } from 'node:test';
import assert from 'node:assert/strict';
import { eraseStudentData, exportFileName, exportStudentData } from '../src/student-privacy.ts';

const family = '00000000-0000-4000-8032-000000000011';
const student = '00000000-0000-4000-8032-000000000021';
const token = 'e'.repeat(64);
const previous = globalThis.fetch;
afterEach(() => { globalThis.fetch = previous; });
const json = (status, data) => ({ status, ok: status >= 200 && status < 300, json: async () => data });
const exported = {
  format: 'academia-student-export/1', student: { id: student, alias: 'Demo 1' },
  activities: [], exercises: [], accessLog: [],
};

test('export is a same-origin no-store read of the chosen profile only', async () => {
  globalThis.fetch = async (url, options) => {
    assert.deepEqual([url, options.credentials, options.cache],
      [`/api/families/${family}/demo-students/${student}/export`, 'same-origin', 'no-store']);
    return json(200, exported);
  };
  assert.equal((await exportStudentData(family, student)).student.alias, 'Demo 1');
  assert.equal(exportFileName('Demo 12'), 'academia-demo-12.json');

  // Another profile, a missing section or a denied request is never shown as an export.
  globalThis.fetch = async () => json(200, { ...exported, student: { id: family, alias: 'Demo 1' } });
  await assert.rejects(exportStudentData(family, student), /no válida/);
  globalThis.fetch = async () => json(200, { ...exported, exercises: undefined });
  await assert.rejects(exportStudentData(family, student), /no válida/);
  globalThis.fetch = async () => json(404, { error: 'not_found' });
  await assert.rejects(exportStudentData(family, student), /No se han podido exportar/);
  await assert.rejects(exportStudentData('../x', student), /inválido/);
});

test('erasure sends the typed alias with a fresh privacy CSRF token', async () => {
  const calls = [];
  globalThis.fetch = async (url, options) => {
    calls.push([url, options.method, options.headers?.['X-Academia-CSRF'], options.body]);
    return url.endsWith('privacy-csrf') ? json(200, { token }) : json(200, { erased: true });
  };
  await eraseStudentData(family, student, 'Demo 1');
  assert.deepEqual(calls, [['/api/auth/privacy-csrf', undefined, undefined, undefined],
    [`/api/families/${family}/demo-students/${student}/erasure`, 'POST', token, JSON.stringify({ confirm: 'Demo 1' })]]);
});

test('erasure refuses a malformed confirmation before any request and explains a mismatch', async () => {
  let calls = 0;
  globalThis.fetch = async (url) => { calls++; return url.endsWith('csrf') ? json(200, { token }) : json(409, {}); };
  await assert.rejects(eraseStudentData(family, student, 'Nombre real'), /Demo 1/);
  await assert.rejects(eraseStudentData(family, 'bad', 'Demo 1'), /inválido/);
  assert.equal(calls, 0);
  await assert.rejects(eraseStudentData(family, student, 'Demo 2'), /no coincide/);
  globalThis.fetch = async () => json(403, { error: 'forbidden' });
  await assert.rejects(eraseStudentData(family, student, 'Demo 1'), /validar la sesión/);
});
