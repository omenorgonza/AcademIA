# SPEC-035 — Demo protegida y pruebas de recuperación

Criterio V1: «despliegue de demostración protegido y pruebas de recuperación». SPEC-024 ofrece una demo desechable. Esta especificación añade una demo persistente, protegida y recuperable, siempre con datos ficticios. Guía: [protected-demo.md](../development/protected-demo.md).

## Alcance
- `scripts/demo-protected.sh` con `init`, `start`, `check`, `backup`, `restore` y `recovery-test`. Usa un clúster PostgreSQL propio en `.academia-demo/` (ignorado por git, 700). Los secretos se generan al vuelo y se guardan con permisos 600.
- `backend/bin/demo-router.php`: un único puerto con puerta Basic Auth (`hash_equals`). Sirve `frontend/dist` y la API Symfony sin reenviar a la aplicación la credencial de la puerta.
- `backend/bin/demo-guard.php`: rechaza la configuración insegura y los datos no ficticios. Solo informa de motivos y recuentos.

## Criterios de aceptación
- `start` se niega a arrancar con un puerto fuera de loopback sin puerta, una contraseña de puerta débil o pública, claves académicas reales, un tutor no offline o una base ajena. También si hay cuentas o invitaciones fuera de `example.invalid`, o alumnos que no siguen `Demo N`.
- `backup` produce un volcado `pg_dump` con su SHA-256 y rechaza datos no ficticios. `restore` verifica la suma, restaura en `academia_restore`, aplica el control de datos y solo después sustituye `academia_dev`.
- `scripts/demo-recovery-test.sh` comprueba los rechazos, la puerta (401 sin credencial o con una incorrecta), la copia y la pérdida total del clúster. También comprueba el rechazo de copias manipuladas o con datos no ficticios, la restauración idéntica (huella md5) y el inicio de sesión posterior.
- CI ejecuta la prueba al final del job `backend` (vía `bootstrap-guardian-smoke.sh`, porque `checks.yml` no entra en el alcance). `verify-local.sh` la ejecuta como paso 7b.

## Fuera de alcance
TLS propio, despliegue público, cuentas reales, rotación de copias y cifrado de las copias. Las notas cifradas y los nombres de familia no se pueden inspeccionar en el control de datos ficticios.
