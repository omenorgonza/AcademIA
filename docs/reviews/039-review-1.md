# SPEC-039 · Revisión 1 bloqueada

Base `f396e111a93a1d52eeea41e1151b5f92fe0a4ff9` con cambios locales sin commit.

El checkout carecía de `frontend/package-lock.json`. Esto explica el EUSAGE de E2E y afecta también a backend y frontend. Los tres jobs ya usan npm ci. Checks y el verificador local mantienen npm audit y composer audit --locked.

El lockfile v3 es provisional. Se reconstruyó manualmente sin red y solo 4 de 77 entradas tienen integridad obtenida de la caché. No se han confirmado todas las versiones, los metadatos transitivos ni la disponibilidad de los archivos. No aprobar para integración en este estado.

El flujo manual `frontend-lock.yml` resuelve el manifiesto desde cero en un runner limpio con Node 22, sin scripts de instalación ni permisos de escritura. Entrega el candidato como artefacto tras npm ci y antes de npm audit. Puede cambiar versiones dentro de los rangos existentes. Revisar el árbol, los orígenes y los hashes del artefacto antes de sustituir el archivo provisional y repetir checks. Las PR mayores existentes siguen pendientes de revisión individual.

## Evidencia local

- En frontend, `npm ci --offline --logs-max=0 --no-audit --no-fund --dry-run --ignore-scripts` y desde la raíz con `--prefix frontend` seleccionaron 29 paquetes sin EUSAGE. La simulación no instala ni verifica los archivos.
- PyYAML y aserciones Python comprobaron siete workflows, 20 referencias con SHA de 40 caracteres y los grupos minor/patch con exclusión major de los tres ecosistemas. Falta contrastar los SHA en origen.
- `bash -n scripts/verify-local.sh` sin errores. `bash scripts/verify-local.sh` se detuvo por falta de PHP. También falta Composer.
- En frontend, `node --test tests/*.test.mjs` registró 6 éxitos y 7 fallos por falta de TypeScript. No existe pruebas/.
- Sin ejecución de CI, auditorías, compilación ni E2E. Pendientes la batería completa y la revisión independiente sobre el diff final.

Sin cambios de API, datos personales, permisos familiares, persistencia ni migraciones.

## Reintento sobre d5bb15c36b20c0cf6f67746f60f56d0eb023ab5d

El log de CI ya alcanza npm audit y registra tres vulnerabilidades altas y una crítica. Se elevó el mínimo de Vite a 6.4.6 y se ajustaron manualmente las entradas de Vite, PostCSS 8.5.23 y source-map-js 1.2.2 para salir de los rangos indicados. Nano ID 3.3.12 es un candidato pendiente de confirmar porque el extracto omite su rango. Se mantienen las versiones mayores y las auditorías bloqueantes.

- En frontend, `npm ci --offline --logs-max=0 --no-audit --no-fund --dry-run --ignore-scripts` seleccionó 29 paquetes. No confirma publicación, hashes ni metadatos transitivos. Solo 4 entradas tienen integridad.
- `node --test tests/*.test.mjs` en frontend registró 6 éxitos y 7 fallos por falta de TypeScript. No existe pruebas/.
- PyYAML confirmó 20 referencias por SHA y agrupación minor/patch con exclusión major para npm, Composer y GitHub Actions.

Revisión bloqueada. Sin red no se pudo validar el candidato contra el registro ni ejecutar las auditorías. Sigue pendiente contrastar el lockfile con el artefacto de frontend-lock.yml, ejecutar checks completo y realizar la revisión independiente.

## Reintento sobre 8c5bcc9c5a5254c102f1d7395903a1053cba5a4f

El extracto de CI muestra que composer audit --locked terminó con código 1. El lock fija symfony/security-http en 8.1.11. En la rama 8.1, CVE-2026-134790 requiere 8.1.12 y CVE-2026-149632 requiere 8.1.15. El extracto puede omitir otros avisos.

