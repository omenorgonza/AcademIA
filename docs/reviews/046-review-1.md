# SPEC-046 · Revisión 1 bloqueada · Issue #110

Claude · Base `4315d13` con cambios locales sin commit.

## Cambios

- `backend/composer.json`: Symfony 7.4 LTS coherente. Componentes usados de forma directa, con `^7.4` (`security-http ^7.4.27`), y `conflict >=8.0` para los transitivos que el lock tenía en 8.1.x.
- `frontend/package.json`: `overrides` de `nanoid` a `^3.3.18`.
- [SPEC-046](../specs/SPEC-046.md) con la decisión, los pasos pendientes y la tabla de avisos medios. Nota en A-03 de [V1-audit](../security/V1-audit.md).

## Hallazgos

- H-1 (bloqueante): **`composer.lock` no está regenerado**. Sin PHP, Composer ni red no se puede resolver. Editar el lock a mano obligaría a inventar referencias y hashes, lo cual es inaceptable en la cadena de suministro. Mientras tanto, `content-hash` no coincide y `composer validate` falla.
- H-2: no se ha confirmado que `nanoid` 3.3.18 esté publicado. Si no existe, `npm install` falla con ETARGET (es un fallo visible, no silencioso).
- H-3: los componentes bajan de 8.1 a 7.4. El código lleva tiempo ejecutándose sobre los componentes 8.1. Si usa alguna API añadida en 8.1, la CI lo detectará. La búsqueda estática no encontró dependencias evidentes: la configuración solo usa opciones de 7.4.
- H-4: falta la salida completa de `composer audit` para justificar uno a uno los avisos medios.
- Sin cambios de API, permisos entre familias, persistencia, migraciones ni datos de menores.

## Evidencia local

- No hay `php` ni `composer` en el PATH. No se permitió ejecutar `node` ni `python3` para validar el JSON: se revisó leyendo el archivo. No existe `pruebas/`. No se ejecutaron `verify-local.sh`, auditorías ni la batería de pruebas.
- Los datos sobre las versiones corregidas (8.1.15 y 7.4.27) y la incompatibilidad entre `http-kernel` 8.1.15 y `framework-bundle` 7.4 proceden de `docs/reviews/039-review-1.md`, en la rama `agente/codex/issue-92`.

## Intentos 2 a 4 (sobre `eedb75d`, `d29bbd1` y `a7a1b47`)

- En los tres, la CI falla por la misma causa (H-1): `composer validate` (job `backend`, código 2) y `composer install` (job `e2e`, código 4) rechazan el lock 8.1.x frente a `^7.4` en `event-dispatcher`, `http-foundation`, `http-kernel`, `security-core` y `security-http`.
- No hay `php` ni `composer` en `/usr/bin` ni en `/usr/local/bin`. La shell no permite buscarlos en otras rutas ni ejecutar `python3`, y la tarea prohíbe usar la red. Los demás worktrees no tienen versiones parcheadas (`7.4.27+`, `8.1.14+`, `8.2.x`) en sus locks ni en `vendor/`.
- Se descarta escribir el lock a mano: habría que inventar referencias, URL de `dist` y `content-hash`, lo cual es inaceptable en la cadena de suministro.
- Se descarta devolver `composer.json` a su estado anterior: la CI pasaría a verde, pero seguirían los avisos altos de 8.1.11 y quedaría oculto que la tarea no está hecha.
- `checks.yml` no está entre los archivos permitidos, así que la CI tampoco puede regenerar el lock.
- **Volver a lanzar al agente no cambia el resultado.** Para desbloquear, una persona con PHP 8.4 y red debe ejecutar los comandos de la SPEC en `backend/` (y `npm install --package-lock-only` en `frontend/`), subir `composer.lock` y `package-lock.json` a esta rama y completar la tabla de avisos medios.

## Intento 5 (sobre `1c364a3`, lock regenerado por el coordinador)

