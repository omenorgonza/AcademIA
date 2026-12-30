# SPEC-046 · Dependencias con vulnerabilidades: Symfony y nanoid

La issue #110 corrige los avisos que detecta la auditoría de SPEC-039 (#92, PR #103). Esos avisos hacen fallar su CI: 40 en 9 paquetes de Symfony, varios altos, y `nanoid <= 3.3.17` (alto).

## Decisión: Symfony 7.4 LTS en todo el árbol

`composer.json` pedía `^7.4`, pero el lock mezclaba los bundles en 7.4.23 con los componentes en 8.1.x, que `framework-bundle` 7.4 admite (`^7.4|^8.0`). Esa mezcla ya no se puede parchear: según la revisión 1 de SPEC-039, `http-kernel` 8.1.15 rechaza un `framework-bundle` anterior a 8.1.14.

Se elige **7.4 LTS** en lugar de 8.2:
- Recibe parches de seguridad hasta noviembre de 2029. La rama 8.2 solo tiene soporte hasta julio de 2027, y la siguiente LTS (8.4) no sale hasta noviembre de 2027.
- La configuración (`framework.yaml`, `security.yaml`) solo usa opciones que existen en 7.4.
- Coincide con el candidato de lock que ya prepara `checks` en la PR #103 (`http-kernel 7.4.*` y `security-http >=7.4.27 <7.5`).

Para que `composer update` no vuelva a subir a 8.x:
- Se exigen de forma directa, con `^7.4`, los componentes que el código importa (`http-foundation`, `http-kernel`, `event-dispatcher`, `security-core` y `security-http`). En `security-http` el mínimo es `^7.4.27`, que deja fuera CVE-2026-134790 y CVE-2026-149632.
- Se declara `conflict: ">=8.0"` para los componentes transitivos que quedaban en 8.x (`cache`, `routing`, `error-handler`, `config`, `dependency-injection`…).
- Hay que cerrar las PR de Dependabot que suben `string`, `yaml` y `dotenv` a 8.2.2. La exclusión de versiones mayores de SPEC-039 evita que vuelvan a abrirse.

## nanoid

`nanoid` llega de forma transitiva (`vite` → `postcss` → `nanoid ^3.3.11`). `package.json` añade `overrides: { "nanoid": "^3.3.18" }`, así ningún lock puede volver a instalar una versión vulnerable. Antes de incorporarlo, hay que confirmar con `npm view nanoid versions` que 3.3.18 o una versión posterior de la rama 3 está publicada y corrige GHSA-28wg-ghj8-5hjv y GHSA-2v37-7h3g-55p8. Si solo hubiera corrección en la rama 5, sustituir el override y comprobar `npm run build`.

## Estado del lock (commit `1c364a3`)

El coordinador regeneró `composer.lock`. Lectura estática del lock: no queda ningún paquete `symfony/*` en 8.x. Los 9 paquetes con avisos de la issue están en **v7.4.27**: `cache`, `error-handler`, `framework-bundle`, `http-foundation`, `http-kernel`, `routing`, `security-bundle`, `security-core` y `security-http`. También `config`, `dependency-injection`, `dotenv`, `filesystem`, `finder`, `property-*`, `string`, `var-exporter` y `yaml`. Los demás están en 7.4.17–7.4.26 (`event-dispatcher`, `clock`, `options-resolver`, `password-hasher`, `rate-limiter`, `security-csrf`, `type-info`, `var-dumper`) o son contratos 3.8.1 y polyfills.

Esto **no sustituye** a la salida de `composer audit --locked`: el agente no tiene PHP y no puede ejecutarla.

## Comandos de verificación (requieren PHP 8.4 y red)

En `backend/`:

```bash
composer validate --strict
composer audit --locked          # sin altos ni críticos
composer install                 # desde el lock, en un vendor limpio
```

En `frontend/` no hay `package-lock.json` (ni en `main`): la CI resuelve con `npm install`, así que el override es lo único que fija `nanoid`. Hay que generar el lock y subirlo a esta rama para que la resolución auditada sea reproducible:

```bash
npm view nanoid@3 version            # debe incluir 3.3.18 o superior
npm install --package-lock-only --ignore-scripts
npm ls nanoid                        # una sola versión, >= 3.3.18
npm audit --audit-level=high         # código 0
```

El agente no puede ejecutar `npm` en este entorno. No se escribe un lock a mano porque habría que inventar los hashes `integrity`.

### Desbloqueo en un solo paso

[`docs/development/audit-046.sh`](../development/audit-046.sh) ejecuta todos los comandos anteriores. Genera `frontend/package-lock.json` y escribe la salida y el código de cada comando, junto con el commit y la fecha, en `docs/development/046-audit-evidence.md`. Después:

1. Subir `frontend/package-lock.json` y `046-audit-evidence.md` a esta rama.
2. Rellenar la tabla de avisos medios con el JSON de esa evidencia.
3. Si `npm view` no devuelve una versión 3.3.18 o posterior, cambiar el override como se indica en la sección «nanoid» y volver a ejecutar el script.

## Avisos medios

Cada fila se cierra con la salida de `composer audit --locked --format=json` que recoge `046-audit-evidence.md`. Si un aviso medio sigue apareciendo, se marca como corregido (con la versión) o justificado (con el motivo, quién lo acepta y la fecha de revisión). Si la auditoría sale vacía, se anota «0 avisos», junto con el commit y la fecha.

| Paquete (lock) | Avisos medios tras `1c364a3` | Resolución |
| --- | --- | --- |
| `cache`, `error-handler`, `framework-bundle`, `http-foundation`, `http-kernel`, `routing`, `security-bundle`, `security-core`, `security-http` (v7.4.27) | Sin evidencia | Pendiente de `composer audit --locked`. |
| Resto de `symfony/*` 7.4 | Sin evidencia | Pendiente de `composer audit --locked`. |

**Sin esta tabla cerrada no se cumple el criterio de aceptación.** No se rellena con suposiciones.

Estado a 2026-12-30: **bloqueado**. Primero hay que ejecutar `audit-046.sh` con red (ver los intentos 7 y 8 de la revisión 1). El agente no puede hacerlo.

## Criterios de cierre

Lock regenerado y revisado (orígenes y referencias). `composer validate --strict`, `composer audit --locked` y `npm audit --audit-level=high` limpios. Tabla de avisos medios completa. `checks` en verde (backend, frontend y e2e) y revisión 2 de otro agente.
