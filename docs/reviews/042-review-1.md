# SPEC-042 · Revisión 1 de la issue #95

Base local `62ba495` más cambios sin commit. Autor: agente Claude. **Sin ejecución de pruebas acreditada.**

## Cambios
- **Copias cifradas.** `scripts/demo-backup-crypto.py` (`seal`/`open`): cabecera `ACADEMIA-BACKUP1`, `openssl enc -aes-256-cbc -pbkdf2` y HMAC-SHA256 final con clave derivada. `backup` pasa `pg_dump` por tubería al cifrado y escribe `.dump.enc` y `.sha256`. `restore` exige la clave, comprueba el MAC antes de descifrar y descifra a un temporal del directorio de la demo que se borra al salir.
- **Rotación.** `rotate_backups` conserva las `ACADEMIA_DEMO_BACKUP_KEEP` más recientes (1–100, 7 por defecto) y avisa si quedan copias `.dump` en claro.
- **TLS.** `ACADEMIA_DEMO_TLS=auto|on|off`. `demo-guard.php` rechaza `off` fuera de loopback. Con TLS, PHP va a un puerto aleatorio de loopback y `scripts/demo-tls-proxy.py` (asyncio, TLS ≥ 1.2) atiende el puerto público. Certificado propio o autofirmado de 30 días con huella impresa.
- **Prueba de recuperación.** `demo-recovery-test.sh` cubre ahora la copia cifrada (formato, sin texto en claro, ilegible para `pg_restore`), la rotación con N = 2, `KEEP=0`, una copia manipulada con el `.sha256` recalculado, otra clave, clave ausente (propia y por variable), una copia sin cifrar, que el clúster no se recrea tras un rechazo y la demo en `0.0.0.0` solo por HTTPS (401, página, login, HTTP sin respuesta). Auxiliar interno `seal` para cifrar los volcados hechos a mano de los pasos 8 y 8b.

## Hallazgos de la revisión
- **Copia truncada (corregido al escribirla).** Si `pg_dump` fallaba a mitad, `seal` habría firmado un volcado incompleto. `backup` escribe en `.<nombre>.tmp` y solo lo renombra si toda la tubería (`pipefail`) termina bien; si no, lo borra.
- **Restaurar no debe crear la clave.** `secret()` genera el fichero si falta, así que `restore` no lo usa: comprueba `backup_key` y falla. Por eso una copia sin su clave no se puede restaurar.
- **Orden de los rechazos.** Clave, MAC y formato se comprueban antes de `create_cluster`/`pg_up`. La prueba verifica que `pg/` sigue sin existir tras todos los rechazos.
- **La clave nunca va en argv.** `openssl` usa `-pass file:` y Python lee el fichero. La contraseña de la puerta sigue yendo por la configuración de curl en stdin.
- **Comprobación de salud con TLS.** Con el certificado autofirmado se usa `--cacert` (el SAN incluye la IP de la sonda). Con un certificado propio se usa `--insecure`, solo para comprobar que el proceso responde.
- **Volcado sin offsets.** `pg_dump` a stdout no guarda los offsets de datos. `pg_restore` lee un fichero buscable (el temporal descifrado), así que no le afecta.
- **Permisos.** `umask 077` cubre las copias, el temporal, la clave y la clave TLS. En `/mnt/c` (WSL sin metadatos) no se aplican; queda como riesgo y no se comprueba en la prueba.
- **Clave en varias líneas (bloqueante de la revisión externa, corregido).** `bytes.fromhex` ignoraba saltos de línea, pero `openssl -pass file:` solo usa la primera línea: una clave `xx\n<62 hex>` se aceptaba y cifraba con 2 caracteres. `mac_key` exige ahora exactamente `[0-9a-fA-F]{64}` y como mucho un `\n` final (rechaza también `\r\n` y espacios), antes de llamar a `openssl` en `seal` y en `open`. La prueba de recuperación añade una clave partida que `restore` rechaza con «on a single line».
- Sin datos reales: solo cuentas `example.invalid` y alumnos `Demo N`. Sin cambios de API, migraciones ni permisos entre familias. Sin PHPUnit nuevo, así que no hay colisiones con `TestCase`.

## Riesgos residuales
- Certificado autofirmado: hay que comprobar la huella. Tras el proxy todos los clientes comparten la IP 127.0.0.1 (límite por IP de SPEC-040).
- El proxy no limita conexiones lentas ni el número de conexiones.
- La clave vive por defecto en `secrets/`. Guardarla aparte depende de quien opere la demo.
- Las copias `.dump` de SPEC-035 ya no se restauran (intencionado).

## Evidencia local
En este entorno no hay PHP, PostgreSQL ni `vendor/`, y no se me permitió ejecutar scripts (ni siquiera `python3` sobre los nuevos ayudantes). No se ejecutaron `php -l`, `bash -n`, la prueba de recuperación ni `verify-local.sh`. No existe `pruebas/`. La evidencia válida será `checks` sobre el HEAD de la PR (job `backend`, que ejecuta `demo-recovery-test.sh` vía `bootstrap-guardian-smoke.sh`). Queda pendiente la revisión 2, que debe hacer otro agente.
