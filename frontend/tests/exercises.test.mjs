import { test, afterEach } from 'node:test';
import assert from 'node:assert/strict';
import { answerExercise, getStudentPractice, requestExercise } from '../src/exercises.ts';

const topic = '00000000-0000-4000-8029-000000000051';
const exercise = '00000000-0000-4000-8029-000000000061';
const token = 'a'.repeat(64);
const previous = globalThis.fetch;
afterEach(() => { globalThis.fetch = previous; });
const json = (status, data) => ({ status, ok: status >= 200 && status < 300, json: async () => data });
const proposed = { id: exercise, topicId: topic, topicName: 'Fracciones', prompt: 'Explica', hint: 'Piensa',
  model: 'offline-demo-v1', status: 'proposed', answer: null, feedback: null };
const voided = { ...proposed, status: 'voided' };
const answered = { ...proposed, status: 'answered', answer: 'Mi respuesta',
  feedback: { criteria: [{ criterion: 'ejemplo', met: false, explanation: 'Falta un ejemplo.' }], nextStep: 'Añade uno.' } };

test('practice overview accepts formative feedback and rejects grades or malformed rows', async () => {
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/student/exercises');
    assert.equal(options.cache, 'no-store');
    return json(200, { topics: [{ id: topic, name: 'Fracciones', subjectName: 'Mates' }], exercises: [proposed, answered, voided] });
  };
  const practice = await getStudentPractice();
  assert.equal(practice.exercises[1].feedback.criteria[0].met, false);
  assert.equal(practice.exercises[2].status, 'voided');

  for (const bad of [
    { ...answered, feedback: { ...answered.feedback, criteria: [{ criterion: 'nota', met: 7, explanation: '10/10' }] } },
    { ...answered, feedback: null },
    { ...proposed, answer: 'filtrada' },
    { ...proposed, id: '../x' },
    { ...voided, answer: 'filtrada' },
    { ...proposed, status: 'graded' },
  ]) {
    globalThis.fetch = async () => json(200, { topics: [], exercises: [bad] });
    await assert.rejects(getStudentPractice(), /no válida/);
  }
});

test('requesting an exercise sends only the topic with the student CSRF token', async () => {
  const calls = [];
  globalThis.fetch = async (url, options = {}) => {
    calls.push([url, options.method ?? 'GET', options.headers?.['X-Academia-CSRF'], options.body]);
    return url.endsWith('csrf') ? json(200, { token }) : json(201, { id: exercise });
  };
  assert.equal(await requestExercise(topic), exercise);
  assert.deepEqual(calls, [
    ['/api/auth/student-csrf', 'GET', undefined, undefined],
    ['/api/student/exercises', 'POST', token, JSON.stringify({ topicId: topic })],
  ]);

  globalThis.fetch = async url => url.endsWith('csrf') ? json(200, { token }) : json(404, { error: 'not_found' });
  await assert.rejects(requestExercise(topic), /no está disponible/);
  globalThis.fetch = async url => url.endsWith('csrf') ? json(200, { token }) : json(429, { error: 'daily_quota_exceeded' });
  await assert.rejects(requestExercise(topic), /límite/);
});

test('answers are trimmed, bounded and validated before any request', async () => {
  globalThis.fetch = () => { throw new Error('unexpected network'); };
  await assert.rejects(answerExercise(exercise, '   '), /1 a 1000/);
  await assert.rejects(answerExercise(exercise, 'a'.repeat(1001)), /1 a 1000/);
  await assert.rejects(answerExercise('bad', 'Hola'), /no válido/);
  await assert.rejects(requestExercise('fractions'), /no válido/);

  let sent;
  globalThis.fetch = async (url, options = {}) => {
    if (url.endsWith('csrf')) return json(200, { token });
    sent = [url, options.headers['Content-Type'], options.body];
    return json(200, { id: exercise });
  };
  await answerExercise(exercise, '  Por ejemplo, 1/2.  ');
  assert.deepEqual(sent, [`/api/student/exercises/${exercise}/answer`, 'application/json', '{"answer":"Por ejemplo, 1/2."}']);
});
