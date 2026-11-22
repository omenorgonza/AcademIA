# AcademIA: perfiles ficticios en desarrollo (SPEC-017)

**Prohibido introducir información personal de menores en este flujo.** Este prototipo no verifica la identidad legal del responsable ni acredita consentimiento parental.

## Activación local
Solo en un Codespace/entorno dev con PostgreSQL de desarrollo aislada, Symfony y React:

1. Asegurar `APP_ENV=dev` y `DATABASE_URL` apuntando a la base *de desarrollo* ya preparada. No utilizar producción.
2. Ejecutar las migraciones desde `backend`: `APP_ENV=dev php bin/migrate.php`.
3. Iniciar **una nueva instancia** del servidor PHP de desarrollo con la variable temporal `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`:

```bash
cd /workspaces/AcademIA/backend
APP_ENV=dev ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes php -S 127.0.0.1:8000 -t public public/index.php
```

4. Mantener Vite con proxy en puerto 5173 y entrar con cuenta tutora existente. El apartado «Perfiles de alumnos ficticios (desarrollo)» permite elegir familia, introducir solo un número 1–999, confirmar la naturaleza sintética y crear/eliminar `Demo N`.

## Protección
- Al detener el servidor, la variable de proceso deja de estar activa. Sin la variable, la API devuelve 404.
- Nunca habilitar esta bandera para una instancia pública o una base con menores reales.
- No existe forma de convertir el `acknowledged` de demo en consentimiento legal real; al añadir identidad verificada será necesario un flujo separado.
- Los perfiles de demo solo se eliminan si no tienen recursos o membresías asociados. La API devuelve 409 ante un conflicto para evitar pérdida de información.
- La suite E2E habilita esta opción únicamente en una base desechable `academia_e2e`.
