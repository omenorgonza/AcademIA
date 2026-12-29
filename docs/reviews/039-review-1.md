# SPEC-039 · Revisión 1 bloqueada

Base `17b4139a1ed535179a835f497d96a175a13561de` con cambios locales sin commit.

Se revisaron las tres instalaciones del frontend en checks, el verificador local y los seis workflows. Las auditorías incluyen dependencias de desarrollo y bloquean ante errores. Se mantienen los permisos, los manifiestos y las versiones mayores. Sin cambios en datos de menores, API, aislamiento entre familias ni persistencia. Las PR mayores existentes requieren revisión individual.

## Evidencia local

- `git diff --check` y `bash -n scripts/verify-local.sh` sin errores.
- PyYAML y aserciones Python sobre los seis workflows y Dependabot verificaron 17 referencias con SHA de 40 caracteres y grupos minor/patch con exclusión major en los tres ecosistemas. Falta contrastar los SHA con sus repositorios de origen.
- En frontend, `npm --offline --logs-max=0 --no-update-notifier install --package-lock-only --ignore-scripts --no-audit --no-fund` devolvió ENOTCACHED para @axe-core/playwright. No hay lockfile en el historial accesible. `npm --offline --logs-max=0 ci --dry-run --no-audit --ignore-scripts` devolvió EUSAGE por falta del lockfile.
- En frontend, `node --test tests/*.test.mjs` registró 6 éxitos y 7 fallos por falta de TypeScript.
- `bash scripts/verify-local.sh` se detuvo al faltar PHP. Tampoco está instalado Composer. No se ejecutaron auditorías ni CI.

## Pendiente antes de integrar

Generar y revisar frontend/package-lock.json con una caché completa o acceso autorizado al registro. Ejecutar npm ci, ambas auditorías y la batería completa sobre el cambio final. Hasta entonces los tres jobs de checks quedan bloqueados. Se requiere revisión independiente del diff final.
