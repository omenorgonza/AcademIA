/** SPEC-029/030 client: formative exercises and guardian review. Feedback explains criteria; there is never a grade. */
export type PracticeTopic = { id: string; name: string; subjectName: string };
export type Criterion = { criterion: string; met: boolean; explanation: string };
export type ReviewDecision = 'confirmed' | 'overridden';
// SPEC-030: the newest guardian review; 'overridden' annuls the automatic correction and always has a comment.
export type Review = { decision: ReviewDecision; comment: string | null; reviewedAt: string };
export type ReviewEntry = Review & { reviewer: string | null };
export type Exercise = {
  id: string; topicId: string; topicName: string; prompt: string; hint: string; model: string;
  // 'voided': pending, but the topic lost the validation it was proposed under; it cannot be answered.
  status: 'proposed' | 'answered' | 'voided'; answer: string | null;
  feedback: { criteria: Criterion[]; nextStep: string } | null;
  review: Review | null;
};
export type GuardianExercise = Exercise & { reviews: ReviewEntry[] };
export type StudentPractice = { topics: PracticeTopic[]; exercises: Exercise[] };

export const MAX_ANSWER = 1000;
export const MAX_REVIEW_COMMENT = 500;
const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const base = { credentials: 'same-origin', cache: 'no-store' } as const;
const text = (value: unknown, max: number): value is string =>
  typeof value === 'string' && value.length > 0 && value.length <= max;

function isTopic(value: unknown): value is PracticeTopic {
  const item = (value ?? {}) as Record<string, unknown>;
  return typeof item.id === 'string' && uuid.test(item.id) && text(item.name, 80) && text(item.subjectName, 80);
}

function isCriterion(value: unknown): value is Criterion {
  const item = (value ?? {}) as Record<string, unknown>;
  return typeof item.criterion === 'string' && /^[a-z_]{1,32}$/.test(item.criterion)
    && typeof item.met === 'boolean' && text(item.explanation, 300);
}

function isReview(value: unknown): value is Review {
  if (!value || typeof value !== 'object') return false;
  const item = value as Record<string, unknown>;
  return (item.decision === 'confirmed' || item.decision === 'overridden')
    && (item.comment === null ? item.decision === 'confirmed' : text(item.comment, MAX_REVIEW_COMMENT))
    && typeof item.reviewedAt === 'string' && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(item.reviewedAt);
}

function isReviewEntry(value: unknown): value is ReviewEntry {
  const reviewer = isReview(value) ? (value as Record<string, unknown>).reviewer : undefined;
  return reviewer === null || text(reviewer, 254);
}

function isExercise(value: unknown): value is Exercise {
  if (!value || typeof value !== 'object') return false;
  const item = value as Record<string, unknown>;
  const feedback = item.feedback as Record<string, unknown> | null;
  const answered = item.status === 'answered';
  return typeof item.id === 'string' && uuid.test(item.id) && typeof item.topicId === 'string' && uuid.test(item.topicId)
    && text(item.topicName, 80) && text(item.prompt, 600) && text(item.hint, 300) && text(item.model, 64)
    && (answered || item.status === 'proposed' || item.status === 'voided')
    && (answered ? text(item.answer, MAX_ANSWER) : item.answer === null)
    && (answered
      ? !!feedback && typeof feedback === 'object' && Array.isArray(feedback.criteria)
        && feedback.criteria.length > 0 && feedback.criteria.every(isCriterion) && text(feedback.nextStep, 300)
      : feedback === null)
    // Only an answered exercise can carry a review.
    && (item.review === null || (answered && isReview(item.review)));
}

function isGuardianExercise(value: unknown): value is GuardianExercise {
  if (!isExercise(value)) return false;
  const reviews = (value as Record<string, unknown>).reviews;
  return Array.isArray(reviews) && reviews.length <= 20 && (reviews.length === 0) === (value.review === null)
    && reviews.every(isReviewEntry);
}

async function csrf(path: string): Promise<string> {
  const response = await fetch(path, base);
  if (!response.ok) throw new Error('No se ha podido validar la sesión.');
  const payload: unknown = await response.json();
  if (!payload || typeof payload !== 'object' || !('token' in payload)
    || typeof payload.token !== 'string' || !/^[a-f0-9]{64}$/.test(payload.token)) {
    throw new Error('Token de seguridad inválido.');
  }
  return payload.token;
}

