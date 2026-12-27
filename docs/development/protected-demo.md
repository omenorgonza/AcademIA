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
bash scripts/demo-protected.sh backup    # copia en .academia-demo/backups/ con su .sha256
bash scripts/demo-protected.sh restore .academia-demo/backups/academia-demo-<fecha>.dump
bash scripts/demo-protected.sh recovery-test   # prueba completa en un directorio temporal
```

- Todo vive en `.academia-demo/` (ignorado por git, permisos 700). Otra ubicación: `ACADEMIA_DEMO_HOME=/ruta`.
- `secrets/` guarda, con permisos 600, la contraseña de la base, `APP_SECRET`, la contraseña de la puerta (`gate-password`, usuario `demo`) y la del tutor ficticio `demo-guardian@example.invalid` (`guardian-password`). El script nunca las imprime ni las pasa como argumento.
- Un solo puerto (`ACADEMIA_DEMO_PORT`, por defecto 8080) sirve React compilado y la API Symfony mediante `backend/bin/demo-router.php`. La base escucha solo en 127.0.0.1.

## Protección: cuándo se niega a arrancar
`start` y `check` ejecutan `backend/bin/demo-guard.php` y se detienen si:
- `ACADEMIA_DEMO_BIND` no es loopback y la puerta está desactivada (`ACADEMIA_DEMO_GATE=off`): sería un puerto público sin protección.
- La contraseña de la puerta tiene menos de 20 caracteres, contiene espacios, comillas o barras invertidas, o es un valor público del repositorio.
- Hay claves académicas reales (`ACADEMIA_ACADEMIC_KEYS_JSON`), un tutor distinto del offline o una base que no es la propia de la demo.
- La base contiene cuentas o invitaciones fuera de `example.invalid` o alumnos que no se llaman `Demo N`. El mensaje da solo recuentos, nunca valores.

`backup` se niega a copiar datos que no parezcan ficticios. `restore` comprueba el SHA-256, restaura en `academia_restore`, revisa los datos, aplica las migraciones a esa copia y solo entonces sustituye `academia_dev` (los dos renombrados van en una transacción; la base anterior se borra después). Si algo falla, los datos actuales quedan intactos.

PostgreSQL toma su configuración de `pg/demo.conf` (solo TCP en 127.0.0.1, sin socket Unix), así que la ubicación puede contener espacios.

## Exponer la demo
Por defecto escucha en 127.0.0.1. En Codespaces, reenvía el puerto con visibilidad **Private**. Para escuchar fuera de loopback (`ACADEMIA_DEMO_BIND=0.0.0.0`), la puerta es obligatoria. Usa Basic Auth sobre HTTP, así que debe ir detrás de un túnel con TLS (reenvío de Codespaces, túnel SSH). No es un despliegue de producción.

## Recuperación
- Guarda las copias y `secrets/` en sitios distintos. Sin `secrets/` la copia se restaura, pero la contraseña del tutor ficticio no coincide y hay que volver a `init` en otra ubicación.
- Si se pierde el clúster (`.academia-demo/pg`), `restore` lo recrea con la contraseña guardada.
- `recovery-test` ejercita todo el ciclo: rechazos de configuración insegura y de datos no ficticios, puerta activa, copia, pérdida del clúster, copia manipulada rechazada, copia con migraciones incompatibles rechazada, restauración idéntica e inicio de sesión. Usa un directorio temporal con un espacio en la ruta. CI lo ejecuta al final del job `backend`; `verify-local.sh` lo ejecuta en el paso 7b.

## Límites
- Las notas privadas cifradas y los nombres de familia son texto libre: el control de datos ficticios no puede inspeccionarlos. Nunca escribas datos reales.
- La clave académica es la sintética pública del piloto: protege solo datos ficticios.
