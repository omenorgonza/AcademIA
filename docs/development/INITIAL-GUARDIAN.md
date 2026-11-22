# Activación inicial de tutor en un entorno local aislado

Esta utilidad sirve **solo** para un entorno de desarrollo vacío, no verifica identidad adulta ni habilita datos reales de menores. La primera familia se crea con un alias ficticio.

## Requisitos
- PostgreSQL 17 y esquema migrado en una DB **aislada** llamada `academia_dev` o `academia_test`.
- `backend/vendor/` instalado desde el `composer.lock` versionado.
- Ningún tutor creado anteriormente. Si existió un tutor, incluso inactivo, el bootstrap se niega.
- Un operador autorizado decide previamente quién es responsable de la instalación.

## Ejemplo (terminal local)
```bash
cd /workspaces/AcademIA/backend
export APP_ENV=dev
export ACADEMIA_ALLOW_INITIAL_GUARDIAN=yes
# Configurar DATABASE_URL para una PostgreSQL dev aislada llamada academia_dev.
php bin/migrate.php
read -rs -p 'Contraseña adulta (12-72 bytes): ' INITIAL_PASSWORD; echo
printf '%s' "$INITIAL_PASSWORD" | php bin/bootstrap-guardian.php adult@example.invalid "Hogar Demo"
unset INITIAL_PASSWORD ACADEMIA_ALLOW_INITIAL_GUARDIAN
```

No escribir la contraseña en parámetros de CLI, URLs, chats, historiales ni archivos de shell. La herramienta la acepta únicamente por STDIN, rechaza stdin interactivo, genera UUID aleatorios y guarda hash.

Al terminar puede iniciarse sesión a través del formulario React para acceder a las funciones de tutor existentes. La utilidad **no permite** añadir ni aprobar cuentas de menores. No usar emails/contraseñas reales de menores en demostraciones.

Para un despliegue real hacen falta invitaciones, verificación de tutor responsable, recuperación de acceso, políticas de retención, protección de sesión y auditoría adicional.
