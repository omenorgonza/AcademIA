# Revisión 2 — Regresiones e integración: validación sin GitHub Actions

Fecha: 2026-11-23. Rama: `chore/local-verification-no-actions`.

## Segunda revisión del diff completo
Comparado contra `main` (base `b683af75604b2f0c997a087b21319c6c585c0b45`): ocho archivos, sin cambios al dominio ni a los contratos HTTP de AcademIA. El script de validación reproduce los pasos de `.github/workflows/checks.yml` con PostgreSQL desechable, sin interferir con el contenedor ni las bases de datos de desarrollo. Las dos opciones de ejecución son `docker compose` (no probada aquí) y `--local-postgres` (probada por el usuario en Codespaces).

## Evidencia de integración
El propietario ejecutó en Codespaces, en esta rama, desde la raíz del repositorio:

```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
XDEBUG_MODE=off bash scripts/verify-local.sh --local-postgres
```

La salida facilitada por el usuario termina en:

```text
17 passed (34.5s)
[8/8] All verification steps PASSED. The disposable database will now be deleted.
```

Por `set -Eeuo pipefail`, la impresión de [8/8] requiere que las fases anteriores hayan retornado con éxito: Composer, sintaxis PHP, migración, suite PHPUnit, smokes HTTP y aislamiento entre familias, bootstrap, React build y tests, base E2E y smokes adversariales, Playwright. La muestra enviada no contiene los recuentos individuales de PHPUnit ni resultados pormenorizados de los demás subpasos; no se inventan. Esta es evidencia de ejecución aportada por el usuario, **no ejecución independiente del agente**. En la salida E2E figuran 17/17 Playwright aprobadas en 34,5 segundos.

El log HTTP contiene `Full authentication is required` durante las pruebas de acceso anónimo, esperado por las pruebas que verifican rechazo de sesiones no autorizadas. No se observan fallos E2E en el resumen final.

## Privacidad, regresiones y riesgos residuales
- PostgreSQL se crea por ejecución bajo carpeta privada `mktemp -d`, con puerto efímero y credenciales aleatorias; `trap EXIT` para parar servidor y borrar clúster. Se rechazan `DATABASE_URL` o `COMPOSE_PROJECT_NAME` preexistentes.
- Los tests solo emplean datos sintéticos; no hay proveedores LLM remotos activados ni acceso a información real de menores.
- La comprobación vía Docker **no** se ejecutó: en el Codespace no había Docker.
- El instalador de dependencias (npm/composer/npx) puede requerir red; la evidencia local no es un check firmado de GitHub. El pipeline remoto queda en modo `workflow_dispatch` manual, con su restricción de facturación independiente.
- Persisten riesgos de entorno (puertos 5173/8000/8801/8802 ocupados; paquetes Chromium no disponibles) que deben fallar explícitamente. Para Codespaces se instalaron dependencias del navegador y `pdo_pgsql`.
- Integración del avance pendiente `feature/022-provider-concurrency-leases` exige **volver a ejecutar** la batería completa sobre la rama combinada y realizar sus propias dos revisiones. No queda aprobada por estos tests.

## Dictamen
**Segunda revisión completada para la infraestructura de verificación local**, condicionada a mantener el test obligatorio en todas las siguientes PR; las 17 E2E y la puerta de calidad [8/8] han sido verificadas mediante salida aportada por el usuario. Se puede abrir PR de esta infraestructura. No se declara probado el modo Docker ni el código de las ramas de funcionalidad pendientes.
