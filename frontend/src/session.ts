/**
 * Same-origin Symfony API client. Vite proxies /api only in development.
 * Never persist passwords, cookies or user IDs to browser storage.
 */
/**
 * studentAccess marks a code-only student session (SPEC-028); the server enforces it anyway.
 * logoutToken is the CSRF token that signing out requires (SPEC-040); it lives in memory only.
 */
export type Session = { authenticated: true; userId: string; studentAccess: boolean; logoutToken: string };

export type Credentials = { email: string; password: string };

const JSON_HEADERS = { 'Content-Type': 'application/json' } as const;

export async function fetchSession(signal?: AbortSignal): Promise<Session | null> {
  const response = await fetch('/api/auth/me', {
    method: 'GET',
    credentials: 'same-origin',
    cache: 'no-store',
    signal,
  });

  if (response.status === 401) {
    return null;
  }

  if (!response.ok) {
    throw new Error('No se ha podido comprobar la sesión.');
  }

  const payload: unknown = await response.json();
  if (
    typeof payload !== 'object' || payload === null ||
    !('authenticated' in payload) || payload.authenticated !== true ||
    !('userId' in payload) || typeof payload.userId !== 'string'
  ) {
    throw new Error('Respuesta de sesión no válida.');
  }

  return {
    authenticated: true,
    userId: payload.userId,
    studentAccess: 'studentAccess' in payload && payload.studentAccess === true,
    logoutToken: 'logoutToken' in payload && typeof payload.logoutToken === 'string' ? payload.logoutToken : '',
  };
}

export async function signIn(credentials: Credentials): Promise<Session> {
  const response = await fetch('/api/auth/login', {
    method: 'POST',
    credentials: 'same-origin',
    headers: JSON_HEADERS,
    body: JSON.stringify(credentials),
  });

  if (!response.ok) {
    if (response.status === 401 || response.status === 400 || response.status === 429) {
      throw new Error('No se ha podido iniciar sesión. Revisa las credenciales o inténtalo más tarde.');
    }

    throw new Error('El servidor no ha podido completar el acceso.');
  }

  const session = await fetchSession();
  if (session === null) {
    throw new Error('No se ha podido verificar la sesión iniciada.');
  }

  return session;
}

export async function signOut(logoutToken = ''): Promise<void> {
  // Symfony may redirect after invalidating the cookie. The actual session
  // must be rechecked rather than treating a redirect as confirmation.
  try {
    await fetch('/api/auth/logout', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'X-Academia-CSRF': logoutToken },
    });
  } catch {
    // Still validate whether the session remains active.
  }

  const session = await fetchSession();
  if (session !== null) {
    throw new Error('No se ha confirmado el cierre de sesión.');
  }
}
