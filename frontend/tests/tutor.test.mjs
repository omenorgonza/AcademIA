import {test, afterEach} from 'node:test';
import assert from 'node:assert/strict';
import {tutorExplain} from '../src/tutor.ts';
const id = '12345678-1234-1234-1234-123456789012';
const previous = globalThis.fetch;
afterEach(() => {globalThis.fetch = previous;});
test('rejects arbitrary prompts without network', async () => {
  globalThis.fetch = () => {throw Error('unexpected network');};
  await assert.rejects(tutorExplain(id, 'write about my child', 'primary'), /inválida/);
});
test('uses CSRF and session only and parses a fixed demonstration answer', async () => {
  let calls = 0;
  globalThis.fetch = async (url, init) => {
    assert.equal(init.credentials, 'same-origin');
    assert.equal(init.cache, 'no-store');
    calls++;
    if (calls === 1) {
      assert.equal(url, '/api/auth/tutor-csrf');
      return {ok: true, json: async () => ({token: 'a'.repeat(64)})};
    }
    assert.equal(init.method, 'POST');
    assert.equal(init.headers['X-Academia-CSRF'], 'a'.repeat(64));
    assert.deepEqual(JSON.parse(init.body), {topic: 'fractions', level: 'primary'});
    return {ok: true, json: async () => ({answer: {explanation: 'a', exercise: 'b', hint: 'c', model: 'offline-demo-v1'}})};
  };
  assert.equal((await tutorExplain(id, 'fractions', 'primary')).model, 'offline-demo-v1');
  assert.equal(calls, 2);
});

test('shows daily quota exhaustion without leaking server payload', async () => {
  let calls = 0;
  globalThis.fetch = async () => {
    calls++;
    if (calls === 1) return {ok: true, json: async () => ({token: 'a'.repeat(64)})};
    return {ok: false, status: 429};
  };
  await assert.rejects(tutorExplain(id, 'fractions', 'secondary'), /límite diario/);
  assert.equal(calls, 2);
});
