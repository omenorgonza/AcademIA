# SPEC-035 — Revisión 1 de la issue #58

Base `96d0814ba6b972034a0307c8aaecceecd4aff30d`, con cambios sin commit. Revisión estática del autor; la ejecución queda pendiente.

## Diseño
- `scripts/demo-protected.sh` gestiona una demo persistente en `.academia-demo/` con clúster PostgreSQL propio en 127.0.0.1. Reutiliza `migrate.php` y `bootstrap-guardian.php` sobre `academia_dev`, sin reglas nuevas de autenticación ni migraciones.
- `demo-router.php` pone la puerta Basic Auth ante React y la API. Compara con `hash_equals`, elimina la credencial de `$_SERVER` antes de Symfony (sin `putenv`, que afectaría a todo el proceso `php -S`) y bloquea rutas fuera de `frontend/dist` y bytes nulos.
- `demo-guard.php` aplica los dos rechazos del criterio: configuración insegura y datos no ficticios. No imprime valores, solo motivos y recuentos.

## Hallazgos corregidos durante la revisión
- `login_ok` leía la configuración de curl y el cuerpo JSON del mismo stdin. Ahora el cuerpo va en un archivo 600.
- Con `pipefail`, `curl | grep -q` y `find | grep -q` podían fallar por SIGPIPE. Se capturan en variables.
- Un rechazo por otra causa (puerto ocupado, herramienta ausente) habría pasado como acierto. `refused` exige el motivo esperado y trata el `timeout` como fallo.
- `PHP_CLI_SERVER_WORKERS` podía dejar procesos huérfanos con el puerto ocupado; se quitó.
- La contraseña de la puerta se escribe en la configuración de curl. El guard limita su alfabeto, sin espacios, comillas ni barras invertidas.

## Corrección tras el fallo de CI (run 52172639511)
- El paso 9 falló con «Port 48361 is already in use». Al parar la demo, las conexiones del paso 4 quedan en `TIME_WAIT`. `free_port` hacía `bind` sin `SO_REUSEADDR` y Linux lo rechazaba aunque no hubiera nadie escuchando.
- `free_port` activa ahora `SO_REUSEADDR`, igual que `php -S` y PostgreSQL. Linux sigue rechazando el `bind` si hay un listener activo.
- Regresión nueva en el paso 2: con un listener real en el puerto de la demo, `start` debe rechazarse con «already in use».

## Corrección tras la revisión 2 (dos bloqueantes)
- **Rutas con espacios.** `pg_up` metía `$home` sin comillas en `pg_ctl -o`, y ese texto pasa por un shell. Con una ruta como «30 Proyectos», PostgreSQL no arrancaba. Ahora la configuración va en `pg/demo.conf` (incluido con `include_if_exists`): `listen_addresses`, `port` y `unix_socket_directories = ''`. Sin socket Unix tampoco hay límite de longitud de ruta, y todos los clientes ya usan TCP. La prueba crea su directorio con un espacio en el nombre.
- **Restauración destructiva.** `cmd_restore` borraba `academia_dev` antes de migrar la copia. Ahora las migraciones se aplican sobre `academia_restore` y el guard se repite. Solo entonces una transacción renombra `academia_dev` a `academia_previous` y `academia_restore` a `academia_dev`. La base anterior se borra al final. Antes de renombrar, se espera a que terminen las conexiones cerradas.
- Regresión nueva en el paso 8b: una copia con datos ficticios y suma válida, pero con un *event trigger* que hace fallar todo DDL. Debe rechazarse con «incompatible with the migrations», sin cambiar la huella de los datos, y `check` debe seguir pasando.

## Alcance y CI
- `checks.yml` no está entre los archivos permitidos. La prueba se encadena al final de `bootstrap-guardian-smoke.sh` (job `backend`) solo con `GITHUB_ACTIONS=true`. `verify-local.sh` la ejecuta en el paso 7b y en modo Docker la omite con aviso si faltan los binarios de servidor. Se recomienda que el TL la mueva a un paso propio de `checks.yml`.
- El runner usa los binarios locales de PostgreSQL (16 en ubuntu-24.04). Las migraciones no usan sintaxis exclusiva de la 17.

## Riesgos residuales
- Basic Auth va sobre HTTP: fuera de loopback exige un túnel con TLS (documentado).
- El control de datos no inspecciona notas cifradas ni nombres de familia.
- Las copias no van cifradas y no rotan. Restaurar sin `secrets/` deja inservible la contraseña del tutor ficticio.

## Evidencia
- `git diff --check` terminó sin diagnósticos. Todos los archivos tocados encajan en «Archivos permitidos».
- En este entorno no se pudo ejecutar `php`, `bash -n` ni PostgreSQL (permiso denegado). No existe `pruebas/`. **No se acredita ninguna prueba**: quedan pendientes `checks` sobre el HEAD de la PR o `bash scripts/verify-local.sh --local-postgres`, y la revisión 2 independiente.
