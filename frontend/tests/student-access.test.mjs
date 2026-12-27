import { test, afterEach } from 'node:test';
import assert from 'node:assert/strict';
import {
  activateStudentAccess, getStudentOverview, markAssignment, redeemStudentCode, revokeStudentAccess,
} from '../src/student-access.ts';

const family = '12345678-1234-4234-8234-123456789012';
const student = '12345678-1234-4234-8234-123456789013';
const token = 'a'.repeat(64);
const previous = globalThis.fetch;
afterEach(() => { globalThis.fetch = previous; });
const json = (status, data) => ({ status, ok: status >= 200 && status < 300, json: async () => data });

test('activation sends guardian CSRF and accepts only a well-formed code', async () => {
  const calls = [];
  globalThis.fetch = async (url, options = {}) => {
    calls.push([url, options.method ?? 'GET', options.headers?.['X-Academia-CSRF']]);
    return url.endsWith('csrf') ? json(200, { token }) : json(201, { code: 'ABCD-EFGH-JKMN-PQ23' });
  };
  assert.equal(await activateStudentAccess(family, student), 'ABCD-EFGH-JKMN-PQ23');
  assert.deepEqual(calls, [
    ['/api/auth/student-access-csrf', 'GET', undefined],
    [`/api/families/${family}/demo-students/${student}/access`, 'POST', token],
  ]);

  globalThis.fetch = async url => url.endsWith('csrf') ? json(200, { token }) : json(201, { code: '<b>x</b>' });
  await assert.rejects(activateStudentAccess(family, student), /no válido/);
});

test('revocation uses DELETE and rejects bad identifiers before any request', async () => {
  globalThis.fetch = () => { throw new Error('unexpected network'); };
  await assert.rejects(revokeStudentAccess('../other', student), /inválido/);

  const methods = [];
  globalThis.fetch = async (url, options = {}) => {
    methods.push(options.method ?? 'GET');
    return url.endsWith('csrf') ? json(200, { token }) : json(200, { revoked: true });
  };
  await revokeStudentAccess(family, student);
  assert.deepEqual(methods, ['GET', 'DELETE']);
});

test('redeem posts JSON only, normalises spaces and maps 401 to a generic message', async () => {
  let sent;
  globalThis.fetch = async (url, options) => {
    sent = [url, options.headers['Content-Type'], options.body];
    return json(401, { error: 'invalid_code' });
  };
  await assert.rejects(redeemStudentCode(' abcd-efgh jkmn-pq23 '), /ya usado/);
  assert.deepEqual(sent, ['/api/auth/student-access', 'application/json', '{"code":"ABCD-EFGHJKMN-PQ23"}']);

  globalThis.fetch = () => { throw new Error('unexpected network'); };
  await assert.rejects(redeemStudentCode('<script>'), /formato/);
});

test('overview rejects real-looking names and malformed activities', async () => {
  globalThis.fetch = async () => json(200, { alias: 'Lucía García', activities: [] });
  await assert.rejects(getStudentOverview(), /no válida/);
  globalThis.fetch = async () => json(200, { alias: 'Demo 2', activities: [{ id: 'x' }] });
  await assert.rejects(getStudentOverview(), /no válida/);
  globalThis.fetch = async () => json(200, { alias: 'Demo 2', activities: [] });
  assert.deepEqual(await getStudentOverview(), { alias: 'Demo 2', activities: [] });
});

test('marking homework requires the student CSRF token', async () => {
  const calls = [];
  globalThis.fetch = async (url, options = {}) => {
    calls.push([url, options.method ?? 'GET', options.headers?.['X-Academia-CSRF'], options.body]);
    return url.endsWith('csrf') ? json(200, { token }) : json(200, {});
  };
  await markAssignment(student, 'completed');
  assert.deepEqual(calls, [
    ['/api/auth/student-csrf', 'GET', undefined, undefined],
    [`/api/student/activities/${student}`, 'PATCH', token, '{"status":"completed"}'],
  ]);
  await assert.rejects(markAssignment(student, 'graded'), /inválido/);
});