async function post(path: string, body: object, csrfPath = '/api/auth/student-csrf'): Promise<Response> {
  const token = await csrf(csrfPath);
  return fetch(path, {
    ...base, method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Academia-CSRF': token },
    body: JSON.stringify(body),
  });
}

function failure(status: number, fallback: string): Error {
  if (status === 429) return new Error('Has llegado al límite de ejercicios de hoy. Vuelve mañana.');
  if (status === 404) return new Error('Ese tema no está disponible para practicar.');
  return new Error(fallback);
}

export async function getStudentPractice(): Promise<StudentPractice> {
  const response = await fetch('/api/student/exercises', base);
  if (!response.ok) throw new Error('No se pudieron cargar tus ejercicios.');
  const payload = (await response.json()) as Record<string, unknown> | null;
  if (!payload || !Array.isArray(payload.topics) || !payload.topics.every(isTopic)
    || !Array.isArray(payload.exercises) || !payload.exercises.every(isExercise)) {
    throw new Error('Respuesta de ejercicios no válida.');
  }
  return { topics: payload.topics, exercises: payload.exercises };
}

export async function requestExercise(topicId: string): Promise<string> {
  if (!uuid.test(topicId)) throw new Error('Tema no válido.');
  const response = await post('/api/student/exercises', { topicId });
  if (!response.ok) throw failure(response.status, 'No se ha podido pedir el ejercicio.');
  const payload = (await response.json()) as Record<string, unknown> | null;
  if (!payload || typeof payload.id !== 'string' || !uuid.test(payload.id)) throw new Error('Ejercicio no válido.');
  return payload.id;
}

export async function answerExercise(exerciseId: string, answer: string): Promise<void> {
  const trimmed = answer.trim();
  if (!uuid.test(exerciseId)) throw new Error('Ejercicio no válido.');
  if (trimmed.length === 0 || trimmed.length > MAX_ANSWER) {
    throw new Error(`Escribe una respuesta de 1 a ${MAX_ANSWER} caracteres.`);
  }
  const response = await post(`/api/student/exercises/${exerciseId}/answer`, { answer: trimmed });
  if (!response.ok) throw failure(response.status, 'No se ha podido enviar tu respuesta.');
}

/** SPEC-030: a guardian of the family reads every exercise with its review history. */
export async function getGuardianExercises(familyId: string, studentId: string): Promise<GuardianExercise[]> {
  if (!uuid.test(familyId) || !uuid.test(studentId)) throw new Error('Perfil no válido.');
  const response = await fetch(`/api/families/${familyId}/demo-students/${studentId}/exercises`, base);
  if (!response.ok) throw new Error('No se pudieron cargar los ejercicios del alumno.');
  const payload = (await response.json()) as Record<string, unknown> | null;
  if (!payload || !Array.isArray(payload.exercises) || !payload.exercises.every(isGuardianExercise)) {
    throw new Error('Respuesta de ejercicios no válida.');
  }
  return payload.exercises;
}

/** Confirms or overrides an automatic correction; overriding always needs a comment for the student. */
export async function reviewExercise(
  familyId: string, studentId: string, exerciseId: string, decision: ReviewDecision, comment: string,
): Promise<void> {
  const trimmed = comment.trim();
  if (![familyId, studentId, exerciseId].every(id => uuid.test(id))) throw new Error('Ejercicio no válido.');
  if (decision !== 'confirmed' && decision !== 'overridden') throw new Error('Decisión no válida.');
  if (trimmed.length > MAX_REVIEW_COMMENT || (decision === 'overridden' && trimmed.length === 0)) {
    throw new Error(`Escribe un comentario de hasta ${MAX_REVIEW_COMMENT} caracteres (obligatorio para anular la corrección).`);
  }
  const response = await post(`/api/families/${familyId}/demo-students/${studentId}/exercises/${exerciseId}/review`,
    trimmed === '' ? { decision } : { decision, comment: trimmed }, '/api/auth/progress-csrf');
  if (response.status === 409) throw new Error('Este ejercicio ya tiene el máximo de revisiones.');
  if (!response.ok) throw new Error('No se ha podido guardar la revisión.');
}
