/** Invitation tokens are ephemeral bearer credentials: never place in a URL or localStorage. */
async function csrfToken(): Promise<string> {
  const response = await fetch('/api/auth/guardian-invitation-token', {
    method: 'GET', credentials: 'same-origin', cache: 'no-store',
  });
  if (!response.ok) throw new Error('No se ha podido comprobar la sesión.');
  const data: unknown = await response.json();
  if (!data || typeof data !== 'object' || !('token' in data)
      || typeof data.token !== 'string' || !/^[0-9a-f]{64}$/.test(data.token)) {
    throw new Error('Token de seguridad inválido.');
  }
  return data.token;
}

async function send(path: string, payload: unknown): Promise<Record<string, unknown>> {
  const token = await csrfToken();
  const response = await fetch(path, {
    method: 'POST', credentials: 'same-origin', cache: 'no-store',
    headers: { 'Content-Type': 'application/json', 'X-Academia-CSRF': token },
    body: JSON.stringify(payload),
  });
  if (!response.ok) {
    throw new Error(response.status === 429
      ? 'Has alcanzado el límite de invitaciones. Prueba más tarde.'
      : 'La operación no está autorizada o la invitación ha caducado.');
  }
  const result: unknown = await response.json();
  if (!result || typeof result !== 'object') throw new Error('Respuesta de servidor no válida.');
  return result as Record<string, unknown>;
}

export async function issueGuardianInvitation(familyId: string, email: string): Promise<string> {
  if (!/^[0-9a-f-]{36}$/i.test(familyId)) throw new Error('Familia no válida.');
  const result = await send('/api/families/' + familyId + '/guardian-invitations', { email });
  if (typeof result.invitationToken !== 'string' || !/^[0-9a-f]{64}$/.test(result.invitationToken)) {
    throw new Error('No se ha recibido una invitación válida.');
  }
  return result.invitationToken;
}

export async function acceptGuardianInvitation(invitationToken: string): Promise<string> {
  const result = await send('/api/guardian-invitations/accept', { invitationToken: invitationToken.trim() });
  if (typeof result.familyId !== 'string' || !/^[0-9a-f-]{36}$/i.test(result.familyId)) {
    throw new Error('Respuesta de familia no válida.');
  }
  return result.familyId;
}
