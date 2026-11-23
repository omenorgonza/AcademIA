export type WeeklyPlan = {
  weekStart: string; dailyBudgetMinutes: number;
  days: Array<{date: string; minutesUsed: number; items: Array<{id: string; title: string; estimatedMinutes: number; kind: string}>}>;
  unscheduled: Array<{id: string; title: string; reason: string; dueDate: string}>;
};
const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
export async function getWeeklyPlan(familyId: string, studentId: string, weekStart: string, dailyMinutes: number): Promise<WeeklyPlan> {
  if (!uuid.test(familyId) || !uuid.test(studentId) || !/^\d{4}-\d{2}-\d{2}$/.test(weekStart)
      || !Number.isInteger(dailyMinutes) || dailyMinutes < 15 || dailyMinutes > 180)
    throw new Error('Parámetros de planificación inválidos.');
  const search = new URLSearchParams({studentId, weekStart, dailyMinutes: String(dailyMinutes)});
  const response = await fetch(`/api/families/${familyId}/weekly-plan?${search}`, {
    credentials: 'same-origin', cache: 'no-store',
  });
  if (!response.ok) throw new Error('No se pudo generar la propuesta semanal.');
  const payload: unknown = await response.json();
  if (!payload || typeof payload !== 'object' || !('plan' in payload) || !payload.plan
      || typeof payload.plan !== 'object' || !('days' in payload.plan)
      || !Array.isArray(payload.plan.days) || payload.plan.days.length !== 7
      || !('unscheduled' in payload.plan) || !Array.isArray(payload.plan.unscheduled)
      || !('dailyBudgetMinutes' in payload.plan) || typeof payload.plan.dailyBudgetMinutes !== 'number')
    throw new Error('Respuesta de planificación inválida.');
  return payload.plan as WeeklyPlan;
}
