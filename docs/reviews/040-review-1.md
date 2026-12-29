# SPEC-040 · Revisión 1 de la issue #93

Base local `cf7ab79` más cambios sin commit. Autor: agente Claude. **Sin ejecución de pruebas acreditada.**

## Cambios
- **A-06.** Limitador `student_access` (ventana deslizante, 5/min por IP) en `framework.yaml`, inyectado en `StudentAccessRedeemController` desde `services.yaml`. Se consume justo antes de comprobar el código. El intento N+1 recibe 429 con `Retry-After`, y un canje correcto reinicia el contador. Mensaje de 429 en `student-access.ts`.
- **A-07.** `LogoutCsrfGuard` (prioridad 16, antes del firewall) exige `X-Academia-CSRF` con el token de sesión `academia.logout_csrf`. `/api/auth/me` lo entrega como `logoutToken` y ahora responde con `no-store`. `SessionCsrfTokenController::issue` reúne la generación del token. React lo pasa de la sesión verificada a `signOut(logoutToken)`.
- **A-08.** `SessionLifetimePolicy` (prioridad 6) aplica 8 h al tutor, 2 h al alumno y 60 min de inactividad. Si la sesión ha caducado, la invalida y responde 401. La marca se guarda en `JsonLoginSuccessHandler` y en el canje del alumno. `gc_maxlifetime: 3600`.
- **Pruebas.** `SessionSecurityHttpTest` (HTTP sobre PostgreSQL), `SessionLifetimePolicyTest` (unitaria), `auth-http-smoke.sh` (logout sin token → 403; con token → 302/204) y un E2E de Playwright: entrar, logout sin CSRF rechazado, salir y volver a entrar.

## Hallazgos de la revisión
- **Pruebas existentes y el limitador.** La caché de `phpunit` se conserva entre pruebas, así que se repasaron todos los canjes desde `127.0.0.1`. En `StudentAccessHttpTest`, el máximo de fallos seguidos es 4: los dos 401 y el código mal formado de `testCodeIsSingleUse…`, más el 401 de la prueba siguiente. Los 400 de cuerpo inválido, los 415 y el 409 no consumen intento. Cada canje correcto reinicia el contador. La prueba nueva usa IP aleatorias de 198.18.0.0/15, por lo que no interfiere con otras pruebas ni con ejecuciones repetidas. En E2E solo hay un 401 (el replay de SPEC-028).
- **GET `/api/auth/logout`.** El `LogoutListener` del firewall casa la ruta con cualquier método. Antes del firewall, el router ya devuelve 405 porque la ruta es solo POST. El guardián cubre además cualquier método. La prueba fija el 405 y que la sesión sigue activa.
- **Orden de listeners.** Firewall 8 → `SessionLifetimePolicy` 6 → `StudentSessionBoundary` 4. El login JSON y el logout responden dentro del firewall, así que la política no los intercepta. `expired()` lee primero un atributo para arrancar la sesión antes de consultar `MetadataBag::getLastUsed()`; si no, valdría 0.
- **Sesiones previas al despliegue.** Al no tener marca, caducan en su siguiente petición (fallo cerrado). Basta con volver a entrar.
- **Contrato de `/api/auth/me`.** Añade `logoutToken`. El cliente lo trata como opcional, así que `frontend/tests/session.test.mjs` (fuera de los archivos permitidos) sigue válido: `signOut()` sin argumento conserva la secuencia logout → me.
- **Prueba de caducidad HTTP.** Atrasa la marca en el archivo `*.mocksess` del kernel `phpunit`. Además comprueba que el login la escribió, para cada rol. Depende del formato de `MockFileSessionStorage`: confirmarlo en `checks`.
- **Acoplamiento.** `LogoutCsrfGuard` (Infrastructure) usa `SessionCsrfTokenController::valid` (Http), igual que el resto de comprobaciones CSRF. Se acepta para no duplicar la comparación en tiempo constante.
- **Colisiones con TestCase.** Los auxiliares son `http`, `ageSession`, `guardianJar`, `issueCode`, `studentJar`, `decoded`, `removeFixtures`, `dispatchAged`, `kernel` y `sessions`, sin choques con PHPUnit.
- Sin migraciones ni cambios de permisos entre familias. Comentarios de una o dos líneas.

## Riesgos residuales
- El límite es solo por IP, sin componente Lock (`lock_factory: null`): dos peticiones simultáneas pueden contar como una. Detrás de un proxy hay que configurar `trusted_proxies`.
- Que `cache.rate_limiter` exista con `framework.rate_limiter` se deduce de que `login_throttling` ya lo usa. Confirmarlo en `checks`.

## Evidencia local
En este entorno no hay PHP, `vendor/`, `node_modules` ni red. No se ejecutaron `php -l`, PHPUnit, `npm test`, Playwright ni `verify-local.sh`. No existe `pruebas/`. La evidencia válida será `checks` sobre el HEAD de la PR. Queda pendiente la revisión 2, que debe hacer otro agente.
