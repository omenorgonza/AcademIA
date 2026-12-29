# SPEC-038 — Configuración segura por defecto

Issue #91 · Cierra el hallazgo A-02 de la [auditoría V1](../security/V1-audit.md).

## Problema
`backend/.env` versionado fijaba `APP_ENV=dev` y `APP_DEBUG=1`, y `public/index.php` usaba `dev` si faltaba la variable. Un despliegue que olvidara sobrescribirlas expondría trazas de depuración y, con `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS`, las rutas del piloto.

## Contrato
- `backend/.env` define `APP_ENV=prod` y no define `APP_DEBUG`. `bootEnv` usa `prod` por defecto, así que en `prod` la depuración queda apagada y en `dev`/`test` encendida, como antes.
- `RuntimeEnvironment::resolve` (en `src/Infrastructure/Runtime`) valida el entorno antes de crear el kernel:
  - Solo admite `prod`, `dev` y `test`. Cualquier otro valor se rechaza.
  - En `prod` se rechaza `APP_DEBUG=1`, así como `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS` o `ACADEMIA_ALLOW_INITIAL_GUARDIAN` con un valor distinto de vacío, `0`, `no`, `false` u `off`. Se miran `$_SERVER`, `$_ENV` y `getenv()`, porque los controladores leen `getenv()`.
  - `dev` y `test` no cambian: mantienen su depuración y sus banderas.
- Bajo `php -S` el entorno del proceso no llega a `$_SERVER`. `RuntimeEnvironment::withProcessVariables` copia `APP_ENV` y `APP_DEBUG` de `getenv()` antes de `bootEnv`, así que el valor del proceso prevalece sobre `.env`.
- Si se rechaza, `index.php` escribe el motivo en el log de errores de PHP, responde 503 y termina con código 1, sin arrancar el kernel.
- Los scripts, smokes, Playwright y la documentación que arrancan la API ya exportan `APP_ENV=dev|test`. `codespaces-startup.md` añade `APP_ENV=dev`.

## Aceptación
1. Sin variables, se arranca en `prod` sin depuración (`RuntimeEnvironmentTest` y `FrontControllerEnvironmentTest`: un 404 no muestra la traza).
2. `prod` con una bandera del piloto se niega a arrancar (código 1, sin salida).
3. `dev` y `test` siguen igual (`test` muestra la traza por defecto).
4. CI `checks` en verde.

## Fuera de alcance
- `APP_SECRET` de desarrollo sigue en `.env`. Un despliegue real debe definir el suyo (riesgo residual en la auditoría).
- `.devcontainer/start-app.sh` arranca la API sin `APP_ENV`: ahora lo hará en `prod`, sin rutas del piloto. Para usarlas en el Codespace, exportar `APP_ENV=dev` (archivo fuera de los permitidos).
