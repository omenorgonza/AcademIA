import {test, afterEach} from 'node:test';
import assert from 'node:assert/strict';
import {getWeeklyPlan} from '../src/weekly-plan.ts';
const id = '12345678-1234-1234-1234-123456789012';
const previous = globalThis.fetch;
afterEach(() => {globalThis.fetch = previous;});
test('rejects invalid weekly budget before request', async () => {
  globalThis.fetch = () => {throw new Error('unexpected network');};
  await assert.rejects(getWeeklyPlan(id, id, '2026-11-23', 181), /inválidos/);
});
test('validates seven-day response from same-origin API', async () => {
  globalThis.fetch = async (url, options) => {
    assert.match(url, /weekly-plan\?studentId=/);
    assert.equal(options.credentials, 'same-origin');
    return {ok: true, json: async () => ({plan: {
      weekStart: '2026-11-23', dailyBudgetMinutes: 60,
      days: Array.from({length: 7}, () => ({date: '2026-11-23', minutesUsed: 0, items: []})),
      unscheduled: [],
    }})};
  };
  assert.equal((await getWeeklyPlan(id, id, '2026-11-23', 60)).days.length, 7);
});
test('rejects malformed plan', async () => {
  globalThis.fetch = async () => ({ok: true, json: async () => ({plan: {days: []}})});
  await assert.rejects(getWeeklyPlan(id, id, '2026-11-23', 60), /inválida/);
});
