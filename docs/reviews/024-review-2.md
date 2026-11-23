# SPEC-024 — Revisión 2 de regresión e integración

Fecha: 2026-11-23. Commit de implementación verificado: `13498dfc11e00fba30a8c850be2de7c81a17bd7f`.

## Revisión del diff
- Se añaden únicamente script de demo y documentación; no cambia código de autorización, persistencia, interfaz ni proveedores.
- El arranque rechaza DATABASE_URL y COMPOSE_PROJECT_NAME preexistentes; clúster PostgreSQL temporal local, password aleatorio, DB academia_e2e y semilla exclusiva CI/APP_ENV=test. API enlazada a loopback, UI expuesta en puerto 5173 sujeto a visibilidad Codespaces Private.
- Cuenta de tutor exclusivamente ficticia, contraseña estática de la fixture E2E y advertencia explícita de no abrir puerto al público ni introducir datos de menores.
- Las pruebas de smoke comprueban salud, proxy Vite→Symfony, autenticación y membresía correcta en familia autorizada.
- Hallazgo en revisión 1: levantar Vite por `npm run dev` podía dejar un proceso descendiente en puerto 5173 tras finalizar `--check`; se cambió a `exec ./node_modules/.bin/vite` para que el PID observado sea el que termina `cleanup`. Se sustituyó comprobación de bind potencialmente errática durante TIME_WAIT por prueba de conexión a puerto.
- Se verificó de nuevo `--check`: salida `INTEGRATED DEMO SMOKE PASSED.`, exit 0 y, después, 5173/8000 sin listener.
- El primer intento de verificación integral encontró 5173 ocupado por aquel Vite huérfano; se diagnosticó y corrigió. La segunda ejecución integral pasó completa.
- Backlog de niveles ESO 1.º–4.º, IA para niños bajo supervisión y juegos de destrezas separado de alcance V1. No se confunde con funcionalidades terminadas.

## Evidencia de la batería completa
Codespace con PostgreSQL aislado, comando:
```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
XDEBUG_MODE=off bash scripts/verify-local.sh --local-postgres
```
Resultados observados en `/tmp/academia-024-verify2.log`:
- PHPUnit `OK (171 tests, 490 assertions)`.
- Frontend `# pass 34`, `# fail 0`.
- Playwright `17 passed (35.3s)`.
- `[8/8] All verification steps PASSED. The disposable database will now be deleted.`
- Diff `git diff --cached --check` sin errores.
- No se ejecutó GitHub Actions por el problema de facturación conocido; no se sostiene que esta ejecución sea un test de despliegue público.

## Riesgos residuales
- Codespaces requiere puerto **privado**, y se deben cerrar los recursos cuando no se usen. La cuenta de demostración emplea credenciales conocidas, que **nunca** deben usarse fuera de la base temporal ni con puerto público.
- Antes de compartir enlaces se debe confirmar visibilidad de puerto en la interfaz GitHub Codespaces. No conocemos la URL de Codespaces desde el backend; no se inventa.
- Las operaciones son reales sobre datos ficticios y se pierden cuando se detiene el proceso. No hay identidad adulta verificada, consentimiento parental ni habilitación de menores reales.
- Las tres ideas futuras no implementan funcionalidades ni resuelven requisitos regulatorios.

**Dictamen:** segunda revisión aprobada para integración **de preview privado solamente**. La suite total está verde y el modo de arranque/limpieza probado; no autoriza despliegue público.
