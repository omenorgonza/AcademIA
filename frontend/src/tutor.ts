export type TutorAnswer = {explanation: string; exercise: string; hint: string; model: string};
export type Topic = 'fractions' | 'equations' | 'reading';
export type Level = 'primary' | 'secondary';
const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
export async function tutorExplain(familyId: string, topic: Topic, level: Level): Promise<TutorAnswer> {
  if (!uuid.test(familyId) || !['fractions', 'equations', 'reading'].includes(topic)
    || !['primary', 'secondary'].includes(level)) throw new Error('Solicitud educativa inválida.');
  const csrf = await fetch('/api/auth/tutor-csrf', {credentials: 'same-origin', cache: 'no-store'});
  if (!csrf.ok) throw new Error('No se pudo validar la sesión.');
  const token: unknown = await csrf.json();
  if (!token || typeof token !== 'object' || !('token' in token)
    || typeof token.token !== 'string' || !/^[0-9a-f]{64}$/.test(token.token))
    throw new Error('Token de seguridad inválido.');
  const response = await fetch(`/api/families/${familyId}/tutor/explain`, {
    method: 'POST', credentials: 'same-origin', cache: 'no-store',
    headers: {'Content-Type': 'application/json', 'X-Academia-CSRF': token.token},
    body: JSON.stringify({topic, level}),
  });
  if (response.status === 429) throw new Error('Has alcanzado el límite diario de 20 consultas de demostración.');
  if (!response.ok) throw new Error('No se pudo obtener la explicación.');
  const data: unknown = await response.json();
  if (!data || typeof data !== 'object' || !('answer' in data) || !data.answer
    || typeof data.answer !== 'object') throw new Error('Respuesta educativa inválida.');
  const answer = data.answer as Record<string, unknown>;
  if (!['explanation', 'exercise', 'hint', 'model'].every(key =>
    typeof answer[key] === 'string' && (answer[key] as string).length > 0
      && (answer[key] as string).length <= 1000)) throw new Error('Respuesta educativa inválida.');
  return answer as TutorAnswer;
}
