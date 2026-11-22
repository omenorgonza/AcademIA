export async function createGuardianFamily(alias: string): Promise<string> {
  const tokenResponse = await fetch('/api/auth/family-creation-token', {
    method: 'GET',
    credentials: 'same-origin',
    cache: 'no-store',
  });

  if (!tokenResponse.ok) {
    throw new Error('No se ha podido verificar la autorización para crear la familia.');
  }

  const payload: unknown = await tokenResponse.json();
  if (!payload || typeof payload !== 'object'
    || !('token' in payload) || typeof payload.token !== 'string'
    || !/^[0-9a-f]{64}$/.test(payload.token)) {
    throw new Error('Token de seguridad no válido.');
  }

  const response = await fetch('/api/families', {
    method: 'POST',
    credentials: 'same-origin',
    cache: 'no-store',
    headers: {
      'Content-Type': 'application/json',
      'X-Academia-CSRF': payload.token,
    },
    body: JSON.stringify({ displayName: alias.trim() }),
  });

  if (response.status === 403) {
    throw new Error('No tienes autorización para crear una familia o tu sesión ha caducado.');
  }
  if (response.status === 400) {
    throw new Error('Utiliza un alias de 1 a 80 caracteres, solo letras, números, espacios o guiones.');
  }
  if (!response.ok) {
    throw new Error('No se ha podido crear la familia.');
  }

  const result: unknown = await response.json();
  if (!result || typeof result !== 'object' || !('familyId' in result)
    || typeof result.familyId !== 'string'
    || !/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(result.familyId)) {
    throw new Error('La API ha devuelto una respuesta inválida.');
  }

  return result.familyId;
}
