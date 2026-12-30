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

## Segundo intento (sobre `eedb75d`)

- La CI confirma H-1: `composer validate` falla porque el lock (8.1.x) no cumple `^7.4` en `event-dispatcher`, `http-foundation`, `http-kernel`, `security-core` y `security-http`.
- Siguen sin estar disponibles PHP, Composer, Docker, la red, una caché de Composer o npm y un lock regenerado en otra rama local. Por eso no se corrige.
- Alternativa descartada: devolver `composer.json` a su estado anterior. `validate` pasaría, pero se mantendrían los avisos altos de 8.1.11 y la CI en verde ocultaría que la tarea no está hecha.

## Tercer intento (sobre `d29bbd1`)

- Misma causa en la CI: `validate` (job `backend`) y `composer install` (job `e2e`, código 4) fallan porque el lock 8.1.x no cumple `^7.4`.
- Se buscaron versiones parcheadas (`7.4.27+`, `8.1.14+`, `8.2.x`) en los `composer.lock` y `vendor/composer/installed.json` de los demás worktrees locales: no hay ninguna. Sin ellas no se puede crear el lock sin inventar referencias.
- Ejecutar `php` o `composer` necesita una aprobación que esta sesión no interactiva no puede obtener. `checks.yml` no está entre los archivos permitidos, así que la CI tampoco puede regenerar el lock.
- Acción necesaria: que alguien con PHP 8.4 y red ejecute los comandos de la SPEC en `backend/` y suba `composer.lock` a esta rama. Después, completar la tabla de avisos medios.

## Dictamen

**Revisión bloqueada. No se acredita ninguna ejecución de pruebas.** Falta regenerar los locks con red (comandos en la SPEC), completar la tabla de avisos medios, obtener `checks` en verde y la revisión 2 de otro agente.
