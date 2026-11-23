# AcademIA — Prototipo integrado privado en Codespaces

Estado: demo funcional **solo con datos sintéticos y base desechable**. No se permite introducir nombres, notas, tareas o datos reales de menores.

## Arranque

1. En Codespaces, conserva el puerto **5173 en visibilidad Private**, nunca Public.
2. Comprueba que no existe otro servidor Vite/API ocupando 5173 o 8000.
3. En el repositorio `/workspaces/AcademIA`, sin `DATABASE_URL` ni `COMPOSE_PROJECT_NAME` preexistentes:

```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
XDEBUG_MODE=off bash scripts/preview-integrated.sh
```

4. Espera `INTEGRATED DEMO READY` y abre la dirección del **puerto 5173 desde la pestaña Ports**. La vista usa React con proxy `/api` hacia Symfony en localhost:8000; no compartas ese puerto de API fuera del Codespace.
5. Las credenciales exclusivamente sintéticas para tutor y el aviso de uso aparecen en el terminal. No enviar claves a chats, repositorio ni archivos públicos.
6. Explora familia ficticia, crea un perfil `Demo N` (no nombres libres), configura curso/temario, actividades y consulta planificación o tutor offline. Algunas operaciones crean nuevos datos en la base temporal y se perderán al terminar.

Detén con Ctrl-C (o terminación del proceso): se para Symfony/React/PostgreSQL y se elimina el directorio temporal. Tras detener se debe reiniciar para volver a entrar.

## Comprobación de arranque sin mantener procesos

```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
XDEBUG_MODE=off bash scripts/preview-integrated.sh --check
```

Verifica migraciones, carga sintética E2E, proxy React→Symfony, login y aislamiento de las familias; se desconecta y borra la BD automáticamente.

## Limitaciones y seguridad

- Esta demostración **no es una instancia desplegable**. El usuario y contraseña son conocidos por la suite E2E y solo deben usarse con un Codespace privado y efímero.
- No hay registro ni consentimiento parental legal, ni cuentas reales de menores, ni modelos externos. El tutor demo usa exclusivamente respuestas fijas del adaptador offline.
- El inicio no altera ninguna BD preexistente: crea un clúster PostgreSQL temporal con contraseña aleatoria y una BD `academia_e2e`, con escucha de PostgreSQL en 127.0.0.1.
- La autenticación se hace con la misma sesión de Symfony; en el puerto 5173, Vite envía `/api` a localhost. Antes de un despliegue real se necesita reemplazar credenciales sintéticas y HTTPS/secretos/controles de acceso verificados.
- Mantener el Codespace y su proceso activos; Codespaces puede detener instancias inactivas y el dispositivo remoto puede desconectarse.
