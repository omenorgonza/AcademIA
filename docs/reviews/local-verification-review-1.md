# Revisión 1 — Ejecutor local de pruebas sin GitHub Actions

Fecha: 2026-11-23. Rama `chore/local-verification-no-actions`.

## Alcance inspeccionado
- `compose.verify.yaml`: PostgreSQL 17 en contenedor aislado, host 127.0.0.1 con puerto asignado dinámicamente, sin volumen persistente. Proyecto Compose con nombre aleatorio y eliminación con `trap EXIT`.
- `scripts/verify-local.sh`: se niega a usar `DATABASE_URL` o `COMPOSE_PROJECT_NAME` del usuario, exige `APP_ENV=test`, php 8.4/PDO PostgreSQL, Node 22, Docker Compose y Composer. Crea `academia_test` y `academia_e2e` de uso exclusivamente desechable.
- Cobertura de comandos comparada con `.github/workflows/checks.yml`: composer validate/install, php -l, migraciones, PHPUnit, smokes HTTP y de aprovisionamiento, npm build/test, fixture E2E, cinco smokes DB adversariales y Chromium Playwright.
- `frontend-api-proxy-smoke.sh` ahora usa `exec` con binario Vite directo para garantizar que el proceso hijo muere al cerrar el script. Evita ejecutar un segundo servidor Vite redundante en verificación local.
- GitHub Actions cambia de push/PR automático a `workflow_dispatch` manual; no hay consumo de minutos por push, pero el workflow sigue disponible opcionalmente cuando se repare facturación.
- `AGENTS.md`, README y guía requieren **dos revisiones y pruebas realmente ejecutadas** antes de abrir PR/fusionar. Desconectar CI remoto NO equivale a aprobación de calidad.

## Riesgos y barreras
- Solo datos sintéticos `@example.invalid`. Las herramientas preexistentes verifican `CI=true`, `APP_ENV=test` y en el caso de E2E el nombre exacto de BD `/academia_e2e`.
- Se ejecuta en el equipo de la persona que llama: conflictos en puertos 5173, 8000, 8801, 8802 pueden causar error; no se debe interpretar un fallo como éxito.
- Exige dependencias del sistema (PHP 8.4, Node, Docker, Chromium) que no pueden instalarse desde GitHub por este agente.
- El dispositivo remoto `nexus7` figura desconectado y GitHub Actions tiene facturación bloqueada; **no se han ejecutado las pruebas locales ni comprobado el script en entorno objetivo**. No se puede realizar segunda revisión de integración con evidencia positiva, ni abrir PR en cumplimiento de AGENTS.md.

## Estado
Primera revisión estática completada. Segunda revisión y pruebas completas **pendientes** de ejecutar el comando en el equipo del usuario o en otro entorno autorizado.
