export type FamilyContext = {
  familyId: string;
  role: 'guardian' | 'student';
};

function isFamilyContext(value: unknown): value is FamilyContext {
  if (typeof value !== 'object' || value === null) return false;

  const record = value as Record<string, unknown>;
  return typeof record.familyId === 'string'
    && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(record.familyId)
    && (record.role === 'guardian' || record.role === 'student');
}

/** Read only; roles are returned by Symfony, never selected by the browser. */
export async function fetchMyFamilies(signal?: AbortSignal): Promise<FamilyContext[]> {
  const response = await fetch('/api/auth/families', {
    method: 'GET',
    credentials: 'same-origin',
    cache: 'no-store',
    signal,
  });

  if (response.status === 401) {
    throw new Error('La sesión ha caducado. Inicia sesión de nuevo.');
  }

  if (!response.ok) {
    throw new Error('No se han podido recuperar los permisos familiares.');
  }

  const body: unknown = await response.json();
  if (typeof body !== 'object' || body === null || !('families' in body)
    || !Array.isArray(body.families) || !body.families.every(isFamilyContext)) {
    throw new Error('La respuesta de familias no es válida.');
  }

  return body.families;
}
