# SPEC-042 — Copias de la demo cifradas y rotadas, y TLS fuera de loopback

Issue #95 · Cierra el hallazgo A-09 (bajo, heredado de SPEC-035) de la [auditoría V1](../security/V1-audit.md). Guía: [protected-demo.md](../development/protected-demo.md).

## Problema
La demo protegida de SPEC-035 usa Basic Auth sobre HTTP y dejaba el TLS a un túnel externo. Sus copias eran volcados `pg_dump` en claro, con un SHA-256 sin clave, y no se rotaban. Hay que resolverlo antes de compartir la demo.

## Contrato
### Copias cifradas
- `backup` envía `pg_dump` por tubería a `scripts/demo-backup-crypto.py seal`: ninguna copia en claro toca el disco.
- Formato `.dump.enc`: `ACADEMIA-BACKUP1` + salida de `openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -md sha256 -salt` + HMAC-SHA256 (32 bytes) de todo lo anterior (cifrar y después autenticar). La clave del HMAC se deriva de la clave de la copia con HMAC y una etiqueta propia.
- Clave: 32 bytes en hexadecimal en `secrets/backup-key` (se crea en `init` o en la primera copia) o en el fichero `ACADEMIA_DEMO_BACKUP_KEY_FILE`. Nunca va en argv: `openssl` la lee con `-pass file:`. Debe ser una sola línea de 64 hex (como mucho un `\n` final); si no, se rechaza.
- `restore` exige la clave y **nunca la crea**. Comprueba el SHA-256 y después el MAC con tiempo constante, y solo entonces descifra. El volcado en claro va a un temporal del directorio 700 de la demo, que se borra al salir. Si la clave falta o no coincide, la copia está manipulada o no está cifrada (copia antigua de SPEC-035), se rechaza antes de crear o arrancar el clúster.
- El resto del flujo de SPEC-035 no cambia: restauración aparte, control de datos ficticios, migraciones y sustitución atómica.

### Rotación
- Tras una copia correcta se conservan las `ACADEMIA_DEMO_BACKUP_KEEP` más recientes (1–100, por defecto 7). Las demás se borran con su `.sha256`. Los nombres llevan la marca UTC con milisegundos y se ordenan como fechas.
- Un valor fuera de rango se rechaza antes de copiar. Solo se rotan `academia-demo-*.dump.enc`; si quedan `.dump` sin cifrar, `backup` avisa.

### TLS fuera de loopback
- `ACADEMIA_DEMO_TLS=auto|on|off` (por defecto `auto`). `demo-guard.php config` rechaza otro valor y `off` con `ACADEMIA_DEMO_BIND` fuera de loopback.
- Con TLS (`auto` fuera de loopback, u `on`), PHP escucha en un puerto aleatorio de 127.0.0.1 y `scripts/demo-tls-proxy.py` (asyncio, TLS 1.2 o superior) atiende `ACADEMIA_DEMO_BIND:ACADEMIA_DEMO_PORT` y reenvía los bytes. La puerta Basic Auth sigue en `demo-router.php`.
- Certificado: `ACADEMIA_DEMO_TLS_CERT` + `ACADEMIA_DEMO_TLS_KEY`, o uno autofirmado ECDSA P-256 de 30 días en `tls/`, con SAN 127.0.0.1, ::1, localhost y la IP de escucha concreta. Se regenera si caduca en menos de un día o cambian los SAN. `start` imprime su huella SHA-256.

## Aceptación
1. `scripts/demo-recovery-test.sh` (prueba de SPEC-035, en CI al final del job `backend`) usa copias cifradas: formato propio, sin texto de la base (`app_user`, `example.invalid`) y no legible por `pg_restore --list`.
2. Sin la clave (ni la propia ni `ACADEMIA_DEMO_BACKUP_KEY_FILE`), con otra clave, con el MAC roto aunque el `.sha256` se recalcule, o sin cifrar, la copia no se restaura y el clúster perdido no se recrea.
3. Con `ACADEMIA_DEMO_BACKUP_KEEP=2` y tres copias quedan exactamente las dos últimas; `KEEP=0` se rechaza.
4. Fuera de loopback (`0.0.0.0`) la demo solo responde por HTTPS: 401 sin la puerta, página e inicio de sesión con ella, y HTTP sin respuesta. `TLS=off` fuera de loopback se rechaza.
5. CI `checks` en verde.

## Compatibilidad
- En loopback por defecto no cambia nada: HTTP como en SPEC-035.
- Las copias `.dump` de SPEC-035 ya no se restauran. Hay que hacer una copia nueva. Es intencionado: una copia que se restaura sin clave es lo que A-09 pide evitar.
- Sin migraciones ni cambios de API, permisos entre familias ni contratos JSON. `python3` y `openssl` ya eran requisitos.

## Fuera de alcance y riesgos residuales
- Con el certificado autofirmado, quien visita la demo debe comprobar la huella. Para compartirla con terceros es preferible un certificado propio o el reenvío privado de Codespaces.
- Detrás del proxy, PHP ve todos los clientes como 127.0.0.1: el límite por IP de SPEC-040 (canje de códigos) es común a todos los visitantes.
- El proxy no limita conexiones lentas ni concurrentes. Es una demo con datos ficticios, no un despliegue público.
- La clave de las copias vive por defecto junto a los demás secretos. Si `secrets/` se filtra, las copias también. Guardarla aparte es responsabilidad de quien opera la demo.
- En unidades montadas de Windows (`/mnt/c` en WSL) los permisos 600/700 no se aplican salvo con metadatos activados.
