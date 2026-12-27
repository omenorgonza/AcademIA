# AcademIA

Plataforma educativa familiar para secundaria: planificación trimestral, agenda diaria adaptativa, materiales validados, evaluaciones y Kudos.

[Seguridad y diagnóstico sin datos personales](SECURITY.md)

> [Validación de la V1](docs/roadmap/V1-validation.md) pendiente. Solo para demostraciones protegidas con datos ficticios.

## Principios
- Los deberes con fecha de entrega y los exámenes próximos prevalecen sobre el repaso.
- La IA **no decide** permisos, recompensas ni fechas; el backend aplica reglas verificables.
- Las preguntas se ajustan al temario realmente impartido y validado.
- Los adultos revisan las transcripciones y autorizan el uso de material académico.
- La información de menores está aislada por familia.

## Estructura
- `docs/specs/SPEC-001.md`: alcance, reglas y criterios de aceptación.
- `docs/architecture/ADR-001.md`: decisiones de arquitectura y protección de datos.
- `backend/`: primera implementación del planificador, independiente del proveedor de IA.
- `frontend/`: interfaz inicial React/Vite.
- `compose.yaml`: PostgreSQL local para siguientes fases.

## Desarrollo

**Validación local completa (sin depender de GitHub Actions):**

```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
bash scripts/verify-local.sh
```

En Codespaces sin Docker: `bash scripts/verify-local.sh --local-postgres` (instala primero los paquetes PostgreSQL que indica la guía).

Requisitos y protección de datos de prueba en [Validación local](docs/development/local-verification.md). Las PR siguen exigiendo dos revisiones y pruebas reales; `checks` se ejecuta en cada PR y en cada push a `main`.

Backend (PHP 8.4 + Composer):
```bash
cd backend
composer install
composer test
```

Frontend (Node.js compatible con Vite 6):
```bash
cd frontend
npm install
npm run dev
```

Base de datos:
```bash
docker compose up -d db
```
La interfaz usa datos de demostración; aún no hay autenticación ni conexión a base de datos. No subir datos reales de menores.

## Equipo IA

El desarrollo se coordina desde el panel local de [Equipo IA](https://github.com/omenorgonza/equipo-ia): tareas en el tablero del proyecto, agentes trabajando en worktrees y PR en borrador hasta que `checks` (jobs `backend`, `frontend`, `e2e`) termine en verde. Las reglas para agentes están en [AGENTS.md](AGENTS.md).

## Próximos pasos
1. Symfony 7: autenticación, familias y permisos por recurso.
2. Entidades persistentes: curso, asignatura, tema, material, examen, entrega y agenda.
3. Administración parental de materiales y transcripciones con estado de validación.
4. Integración IA por adaptadores y evaluación limitada al alcance validado.
5. Kudos e informes auditables.
