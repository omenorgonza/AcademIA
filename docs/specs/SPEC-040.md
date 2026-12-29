# SPEC-040 — Sesiones y acceso: límite de intentos, CSRF al cerrar sesión y caducidad absoluta

Issue #93 · Cierra los hallazgos A-06, A-07 y A-08 (riesgo bajo) de la [auditoría V1](../security/V1-audit.md).

## Problema
- **A-06.** `POST /api/auth/student-access` no limitaba los intentos de canje de código.
- **A-07.** `POST /api/auth/logout` no exigía token CSRF. Solo lo protegía la cookie SameSite Strict.
- **A-08.** Las sesiones no tenían caducidad absoluta: dependían del `gc_maxlifetime` de PHP, que es probabilístico y en Debian lo aplica un cron con el valor de `php.ini`.

## Contrato
### A-06 · Límite de intentos por IP
- Limitador `student_access` de `symfony/rate-limiter` (`config/packages/framework.yaml`): ventana deslizante de **5 intentos por minuto y por IP** (`Request::getClientIp()`).
- Cuenta cada intento que llega a comprobar el código, incluidos los códigos mal formados. No cuentan las peticiones rechazadas antes (piloto desactivado, sesión ya iniciada, `Content-Type` no JSON o cuerpo inválido).
- El intento N+1 responde **429** `{"error":"too_many_attempts"}` con `Retry-After`, aunque el código sea válido. El código no se consume.
- Un canje correcto reinicia el contador de esa IP, como `login_throttling` en el login de tutores.
- Sin componente Lock (`lock_factory: null`): dos peticiones simultáneas pueden contar como una. Es aceptable con 80 bits de entropía.
- El frontend muestra «Demasiados intentos. Espera un minuto…» ante un 429.

### A-07 · CSRF al cerrar sesión
- `GET /api/auth/me` devuelve además `logoutToken`, un token de 64 hex guardado en la sesión (`academia.logout_csrf`) y con `Cache-Control: private, no-store`.
- `LogoutCsrfGuard` (petición, prioridad 16, antes del firewall) responde **403** a `/api/auth/logout` si no hay sesión previa o si la cabecera `X-Academia-CSRF` no coincide (`hash_equals`). Con token válido, el firewall cierra la sesión como antes.
- El cliente React guarda el token solo en memoria, dentro de la sesión verificada, y lo envía en `signOut(logoutToken)`. Después sigue comprobando `/api/auth/me`.

### A-08 · Caducidad absoluta y por inactividad
- Al iniciar sesión (`JsonLoginSuccessHandler` para tutores y `StudentAccessRedeemController` para alumnos) se guarda `academia.session_started_at`.
- `SessionLifetimePolicy` (petición, prioridad 6, entre el firewall y `StudentSessionBoundary`) invalida la sesión y responde **401** cuando:
  - han pasado **8 h** desde el login de un tutor o **2 h** desde el de un alumno;
  - han pasado **60 min** desde la petición anterior (metadatos de la sesión);
  - la sesión autenticada no tiene marca (abierta antes de este cambio).
- `framework.session.gc_maxlifetime: 3600`, alineado con la inactividad.

## Aceptación
1. El intento N+1 recibe 429, y otra IP puede canjear el mismo código (`SessionSecurityHttpTest::testCodeGuessesAreLimitedPerClientIp`).
2. El logout sin CSRF o con un token falso falla con 403 y mantiene la sesión. Con el token de `/api/auth/me` funciona. Se prueba para tutor y alumno (`testLogoutRequiresTheSessionCsrfTokenForEachRole` y `auth-http-smoke.sh`).
3. Una sesión caducada recibe 401 en la siguiente petición, para cada rol (`testExpiredSessionGets401OnTheNextRequestForEachRole` y `SessionLifetimePolicyTest`).
4. Playwright: entrar, cerrar sesión y volver a entrar (`SPEC-040: logout needs the session CSRF token…`).
5. CI `checks` en verde.

## Compatibilidad
- `/api/auth/me` añade un campo. El cliente lo trata como opcional, así que las pruebas de `frontend/tests` no cambian.
- Las sesiones abiertas antes del despliegue caducan en su siguiente petición. Basta con volver a entrar.
- Sin migraciones ni cambios de permisos entre familias.

## Fuera de alcance
- Límite global o por familia del canje (solo por IP). Detrás de un proxy hará falta configurar `trusted_proxies` para que la IP sea la del cliente.
- Aviso en la interfaz antes de que caduque la sesión.
