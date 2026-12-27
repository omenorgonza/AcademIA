# AcademIA — Validación local sin GitHub Actions

## Por qué
Con el repositorio público, `checks` se ejecuta en cada PR y en cada push a `main`, y es el juez que usa el Equipo IA. Este script es la validación equivalente para quien quiera comprobarlo antes en local (persona o agente con acceso a terminal), o si GitHub Actions vuelve a no estar disponible.

**No basta con subir código.** La norma de `AGENTS.md` sobre dos revisiones y pruebas completas sigue vigente. No se abren ni fusionan PR sin prueba verificable, aunque GitHub permita hacerlo.

## Requisitos
- Linux, macOS o **Windows 11 mediante WSL2**, Bash y Docker con `docker compose` v2.
- PHP **8.4** con `pdo_pgsql`, Composer, Node.js **22+**, npm, curl y Docker operativo.
- Playwright Chromium instalable; en Linux puede requerir bibliotecas del sistema. Si faltan, instalar con `cd frontend && npx playwright install --with-deps chromium` (puede requerir permisos de administrador).
- Docker debe poder crear contenedores y descargar `postgres:17-alpine`; Composer/npm necesitan conexión de red la primera vez.

## Ejecutar

### GitHub Codespaces sin Docker

En Codespaces (donde PHP 8.4 y Node 22 ya están disponibles) instala únicamente PostgreSQL local si faltan sus binarios:

```bash
sudo apt-get update
sudo apt-get install -y postgresql postgresql-client
```

Después, en el terminal de la raíz de AcademIA:

```bash
git pull --ff-only origin chore/local-verification-no-actions
unset DATABASE_URL COMPOSE_PROJECT_NAME
bash scripts/verify-local.sh --local-postgres
```

Este modo crea un clúster PostgreSQL en un directorio temporal privado, elige un puerto local aleatorio, utiliza credenciales de prueba generadas al ejecutar y elimina el clúster al finalizar. **No utiliza el PostgreSQL que pueda estar instalado y funcionando en Codespaces.** No requiere Docker. Necesita `python3` y `openssl`. No instalar sobre un Codespace compartido sin conocer sus permisos de paquetes.

### Equipo con Docker
Desde raíz del repositorio:
```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
bash scripts/verify-local.sh
```

El script instala dependencias, comprueba sintaxis PHP, arranca PostgreSQL desechable (contenedor Docker o clúster local aislado) con puerto aleatorio, prepara `academia_test`, ejecuta PHPUnit, HTTP smokes, frontend build/tests y prepara otra base `academia_e2e` con datos **exclusivamente sintéticos**. Termina con pruebas adversariales, Playwright Chromium y la prueba de recuperación de la [demo protegida](protected-demo.md), que en modo Docker se omite con aviso si faltan los binarios de servidor PostgreSQL.

**Seguridad:** no se conecta a ninguna BD preexistente, usa puerto local aleatorio, no monta volúmenes persistentes y elimina el proyecto Docker o el clúster temporal al terminar, incluso si una comprobación falla. Rechaza `DATABASE_URL` o `COMPOSE_PROJECT_NAME` preexistentes para evitar confusiones. Los scripts antiguos autorizados solo para CI reciben `CI=true` de este ejecutor, sobre bases temporales cuyos nombres están protegidos por sus propios guards.

## Evidencia y revisiones
Registrar en `docs/reviews/` para cada incremento:
- Commit SHA y fecha de verificación.
- Comando exacto `bash scripts/verify-local.sh`, sistema y versiones de PHP/Node/Docker.
- Resultado real de cada fase, sin afirmar éxito si una fase no se ejecutó.
- Revisiones independientes 1 y 2; una tercera auditoría cada tercer PR según `AGENTS.md`.
- Opcionalmente capturar el log local redirigiendo salida: `bash scripts/verify-local.sh > verification.log 2>&1` (revisar que no incluya secretos antes de compartir).

**Una ejecución local no aparece como check de GitHub.** La persona que fusiona debe examinar la evidencia de los tests y las revisiones. No se interpreta la ausencia de CI remoto como aprobación automática.

## Protección del trabajo pendiente
- Rama funcional pendiente: `feature/022-provider-concurrency-leases`.
- Los changes de pruebas locales se desarrollan por separado; primero validar esta rama y luego rebasar o fusionar la rama funcional contra `main` y ejecutar el conjunto completo otra vez.
- No habilitar tutor IA remoto ni tratar datos reales de menores hasta cumplir puertas de seguridad y privacidad.
