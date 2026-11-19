# GitHub Codespaces — AcademIA

## Inicio
1. Abrir el repositorio en la rama de trabajo.
2. Pulsar `Code > Codespaces > Create codespace on feature/001-foundation-and-planning-spec`.
3. Codespaces levanta el contenedor PHP 8.4, instala Node.js 22 y configura PostgreSQL 17.
4. En el terminal:
   - `cd backend && composer test` para las pruebas de dominio.
   - `cd frontend && npm run dev -- --host 0.0.0.0` para la interfaz.
5. Abrir el puerto 5173 desde la pestaña `Ports`.

## Alcance actual
La interfaz muestra datos de demostración. Todavía **no** existe API Symfony ni se debe compartir públicamente el Codespace con menores.
El servicio PostgreSQL utiliza una contraseña exclusivamente de desarrollo en la red privada de Docker Compose y no expone su puerto al exterior.
Cuando se incorpore Symfony, su puerto de desarrollo será el 8000.

## Control de calidad
Antes de **abrir** PR: primera revisión de los cambios, corrección, segunda revisión de regresiones, ejecución de todas las pruebas. Documentar evidencias conforme a `AGENTS.md`.
