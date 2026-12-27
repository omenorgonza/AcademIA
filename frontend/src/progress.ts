/** SPEC-030 client: progress summary. Counts of criteria met, never a grade. */
export type Counters = { reviewed: number; overridden: number; criteriaMet: number; criteriaTotal: number };
export type TopicProgress = Counters & { topicId: string; topicName: string; subjectName: string; answered: number };
export type WeekProgress = Counters & { weekStart: string; answered: number };
export type ActivityCount = { completed: number; total: number };
export type ProgressSummary = {
  exercises: Counters & { proposed: number; answered: number; voided: number };
  topics: TopicProgress[];
  weeks: WeekProgress[];
  // withNote only reaches guardians: guardian notes (SPEC-027) stay private.
  activities: { assignments: ActivityCount; exams: ActivityCount; withNote?: number };
};

const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const base = { credentials: 'same-origin', cache: 'no-store' } as const;
const count = (value: unknown): value is number => Number.isInteger(value) && (value as number) >= 0;
const text = (value: unknown): value is string => typeof value === 'string' && value.length > 0 && value.length <= 80;

function counters(value: unknown, extra: string[]): boolean {
  const item = (value ?? {}) as Record<string, unknown>;
  return ['reviewed', 'overridden', 'criteriaMet', 'criteriaTotal', ...extra].every(key => count(item[key]))
    && (item.criteriaMet as number) <= (item.criteriaTotal as number);
}

function isTopic(value: unknown): value is TopicProgress {
  const item = (value ?? {}) as Record<string, unknown>;
  return counters(value, ['answered']) && typeof item.topicId === 'string' && uuid.test(item.topicId)
    && text(item.topicName) && text(item.subjectName);
}

function isWeek(value: unknown): value is WeekProgress {
  const item = (value ?? {}) as Record<string, unknown>;
  return counters(value, ['answered']) && typeof item.weekStart === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(item.weekStart);
}

function isActivityCount(value: unknown): value is ActivityCount {
  const item = (value ?? {}) as Record<string, unknown>;
  return count(item.completed) && count(item.total) && item.completed <= item.total;
}

export function isProgressSummary(value: unknown, guardian: boolean): value is ProgressSummary {
  if (!value || typeof value !== 'object') return false;
  const item = value as Record<string, unknown>;
  const activities = (item.activities ?? {}) as Record<string, unknown>;
  // Rejects any grade-like field the server might ever add.
  return Object.keys(item).sort().join() === 'activities,exercises,topics,weeks'
    && counters(item.exercises, ['proposed', 'answered', 'voided'])
    && Array.isArray(item.topics) && item.topics.every(isTopic)
    && Array.isArray(item.weeks) && item.weeks.length <= 8 && item.weeks.every(isWeek)
    && isActivityCount(activities.assignments) && isActivityCount(activities.exams)
    && (guardian ? count(activities.withNote) : !('withNote' in activities));
}

async function load(path: string, guardian: boolean): Promise<ProgressSummary> {
  const response = await fetch(path, base);
  if (!response.ok) throw new Error('No se pudo cargar el progreso.');
  const payload: unknown = await response.json();
  if (!isProgressSummary(payload, guardian)) throw new Error('Respuesta de progreso no válida.');
  return payload;
}

export function getStudentProgress(): Promise<ProgressSummary> {
  return load('/api/student/progress', false);
}

export async function getGuardianProgress(familyId: string, studentId: string): Promise<ProgressSummary> {
  if (!uuid.test(familyId) || !uuid.test(studentId)) throw new Error('Perfil no válido.');
  return load(`/api/families/${familyId}/demo-students/${studentId}/progress`, true);
}
