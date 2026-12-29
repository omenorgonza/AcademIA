# SPEC-039 · Revisión 1 bloqueada

Base `f396e111a93a1d52eeea41e1151b5f92fe0a4ff9` con cambios locales sin commit.

El checkout carecía de `frontend/package-lock.json`. Esto explica el EUSAGE de E2E y afecta también a backend y frontend. Los tres jobs ya usan npm ci. Checks y el verificador local mantienen npm audit y composer audit --locked.

El lockfile v3 es provisional. Se reconstruyó manualmente sin red y solo 4 de 77 entradas tienen integridad obtenida de la caché. No se han confirmado todas las versiones, los metadatos transitivos ni la disponibilidad de los archivos. No aprobar para integración en este estado.

El flujo manual `frontend-lock.yml` resuelve el manifiesto desde cero en un runner limpio con Node 22, sin scripts de instalación ni permisos de escritura. Entrega el candidato como artefacto tras npm ci y npm audit. Puede cambiar versiones dentro de los rangos existentes. Revisar el árbol, los orígenes y los hashes del artefacto antes de sustituir el archivo provisional y repetir checks. Las PR mayores existentes siguen pendientes de revisión individual.

## Evidencia local

- En frontend, `npm ci --offline --logs-max=0 --no-audit --no-fund --dry-run --ignore-scripts` y desde la raíz con `--prefix frontend` seleccionaron 29 paquetes sin EUSAGE. La simulación no instala ni verifica los archivos.
- PyYAML y aserciones Python comprobaron siete workflows, 20 referencias con SHA de 40 caracteres y los grupos minor/patch con exclusión major de los tres ecosistemas. Falta contrastar los SHA en origen.
- `bash -n scripts/verify-local.sh` sin errores. `bash scripts/verify-local.sh` se detuvo por falta de PHP. También falta Composer.
- En frontend, `node --test tests/*.test.mjs` registró 6 éxitos y 7 fallos por falta de TypeScript. No existe pruebas/.
- Sin ejecución de CI, auditorías, compilación ni E2E. Pendientes la batería completa y la revisión independiente sobre el diff final.

Sin cambios de API, datos personales, permisos familiares, persistencia ni migraciones.
