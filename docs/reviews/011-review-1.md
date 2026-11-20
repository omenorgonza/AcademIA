# SPEC-011 — Revisión 1: React/Symfony, arquitectura, privacidad

## Contrato funcional verificado
- El cliente de sesión es un módulo aislado en `frontend/src/session.ts`: `fetchSession`, `signIn` y `signOut`; los componentes no implementan HTTP directamente.
- El login usa `POST /api/auth/login`, pero no da por autenticado al usuario hasta que `GET /api/auth/me` confirma una identidad de servidor válida.
- El logout `POST /api/auth/logout` también verifica `GET /api/auth/me`, pues el firewall de Symfony puede redirigir tras invalidar la cookie.
- Las cookies las gestiona Symfony; el navegador usa `credentials: 'same-origin'`. Sin tokens en query strings, `localStorage` o `sessionStorage`.
- La vista de usuario autenticado es **neutra**: no supone pertenencia a una familia o rol de tutor/alumno. Por privacidad se quitó la visualización innecesaria del UUID del usuario.
- Las vistas de tutor y estudiante son ejemplos con datos inventados; no acceden a recursos ni a calificaciones reales y se etiquetan claramente.
- Si Symfony no está disponible, se informa del error sin simular una sesión, pero se pueden abrir los ejemplos ficticios.

## Seguridad y configuración
- `frontend/vite.config.ts` reenvía `/api` a `127.0.0.1:8000`, de forma que el navegador accede siempre al mismo origen y se evitan problemas de CORS/host de Codespaces.
- El proxy es exclusivamente para desarrollo, no reemplaza una puerta de enlace HTTPS de producción.
- Advertencia explícita de no introducir datos de menores.
- No se crean endpoints de registro, suplantación de tutor o recursos escolares; servidor y políticas de familia no se modifican.

## Comprobaciones
- TypeScript + Vite build en GitHub Actions.
- 7 pruebas de contrato del cliente en Node.
- Verificación HTTP con React/Vite y PHP/Symfony arrancados sobre PostgreSQL 17.

**Revisión 1:** completada; último CI debe seguir pasando antes de abrir PR.
