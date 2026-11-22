# SPEC-013 — Playwright end-to-end: navegador, REST y PostgreSQL

## Alcance
Incorporar a AcademIA pruebas de extremo a extremo que ejecuten Chromium contra React/Vite, Symfony y una base PostgreSQL dedicada a E2E. El objetivo es detectar errores del contrato HTTP, cookies/sesiones, interfaz y autorización real entre familias antes de desplegar nuevas funciones académicas.

## Criterios de aceptación
1. Playwright levanta el frontend Vite y el backend Symfony en puertos locales durante las pruebas; no intercepta ni simula las llamadas /api.
2. La prueba anónima visualiza los ejemplos de alumno pero recibe 401 al consultar familias.
3. Un inicio de sesión fallido no concede identidad.
4. Un tutor inicia sesión en la UI; ve solo su familia y rol reales, persiste tras recarga y puede cerrar la sesión.
5. El tutor puede consultar su recurso propio mediante API REST y recibe 404 en un recurso de otra familia.
6. Un alumno recibe su rol real aunque envíe role=guardian y no puede consultar recursos de otra familia.
7. Datos de prueba exclusivamente ficticios, en DB academia_e2e migrada y sembrada solo con CI=true y APP_ENV=test; nunca ejecutar el sembrador sobre BD familiar real.
8. La ejecución E2E es obligatoria en GitHub Actions y publica trazas/reportes al fallar.
9. Doble revisión documentada antes de abrir PR; mantener backend y frontend CI existentes.

## Ejecución
En CI: `npm install`, `npx playwright install --with-deps chromium`, preparar y migrar PostgreSQL academia_e2e, ejecutar el sembrador restringido y `npm run test:e2e` desde frontend.

En local, por defecto solo están disponibles demos sin crear fixtures. Para ejecutar el flujo completo hace falta una instancia PostgreSQL efímera llamada `academia_e2e`, sin datos personales, y seguir el circuito controlado de CI. No utilizar cuentas familiares reales.

## Fuera de alcance
Registro público, consentimiento parental, creación y edición de perfiles reales de menores, capturas de datos privados, escenarios multi-browser completos, pruebas de rendimiento/carga.
