# SPEC-024 — Revisión 1: seguridad del arranque privado

Fecha: 2026-11-23. Rama `feature/024-private-integrated-preview`.

- **Sin conexión a DB preexistente**: el script se niega a trabajar si recibe DATABASE_URL o COMPOSE_PROJECT_NAME, crea una base PostgreSQL temporal aislada, usuario y password aleatorios, host `127.0.0.1`, y ejecuta las migraciones existentes. En `trap` elimina todo.
- **Datos sintéticos**: solo importa `backend/bin/e2e-fixtures.php`, cuyo propio contrato exige `CI=true`, `APP_ENV=test` y DB `academia_e2e`. Cuenta del guardian ficticia, no una identidad de un menor real.
- **Acceso mínimo**: la única UI expuesta es Vite en puerto 5173, sujeto a Codespaces **Private** configurado por usuario; API en loopback. Se rechaza concurrencia con los puertos 5173/8000 ocupados.
- **Chequeo real**: peticiones a `/api/health`, Vite, login por proxy y consulta de familias, verificando que la cuenta ficticia solo recibe una familia y rol guardian. Con `--check`, elimina el entorno.
- **Privacidad**: no se invocan modelos externos; claves de base y APP_SECRET generadas aleatoriamente cada arranque, no se imprimen. Credenciales públicas **solo de cuenta ficticia**, nunca válidas para producción.
- **Backlog**: niveles ESO, IA guiada y juegos educativos registrados; no implementados, y siguen condicionados por consentimiento/privacidad.
- Riesgo residual: sesiones de test y contraseña de fixtures conocidas; **no poner puerto de Codespace público**. Revisar los logs y el modo de interrupción.
- Pendiente completar suite y segunda revisión; no abrir PR antes.