- H-1 resuelto en el lock: ya no hay `symfony/*` en 8.x y los 9 paquetes de la issue están en v7.4.27. Se ha verificado leyendo el lock, no con Composer.
- Hallazgo de revisión 2 sobre la tabla de avisos medios: no se puede cerrar. Ni PHP ni Composer están instalados, y no se permite ejecutar `npm`, `node` ni `python3`. La tabla queda organizada por paquete, con el comando y el criterio de cierre, sin datos supuestos.
- Hallazgo de revisión 2 sobre `nanoid`: `frontend/` no tiene `package-lock.json` (tampoco en `main`). Generarlo exige `npm` con red, y escribirlo a mano obligaría a inventar los hashes `integrity`. La SPEC detalla los comandos (`npm view`, `npm install --package-lock-only`, `npm ls nanoid` y `npm audit`).
- Para desbloquear, una persona o el coordinador con red y PHP 8.4 debe ejecutar los comandos de la SPEC, subir `frontend/package-lock.json` y pegar en la tabla la salida de `composer audit --locked`.

## Intento 6 (sobre `bb344c9`)

- Los dos hallazgos bloqueantes de la revisión 2 (tabla de avisos medios sin evidencia y falta de `frontend/package-lock.json`) siguen sin poder cerrarse aquí. No hay PHP ni Composer, el entorno no deja ejecutar `npm` (ni siquiera `npm --version`) y la tarea prohíbe usar la red.
- Se añade `docs/development/audit-046.sh`: con un solo comando genera el lock de npm y deja en `docs/development/046-audit-evidence.md` la salida y el código de `composer validate`, `install` y `audit` y de `npm view`, `ls` y `audit`. La SPEC explica cómo usarlo. El script no se ha ejecutado.
- **Volver a lanzar al agente no resolverá estos hallazgos.** Hace falta que el coordinador, con red, ejecute el script.

## Intento 7 (sobre `7104008`)

- Los dos bloqueantes siguen abiertos. Ahora `npm` está en el PATH, pero cada llamada (incluso `npm --version`) pide una aprobación que esta sesión no interactiva no puede obtener. PHP y Composer siguen sin estar instalados.
- No hay un lock reutilizable sin red: en la caché de npm no hay metadatos de `nanoid` y el lock de `issue-92` trae `nanoid` 3.3.12, que es vulnerable. Tampoco existe `046-audit-evidence.md`.
- No se cambia ningún otro archivo: rellenar la tabla o escribir el lock sin ejecutar los comandos sería inventar evidencia.
- **Hay que escalar la tarea a una persona.** Hace falta ejecutar `bash docs/development/audit-046.sh` con red, PHP 8.4 y npm, y subir `frontend/package-lock.json` y `docs/development/046-audit-evidence.md`. Volver a lanzar al agente no lo resuelve.

## Intento 8 (sobre `f08199c`)

- Mismos dos bloqueantes y misma causa. `node` y `npm` (v26.13.1) están en el PATH, pero se denegó `npm install --package-lock-only --ignore-scripts --offline`, que solo habría usado la caché. Sigue sin haber `php` ni `composer`.
- No hay `frontend/package-lock.json` ni `046-audit-evidence.md`. La tabla de avisos medios sigue sin datos, porque rellenarla sería inventarlos.
- **Es el cuarto intento consecutivo con el mismo bloqueo: hay que dejar de relanzar al agente.** El coordinador o Óscar deben ejecutar `bash docs/development/audit-046.sh` con red, PHP 8.4 y npm, y subir los dos archivos.

## Intento 9 (sobre `bab1f77`)

- Los mismos dos bloqueantes. `npm --version` vuelve a pedir una aprobación que esta sesión no puede dar. No hay `php` ni `composer`, y no existen ni `frontend/package-lock.json` ni `046-audit-evidence.md`.
- No se toca la SPEC ni el `package.json`: cerrar la tabla o escribir el lock sin ejecutar los comandos sería inventar evidencia.
- **Quinto intento consecutivo bloqueado: hay que escalar a Óscar o al coordinador** para que ejecuten `bash docs/development/audit-046.sh` con red, PHP 8.4 y npm.

## Dictamen

**Revisión bloqueada. No se acredita ninguna ejecución de pruebas ni de auditorías.** Falta la salida de `composer audit` y `npm audit`, `frontend/package-lock.json`, `checks` en verde y la revisión 2 de otro agente.
