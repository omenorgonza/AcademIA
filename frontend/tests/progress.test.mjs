import { test, afterEach } from 'node:test';
import assert from 'node:assert/strict';
import { getGuardianProgress, getStudentProgress } from '../src/progress.ts';

const family = '00000000-0000-4000-8030-000000000011';
const student = '00000000-0000-4000-8030-000000000021';
const topic = '00000000-0000-4000-8030-000000000051';
const previous = globalThis.fetch;
afterEach(() => { globalThis.fetch = previous; });
const json = (status, data) => ({ status, ok: status >= 200 && status < 300, json: async () => data });
const counters = { reviewed: 1, overridden: 1, criteriaMet: 2, criteriaTotal: 3 };
const summary = {
  exercises: { proposed: 1, answered: 2, voided: 0, ...counters },
  topics: [{ topicId: topic, topicName: 'Fracciones', subjectName: 'Mates', answered: 2, ...counters }],
  weeks: [{ weekStart: '2027-03-01', answered: 2, ...counters }],
  activities: { assignments: { completed: 1, total: 2 }, exams: { completed: 0, total: 1 } },
};

test('student progress is fetched no-store and must not reveal guardian notes', async () => {
  globalThis.fetch = async (url, options) => {
    assert.deepEqual([url, options.credentials, options.cache], ['/api/student/progress', 'same-origin', 'no-store']);
    return json(200, summary);
  };
  assert.equal((await getStudentProgress()).exercises.criteriaMet, 2);

  globalThis.fetch = async () => json(200, { ...summary, activities: { ...summary.activities, withNote: 1 } });
  await assert.rejects(getStudentProgress(), /no válida/);
  globalThis.fetch = async () => json(404, { error: 'not_found' });
  await assert.rejects(getStudentProgress(), /No se pudo/);
});

test('guardian progress requires the note count and rejects grades or inconsistent counters', async () => {
  const guardian = { ...summary, activities: { ...summary.activities, withNote: 1 } };
  globalThis.fetch = async url => {
    assert.equal(url, `/api/families/${family}/demo-students/${student}/progress`);
    return json(200, guardian);
  };
  assert.equal((await getGuardianProgress(family, student)).activities.withNote, 1);

  for (const bad of [
    summary,
    { ...guardian, grade: 9 },
    { ...guardian, exercises: { ...guardian.exercises, criteriaMet: 4 } },
    { ...guardian, exercises: { ...guardian.exercises, answered: -1 } },
    { ...guardian, topics: [{ ...summary.topics[0], topicId: '../x' }] },
    { ...guardian, weeks: [{ ...summary.weeks[0], weekStart: 'lunes' }] },
    { ...guardian, weeks: Array(9).fill(summary.weeks[0]) },
    { ...guardian, activities: { ...guardian.activities, exams: { completed: 2, total: 1 } } },
  ]) {
    globalThis.fetch = async () => json(200, bad);
    await assert.rejects(getGuardianProgress(family, student), /no válida/);
  }
  await assert.rejects(getGuardianProgress('../x', student), /no válido/);
});