Tras un fallo de esa auditoría, checks intenta resolver parches de Symfony en una copia temporal con security-http >=8.1.15 y <8.2.0. Solo publica backend-lock si la resolución, validación y auditoría del candidato tienen éxito. El fallo original sigue bloqueando la integración. Revisar el diff y las referencias del artefacto, incorporar el lock y repetir checks sobre el nuevo HEAD.

Con cambios locales, git diff --check y bash -n sobre el nuevo bloque run terminaron sin errores. PyYAML y aserciones Python verificaron 21 referencias por SHA y los grupos minor/patch con exclusión major de Dependabot. No existe pruebas/. Sin PHP, Composer ni acceso autorizado a la red, no se generó el lock corregido ni se ejecutaron auditorías o batería completa. Revisión bloqueada y revisión independiente pendiente.

## Reintento sobre 51fb8c4cd7643f0d8d173f4658b8ada5a558604f

El candidato falló con código 2. El lock mezcla framework-bundle 7.4.23 y security-http 8.1.11, que exige http-kernel ^8.1. El kernel 8.1.15 rechaza framework-bundle anterior a 8.1.14. Limitar los cambios a parches impedía resolver ambos componentes en 7.4.

En la copia temporal, Composer puede ahora ajustar también las dependencias raíz dentro del manifiesto. Se restringen http-kernel y security-http a 7.4.*. La validación y la auditoría siguen precediendo a la publicación del artefacto. Revisar también los cambios transitivos que permite -W.

Con cambios locales, bash -n aceptó el bloque php_candidate y git diff --check terminó sin errores. PyYAML y aserciones Python comprobaron ambas restricciones, la retirada de --patch-only, 21 referencias por SHA y las reglas de los tres ecosistemas de Dependabot. No existe pruebas/.

Revisión bloqueada. Sin Composer ni red no se verificó la resolución ni se regeneró composer.lock. El aviso del lock actual sigue pendiente. Falta revisar e incorporar el candidato, ejecutar ambas auditorías y checks completo y realizar la revisión independiente.

## Reintento sobre 364e16321dca63158c31c38176a98f27d7277bdd

El extracto termina al fallar la auditoría del lock confirmado. No contiene el resultado del paso posterior php_candidate. En checks.yml se acotó security-http a >=7.4.27 <7.5 para que el candidato excluya los dos rangos vulnerables del extracto incluso durante la resolución. La auditoría del lock confirmado sigue siendo obligatoria.

Con cambios locales, git diff --check y bash -n del bloque php_candidate terminaron correctamente. Python con PyYAML comprobó los 21 SHA completos y las reglas de Dependabot para los tres ecosistemas. Las dependencias directas de npm coinciden con el manifiesto, pero solo 4 de 77 entradas incluyen integrity.

Revisión bloqueada. El worktree no contiene el artefacto backend-lock y conserva security-http 8.1.11. Sin PHP, Composer ni red autorizada no se pudo regenerar el lock ni ejecutar las auditorías y la batería completa. No existe pruebas/. Queda incorporar y revisar los locks generados, repetir checks y completar la revisión independiente.

## Corrección sobre 30e23e615ba3d18f6f7fd2fc530309645135b89a

Se reutilizó el par composer.json y composer.lock del commit local 1c364a3.
El cambio alinea los componentes de Symfony con 7.4 y fija security-http
en 7.4.27, fuera de los rangos comunicados. Se retiró la generación temporal
del candidato. La auditoría obligatoria sigue examinando el lock versionado.

Se editó la versión y URL de nanoid a 3.3.18, primera versión teórica fuera
del rango indicado y compatible con ^3.3.11. Falta confirmar disponibilidad
e integridad en el registro. La entrada previa tampoco incluía integrity.

- git diff --check sin errores. Python y PyYAML verificaron 20 usos por SHA,
  los grupos e ignorados de Dependabot y el content-hash de Composer.
