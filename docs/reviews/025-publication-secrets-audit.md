# Auditoría de secretos y datos antes de hacer público el repositorio

Fecha: 2026-11-25. Alcance: árbol de `main` (7e6e417) y **todo el historial** de las 36 ramas remotas (495 commits), porque un secreto borrado sigue visible en la historia de un repositorio público.

## Método
- Ficheros sensibles alguna vez versionados (`.env*`, claves, volcados, bases de datos, `auth.json`, `.npmrc`).
- Patrones sobre todos los diffs añadidos: tokens de GitHub, OpenAI, Anthropic, Google, AWS y Slack; claves privadas PEM; JWT; URLs con credenciales; asignaciones `password|secret|token|api_key = valor`; correos, teléfonos, DNI e IBAN.
- Revisión manual de cada coincidencia sin imprimir los valores.
- No se pudo usar gitleaks (binario externo no permitido en el entorno); el barrido regex cubre sus reglas principales.

## Resultado: sin secretos reales
| Hallazgo | Riesgo | Acción |
|---|---|---|
| Tokens/API keys de proveedores, claves privadas, JWT | Ninguno encontrado | — |
| Contraseñas PostgreSQL en `checks.yml`, `.devcontainer/compose.yaml`, `compose.verify.yaml` | Bajo: valores `*-only` para bases desechables de CI/dev | Ninguna |
| `scripts/verify-local.sh`, `scripts/preview-integrated.sh` | Ninguno: contraseñas y `APP_SECRET` generados con `openssl rand` en cada ejecución | — |
| `backend/.env` versionado con `APP_SECRET` de desarrollo | Bajo: valor marcado como dev, convención de Symfony | Cualquier despliegue real debe sobrescribirlo en `.env.local` o variable de entorno |
| Claves de cifrado académico | Ninguno: solo `str_repeat()` en tests; producción exige `ACADEMIA_ACADEMIC_KEYS_JSON` externo sin fallback | — |
| Correos en fixtures | Ninguno: todos en `example.invalid` | — |
| Correos en `composer.lock` | Ninguno: autores públicos de paquetes | — |
| Workflows antiguos `generate-*-lock` con `contents: write` | Ninguno: solo en ramas viejas, ya eliminados de `main` | Opcional: borrar ramas fusionadas |
| Correo personal del autor en los metadatos de los commits | Informativo: quedará visible | Opcional: email `noreply` de GitHub para commits futuros |
| Datos reales de menores, rutas locales, IPs privadas, nombres reales | Ninguno encontrado | — |

## Endurecimiento incluido en esta rama
- `checks.yml`: `permissions: contents: read` y `concurrency`.
- `.gitignore`: `.env.*`, `backend/.env.*.local`, `*.pem`, `*.key`, `*.p12`, `backend/var/`.
- `AGENTS.md`: regla explícita de secretos en repositorio público.
