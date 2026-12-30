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

## Pasos que requieren red (pendientes)

El agente no tiene PHP, Composer ni red, así que **`composer.lock` no se ha regenerado** y queda desfasado respecto a `composer.json`. Hasta que se regenere, `composer validate` falla, igual que el job `backend`. Con PHP 8.4, en `backend/`:

```bash
composer update 'symfony/*' --with-all-dependencies --no-scripts
composer validate --strict
composer audit --locked          # sin altos ni críticos
composer install                 # desde el lock, en un vendor limpio
```

En `frontend/` (y lo mismo sobre el lock de la PR #103 si se integra antes):

```bash
npm install --package-lock-only --ignore-scripts
npm audit --audit-level=high
```

## Avisos medios

Aún no se dispone de la salida completa de `composer audit` (el extracto de la CI solo muestra los altos citados en la issue). Al regenerar el lock, registrar aquí cada aviso medio que quede con una de estas resoluciones: corregido, con la versión, o justificado, con el motivo y la fecha de revisión. Sin esa tabla, no se cumple el criterio de aceptación.

| Aviso | Paquete | Resolución |
| --- | --- | --- |
| _pendiente_ | — | Completar con la salida de `composer audit --locked` sobre el lock regenerado. |

## Criterios de cierre

Lock regenerado y revisado (orígenes y referencias). `composer validate --strict`, `composer audit --locked` y `npm audit --audit-level=high` limpios. Tabla de avisos medios completa. `checks` en verde (backend, frontend y e2e) y revisión 2 de otro agente.
