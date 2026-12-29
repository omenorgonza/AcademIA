# SPEC-038 · Revisión 1 de la issue #91

Base local `512783e` más cambios sin commit. Autor: agente Claude. **Sin ejecución de pruebas acreditada.**

## Cambios
- `backend/.env`: `APP_ENV=prod` y sin `APP_DEBUG`. `bootEnv` deriva la depuración: apagada en `prod`, encendida en `dev`/`test`, como antes con `APP_DEBUG=1`.
- `public/index.php`: `bootEnv(..., 'prod')` y `RuntimeEnvironment::resolve` antes del kernel. Si se rechaza, responde 503, deja el motivo en el log de PHP y sale con código 1.
- `RuntimeEnvironment`: lista cerrada `prod|dev|test`. En `prod` se rechazan la depuración y las banderas `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS` y `ACADEMIA_ALLOW_INITIAL_GUARDIAN`, tanto en `$_SERVER`/`$_ENV` como en `getenv()`. No está en `services.yaml`, así que no se registra como servicio.
- Pruebas: `RuntimeEnvironmentTest` (unitaria y contenido del `.env` versionado) y `FrontControllerEnvironmentTest`, que ejecuta `index.php` en un proceso con un entorno limpio, como un despliegue.

## Hallazgos de la revisión
- **Arranques sin `APP_ENV`.** Se revisaron todos los `php -S` y los usos de `index.php`. Las rutas `auth-http-smoke.sh`, `family-http-smoke.sh`, `frontend-api-proxy-smoke.sh`, `playwright.config.ts`, `preview-integrated.sh`, `verify-local.sh` y `demo-protected.sh` exportan `dev` o `test`. Los scripts CLI de `bin/` no cargan `.env`. Se corrigió `codespaces-startup.md`. `.devcontainer/start-app.sh` queda fuera de los archivos permitidos y ahora arrancará en `prod` sin piloto. Es seguro, pero conviene que el TL añada `APP_ENV=dev`.
- **Caché de `prod`.** Un kernel sin depuración no revisa la caché, así que la prueba borra `var/cache/prod` antes de arrancar.
- **`.env.local` de un desarrollador** podría cambiar el valor por defecto. En ese caso se salta la prueba sin variables. En CI no existe.
- **Entorno `phpunit`.** Solo lo usan los tests en proceso, con `new Kernel(...)`. Por el front controller se rechaza.
- **Colisiones con TestCase:** los auxiliares se llaman `runFrontController` y `unsafeProd`, sin choque con métodos de PHPUnit.
- Sin cambios en contratos de API, permisos entre familias, persistencia ni migraciones.

- **Fallo de `checks` en el primer intento.** `testWithoutVariablesServesProdWithoutDebugTraces` recibió un volcado CLI de la excepción y no la página HTML. Bajo el SAPI `cli`, Symfony marca `kernel.runtime_mode.web=0` y renderiza los errores con `CliErrorRenderer`, que incluye la traza aunque no haya depuración. Un servidor web real no se ve afectado. Corrección: la prueba pasa `APP_RUNTIME_MODE=web=1` para imitar un servidor web y además comprueba que la salida no contiene `RouterListener`, o sea, la traza. La prueba de `test` también recibía antes ese volcado: ahora valida la página de depuración HTML.
- **Fallo de `checks` en el segundo intento (`e2e` y la prueba de recuperación de la demo).** Ambos arrancan la API con `php -S` y `APP_ENV=test|dev` en el entorno. El SAPI `cli-server` no copia el entorno del proceso a `$_SERVER`, y con `variables_order=GPCS` tampoco a `$_ENV`. Por eso `bootEnv` tomaba `APP_ENV=prod` de `.env`, mientras `getenv()` veía la bandera del piloto, y la API se negaba a arrancar. Antes no se notaba porque `.env` decía `dev`. Corrección: `withProcessVariables` copia `APP_ENV` y `APP_DEBUG` no vacíos de `getenv()` cuando faltan. Para no importar `HTTP_*` del entorno, no se copia nada más. Pruebas nuevas: una unitaria y `testBuiltInServerHonoursProcessEnvironment`, que levanta `php -S` real con `APP_ENV=test` y la bandera y espera `/api/health`.

## Riesgos residuales
- `APP_SECRET` de desarrollo sigue versionado. Un `prod` real debe definir el suyo. Rechazarlo impediría arrancar sin variables, como pide la aceptación.
- La prueba de proceso confía en que la página de error no depurable de Symfony contenga `404 Not Found` y en que la depurable muestre `No route found`. Hay que confirmarlo en `checks`.

## Evidencia local
No hay PHP, `vendor/` ni red en este entorno, así que no se ejecutaron `php -l`, PHPUnit ni `verify-local.sh`. La evidencia válida será `checks` sobre el HEAD de la PR. Queda pendiente la revisión 2 por otro agente.
