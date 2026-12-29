# AcademIA — Demo protegida y recuperable (SPEC-035)

Demo de la V1 que **se conserva entre sesiones**, va detrás de una puerta de acceso y se puede copiar y restaurar. Solo admite **datos ficticios**: cuentas en `example.invalid` y alumnos `Demo N`. Para una prueba rápida y desechable sigue existiendo `scripts/preview-integrated.sh` ([guía](integrated-preview.md)).

## Requisitos
PHP 8.4 con `pdo_pgsql`, Composer y `npm install` hechos, binarios de servidor PostgreSQL en `/usr/lib/postgresql/*/bin`, `python3`, `openssl`, `curl` y `sha256sum`. Sin `DATABASE_URL` ni `COMPOSE_PROJECT_NAME` en el entorno.

## Uso

```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
bash scripts/demo-protected.sh init      # una vez: clúster propio, migraciones y tutor ficticio
bash scripts/demo-protected.sh start     # http://127.0.0.1:8080/ ; Ctrl-C para parar, los datos se conservan
bash scripts/demo-protected.sh check     # valida configuración y datos sin arrancar
bash scripts/demo-protected.sh backup    # copia cifrada en .academia-demo/backups/ con su .sha256; guarda las 7 últimas
bash scripts/demo-protected.sh restore .academia-demo/backups/academia-demo-<fecha>.dump.enc
bash scripts/demo-protected.sh recovery-test   # prueba completa en un directorio temporal
```

- Todo vive en `.academia-demo/` (ignorado por git, permisos 700). Otra ubicación: `ACADEMIA_DEMO_HOME=/ruta`.
- `secrets/` guarda, con permisos 600, la contraseña de la base, `APP_SECRET`, la contraseña de la puerta (`gate-password`, usuario `demo`), la del tutor ficticio `demo-guardian@example.invalid` (`guardian-password`) y la clave de las copias (`backup-key`). El script nunca las imprime ni las pasa como argumento.
- Un solo puerto (`ACADEMIA_DEMO_PORT`, por defecto 8080) sirve React compilado y la API Symfony mediante `backend/bin/demo-router.php`. La base escucha solo en 127.0.0.1.

## Protección: cuándo se niega a arrancar
`start` y `check` ejecutan `backend/bin/demo-guard.php` y se detienen si:
- `ACADEMIA_DEMO_BIND` no es loopback y la puerta está desactivada (`ACADEMIA_DEMO_GATE=off`): sería un puerto público sin protección.
- `ACADEMIA_DEMO_BIND` no es loopback y `ACADEMIA_DEMO_TLS=off`: Basic Auth viajaría sin cifrar (SPEC-042).
- La contraseña de la puerta tiene menos de 20 caracteres, contiene espacios, comillas o barras invertidas, o es un valor público del repositorio.
- Hay claves académicas reales (`ACADEMIA_ACADEMIC_KEYS_JSON`), un tutor distinto del offline o una base que no es la propia de la demo.
- La base contiene cuentas o invitaciones fuera de `example.invalid` o alumnos que no se llaman `Demo N`. El mensaje da solo recuentos, nunca valores.

`backup` se niega a copiar datos que no parezcan ficticios. `restore` comprueba el SHA-256, autentica y descifra la copia con su clave, restaura en `academia_restore`, revisa los datos, aplica las migraciones a esa copia y solo entonces sustituye `academia_dev` (los dos renombrados van en una transacción; la base anterior se borra después). Si algo falla, los datos actuales quedan intactos.

PostgreSQL toma su configuración de `pg/demo.conf` (solo TCP en 127.0.0.1, sin socket Unix), así que la ubicación puede contener espacios.

## Exponer la demo (SPEC-042)
Por defecto escucha en 127.0.0.1 por HTTP. En Codespaces, reenvía el puerto con visibilidad **Private** (el reenvío ya va con TLS). Fuera de loopback (`ACADEMIA_DEMO_BIND=0.0.0.0` o una IP concreta) la puerta y TLS son obligatorios:
- `ACADEMIA_DEMO_TLS=auto` (por defecto) activa TLS fuera de loopback; `on` lo fuerza también en loopback; `off` fuera de loopback hace que `start` se niegue a arrancar.
- Con TLS, PHP escucha en un puerto aleatorio de 127.0.0.1 y `scripts/demo-tls-proxy.py` (TLS 1.2 o superior) atiende el puerto público. HTTP sin cifrar no recibe respuesta.
- Certificado: `ACADEMIA_DEMO_TLS_CERT` y `ACADEMIA_DEMO_TLS_KEY` (los dos), o uno autofirmado de 30 días en `tls/` (127.0.0.1, ::1, localhost y la IP de escucha). `start` imprime su huella SHA-256: compruébala en el navegador antes de aceptar el aviso.

No es un despliegue de producción.

## Copias cifradas y rotadas (SPEC-042)
- `backup` pasa `pg_dump` directamente al cifrado (sin copia en claro en disco): AES-256-CBC con PBKDF2 (`openssl enc`) y después HMAC-SHA256 sobre todo el fichero (`scripts/demo-backup-crypto.py`). El nombre termina en `.dump.enc`.
- La clave es `secrets/backup-key` (se crea en `init` o en la primera copia) o el fichero `ACADEMIA_DEMO_BACKUP_KEY_FILE`. **Sin la clave la copia no se puede restaurar**; `restore` nunca crea una clave nueva. Guarda una copia de la clave aparte de las copias.
- `restore` comprueba el MAC antes de descifrar: una clave incorrecta o una copia manipulada (aunque se recalcule el `.sha256`) se rechaza sin tocar el clúster. El volcado descifrado vive solo en el directorio 700 de la demo y se borra al terminar.
- Rotación: tras cada copia correcta se conservan las `ACADEMIA_DEMO_BACKUP_KEEP` más recientes (1–100, 7 por defecto) y se borran las anteriores con su `.sha256`.
- Las copias sin cifrar de SPEC-035 (`.dump`) ya no se restauran ni se rotan; `backup` avisa si quedan. Haz una copia nueva y bórralas.

## Recuperación
- Guarda las copias, `secrets/` y una copia de `secrets/backup-key` en sitios distintos. Sin la clave la copia no se restaura. Sin el resto de `secrets/` la copia se restaura (con la clave en `ACADEMIA_DEMO_BACKUP_KEY_FILE`), pero la contraseña del tutor ficticio no coincide y hay que volver a `init` en otra ubicación.
- Si se pierde el clúster (`.academia-demo/pg`), `restore` lo recrea con la contraseña guardada.
- `recovery-test` ejercita todo el ciclo: rechazos de configuración insegura y de datos no ficticios, puerta activa, copia cifrada y rotación (N = 2), pérdida del clúster, copia manipulada, sin clave, con otra clave o sin cifrar rechazada, copia con migraciones incompatibles rechazada, restauración idéntica, inicio de sesión y la demo fuera de loopback solo por HTTPS. Usa un directorio temporal con un espacio en la ruta. CI lo ejecuta al final del job `backend`; `verify-local.sh` lo ejecuta en el paso 7b.

## Límites
- Las notas privadas cifradas y los nombres de familia son texto libre: el control de datos ficticios no puede inspeccionarlos. Nunca escribas datos reales.
- La clave académica es la sintética pública del piloto: protege solo datos ficticios.
