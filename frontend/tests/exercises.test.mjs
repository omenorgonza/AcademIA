import { test, afterEach } from 'node:test';
import assert from 'node:assert/strict';
import {
  answerExercise, getGuardianExercises, getStudentPractice, requestExercise, reviewExercise,
} from '../src/exercises.ts';

const topic = '00000000-0000-4000-8029-000000000051';
const exercise = '00000000-0000-4000-8029-000000000061';
const token = 'a'.repeat(64);
const previous = globalThis.fetch;
afterEach(() => { globalThis.fetch = previous; });
const json = (status, data) => ({ status, ok: status >= 200 && status < 300, json: async () => data });
const proposed = { id: exercise, topicId: topic, topicName: 'Fracciones', prompt: 'Explica', hint: 'Piensa',
  model: 'offline-demo-v1', status: 'proposed', answer: null, feedback: null, review: null };
const voided = { ...proposed, status: 'voided' };
const answered = { ...proposed, status: 'answered', answer: 'Mi respuesta',
  feedback: { criteria: [{ criterion: 'ejemplo', met: false, explanation: 'Falta un ejemplo.' }], nextStep: 'Añade uno.' } };
const overridden = { decision: 'overridden', comment: 'Repasa el denominador.', reviewedAt: '2027-03-01T10:00:00Z' };

test('practice overview accepts formative feedback and rejects grades or malformed rows', async () => {
  globalThis.fetch = async (url, options) => {
    assert.equal(url, '/api/student/exercises');
    assert.equal(options.cache, 'no-store');
    return json(200, { topics: [{ id: topic, name: 'Fracciones', subjectName: 'Mates' }],
      exercises: [proposed, answered, voided, { ...answered, review: overridden }] });
  };
  const practice = await getStudentPractice();
  assert.equal(practice.exercises[1].feedback.criteria[0].met, false);
  assert.equal(practice.exercises[2].status, 'voided');
  assert.equal(practice.exercises[3].review.comment, 'Repasa el denominador.');

  for (const bad of [
    { ...answered, review: undefined },
    { ...proposed, review: overridden },
    { ...answered, review: { ...overridden, comment: null } },
    { ...answered, review: { ...overridden, decision: 'graded' } },
    { ...answered, review: { ...overridden, reviewedAt: 'ayer' } },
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

const family = '00000000-0000-4000-8030-000000000011';
const student = '00000000-0000-4000-8030-000000000021';

test('SPEC-030: guardian listing needs a history consistent with the effective review', async () => {
  const entry = { ...overridden, reviewer: 'tutor@example.invalid' };
  const reviewed = { ...answered, review: overridden, reviews: [entry, { ...entry, decision: 'confirmed', comment: null }] };
  globalThis.fetch = async (url, options) => {
    assert.equal(url, `/api/families/${family}/demo-students/${student}/exercises`);
    assert.equal(options.cache, 'no-store');
    return json(200, { exercises: [reviewed, { ...answered, reviews: [] }] });
  };
  assert.equal((await getGuardianExercises(family, student))[0].reviews[0].reviewer, 'tutor@example.invalid');

  for (const bad of [
    { ...answered },
    { ...answered, reviews: [entry] },
    { ...reviewed, reviews: [] },
    { ...reviewed, reviews: [{ ...overridden }] },
    { ...reviewed, reviews: [{ ...entry, reviewer: 7 }] },
  ]) {
    globalThis.fetch = async () => json(200, { exercises: [bad] });
    await assert.rejects(getGuardianExercises(family, student), /no válida/);
  }
  await assert.rejects(getGuardianExercises('../x', student), /no válido/);
});

test('SPEC-030: a review uses the progress CSRF and overriding needs a comment', async () => {
  globalThis.fetch = () => { throw new Error('unexpected network'); };
  await assert.rejects(reviewExercise(family, student, exercise, 'overridden', '   '), /obligatorio/);
  await assert.rejects(reviewExercise(family, student, exercise, 'confirmed', 'a'.repeat(501)), /500/);
  await assert.rejects(reviewExercise(family, student, exercise, 'graded', ''), /no válida/);
  await assert.rejects(reviewExercise(family, student, 'bad', 'confirmed', ''), /no válido/);

  const calls = [];
  globalThis.fetch = async (url, options = {}) => {
    calls.push([url, options.method ?? 'GET', options.headers?.['X-Academia-CSRF'], options.body]);
    return url.endsWith('csrf') ? json(200, { token }) : json(201, { id: exercise });
  };
  await reviewExercise(family, student, exercise, 'confirmed', '  ');
  await reviewExercise(family, student, exercise, 'overridden', ' Repasa el denominador. ');
  const path = `/api/families/${family}/demo-students/${student}/exercises/${exercise}/review`;
  assert.deepEqual(calls, [
    ['/api/auth/progress-csrf', 'GET', undefined, undefined],
    [path, 'POST', token, '{"decision":"confirmed"}'],
    ['/api/auth/progress-csrf', 'GET', undefined, undefined],
    [path, 'POST', token, '{"decision":"overridden","comment":"Repasa el denominador."}'],
  ]);

  globalThis.fetch = async url => url.endsWith('csrf') ? json(200, { token }) : json(409, { error: 'review_limit_reached' });
  await assert.rejects(reviewExercise(family, student, exercise, 'confirmed', ''), /máximo/);
});