- En frontend, npm ci --offline --dry-run --ignore-scripts --no-audit --no-fund --logs-max=0 --no-update-notifier simuló 29 instalaciones.
- node --test tests/*.test.mjs registró 6 éxitos y 7 fallos de carga por
  dependencias ausentes, entre ellas TypeScript. No existe pruebas/.

Revisión bloqueada hasta verificar ambas instalaciones, auditorías y checks
completo. Sin PHP, Composer ni red no se comprobaron las regresiones HTTP,
de sesiones y de aislamiento familiar tras cambiar Symfony. No hay cambios
de esquema ni de datos. Queda pendiente la segunda revisión independiente.

## Revisión sobre 0264cb3d804954d621784cfde78abdd96f595b27

Bloqueante pendiente. Las tres copias encontradas en los objetos Git locales
solo contienen cuatro hashes cada una. No hay artefacto frontend-lock en el
worktree. Sin red no se han podido verificar nanoid 3.3.18, postcss 8.5.23
ni source-map-js 1.2.2. Se conserva el lock provisional sin inventar hashes.

Se añadió una validación de formato SHA-512 antes de npm ci en los tres jobs,
el verificador local y el generador del candidato. Este último también se
ejecutará en PR que cambien los archivos indicados en frontend-lock.yml.
Solo npm ci con los paquetes reales puede contrastar el contenido con los hashes.

- node scripts/check-frontend-lock.mjs salió con error por 73 entradas de 77.
- Pruebas en memoria con Python y Node aceptaron SHA-512 de formato válido
  y rechazaron SHA-512 truncado y SHA-1.
- PyYAML leyó ambos workflows. bash -n scripts/verify-local.sh y
  git diff --check terminaron sin errores. No existe pruebas/.

Checks seguirá bloqueado hasta revisar e incorporar el artefacto generado por npm.
Pendientes ambas auditorías, batería completa y revisión independiente.

## Comprobación sobre 8265692ab1ffc76595902c06824e3032e800b542

Se reprodujo el fallo de E2E con `node scripts/check-frontend-lock.mjs`
(código 1, 73 entradas sin SHA-512). El fallo precede a la instalación.
Se inspeccionaron con `git cat-file --batch-all-objects` los blobs de más
de 10 000 bytes. Los tres lockfiles encontrados contienen cuatro hashes
cada uno. No hay artefacto ni tarballs en el worktree para completar el resto.
Siguen sin verificarse las tres versiones transitivas señaladas en la revisión.

PyYAML y aserciones locales comprobaron siete workflows, 20 referencias
con SHA de 40 caracteres y las reglas de los tres ecosistemas de Dependabot.
No existe `pruebas/`. Sin ejecución de auditorías ni de la batería completa.
La integración sigue bloqueada hasta incorporar el lock generado por npm
y repetir checks sobre el cambio.

## Reintento sobre cc4d15662f1fde34d9c4faec44cf334427ed86b0

El generador guarda el candidato después de validar los hashes y ejecutar
`npm ci`. Así se puede revisar el árbol incluso si falla la auditoría posterior,
que sigue bloqueando el flujo. PyYAML confirmó el orden y las referencias por SHA.

`node scripts/check-frontend-lock.mjs` sigue rechazando 73 entradas.
La búsqueda con `git cat-file --batch-all-objects` encontró solo tres blobs
de más de 10 kB con al menos cuatro cadenas sha512-, todos con cuatro.
Sin artefacto local ni acceso autorizado a la red, A-03 sigue bloqueado.
No se ejecutaron auditorías ni la batería completa.

## Verificación sobre 4c7cef69f028037de8e753d2c76fdb8087a6344d

`node scripts/check-frontend-lock.mjs` devolvió 1 por 73 entradas sin hash.
Se revisaron todos los blobs con `git cat-file --batch-all-objects --batch`,
sin filtrar por tamaño. Solo tres contienen valores SHA-512 de npm y cada
uno tiene cuatro. Las otras dos coincidencias son texto y una expresión regular.
No hay tarballs ni artefacto local. Siguen sin confirmar nanoid 3.3.18,
postcss 8.5.23 y source-map-js 1.2.2.

PyYAML y aserciones locales verificaron los siete workflows, las 20 referencias
con SHA completo y las reglas minor/patch y major de los tres ecosistemas.
No existe `pruebas/`. Sin red no se ejecutaron auditorías ni CI. A-03 sigue
bloqueado hasta incorporar el package-lock.json del artefacto frontend-lock
y validar el resultado con checks.
