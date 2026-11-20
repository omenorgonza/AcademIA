# SPEC-011 — Interfaz de acceso y vistas de demostración familiar

## Objetivo
Conectar el frontend React a Symfony por el mismo origen (proxy de desarrollo), integrar inicio y cierre de sesión y construir una primera interfaz de padre/alumno sin atribuir permisos falsos a la sesión.

## Casos de uso
- Al abrir la aplicación, consultar GET /api/auth/me, con indicador de carga y error de red.
- Si no hay sesión, mostrar acceso por correo y contraseña. Rechazar credenciales erróneas sin mostrar detalles internos.
- El login usa POST /api/auth/login y **verifica** una sesión real mediante GET /api/auth/me antes de considerar al usuario autenticado.
- El cierre usa POST /api/auth/logout y comprueba GET /api/auth/me para confirmar invalidación.
- El navegador no almacena credenciales ni identidad en localStorage/sessionStorage.
- Las cookies son gestionadas por Symfony y el proxy Vite usa rutas relativas /api.
- Vistas educativas de tutor y alumno en modo **demostración con datos inventados**, accesibles sin login, separadas de los permisos reales.
- Una sesión autenticada **no obtiene automáticamente** identidad de tutor o estudiante. Mostrar únicamente una vista neutra de acceso seguro y no inferir roles.
- Sin registro público ni introducción de datos reales de menores.

## Seguridad y despliegue
El proxy de Vite es para desarrollo local/Codespaces, no para producción. Para despliegue se requiere reverse proxy con TLS, cabeceras correctas, cookies Secure, CSRF para acciones mutadoras, alta parental verificada y autorización por familia en cada operación de datos.

## Pruebas
- Build TypeScript/Vite en GitHub Actions.
- Smoke del frontend real junto a Symfony, con /api/health y /api/auth/me a través del puerto 5173.
- Mantener todas las pruebas PHP, PostgreSQL, login, revocación y aislamiento entre familias de fases anteriores.
