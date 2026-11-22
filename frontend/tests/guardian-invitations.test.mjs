import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import ts from 'typescript';

const FAMILY = '00000000-0000-4000-8000-000000000713';
const secret = 'a'.repeat(64);
function client(mock) {
  const source = readFileSync(new URL('../src/guardian-invitations.ts', import.meta.url), 'utf8');
  const script = ts.transpileModule(source, { compilerOptions: {
    module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022,
  } }).outputText;
  const exports = {};
  runInNewContext(script, { exports, fetch: mock });
  return exports;
}
const json = (status, data) => ({ status, ok: status >= 200 && status < 300, json: async () => data });

test('issues invitation using same-origin session and dedicated CSRF', async () => {
  const calls = [];
  const api = client(async (url, opts) => {
    calls.push({ url, opts });
    return url.endsWith('invitation-token') ? json(200, { token: secret })
      : json(201, { invitationToken: secret });
  });
  assert.equal(await api.issueGuardianInvitation(FAMILY, 'adult@example.invalid'), secret);
  assert.equal(calls[0].opts.credentials, 'same-origin');
  assert.equal(calls[1].opts.headers['X-Academia-CSRF'], secret);
  assert.equal(calls[1].opts.method, 'POST');
  assert.deepEqual(JSON.parse(calls[1].opts.body), { email: 'adult@example.invalid' });
});

test('accepts invitation with no token URL parameter or persistence', async () => {
  const calls = [];
  const api = client(async (url, opts) => {
    calls.push({ url, opts });
    return url.endsWith('invitation-token') ? json(200, { token: secret })
      : json(200, { familyId: FAMILY });
  });
  assert.equal(await api.acceptGuardianInvitation(' ' + secret + ' '), FAMILY);
  assert.equal(calls[1].url, '/api/guardian-invitations/accept');
  assert.deepEqual(JSON.parse(calls[1].opts.body), { invitationToken: secret });
});

test('fails closed on invalid CSRF and forbidden responses', async () => {
  const invalid = client(async () => json(200, { token: 'invalid' }));
  await assert.rejects(invalid.issueGuardianInvitation(FAMILY, 'adult@example.invalid'), /Token de seguridad/);
  const forbidden = client(async url => url.endsWith('invitation-token')
    ? json(200, { token: secret }) : json(404, {}));
  await assert.rejects(forbidden.acceptGuardianInvitation(secret), /no está autorizada/);
});
