# SPEC-020 — Revisión 2: regresiones e integración

Fecha: 2026-11-23. Revisión posterior a la corrección de fecha inicial y al diff completo contra `main`.

## Alcance y regresiones
- Archivos inspeccionados: ruta, configuración DI, servicio de actividades existente (sin cambios), planner, controlador, panel React, cliente, tests y documentación.
- No se altera la estructura PostgreSQL ni las operaciones existentes de asignaturas, actividades, sesiones o permisos; el endpoint nuevo es GET y no hace escrituras.
- El controlador vuelve a consultar la pertenencia guardian mediante `ActivityService::list`; los datos ya están filtrados por familia. Bloqueo expreso en producción y sin bandera sintética.
- Errores de consulta son 400; familia/actor no autorizado 404; solicitudes sin sesión siguen el firewall existente.
- Revisión de excedentes, fechas vencidas, prioridad, desempates, tareas completadas y límites de presupuesto en unit tests.
- E2E de funcionalidades existentes ejecutadas como regresión; **no** constituyen E2E dedicado al endpoint de plan (límite conocido).

## Evidencia ejecutada
GitHub Actions, rama `feature/020-weekly-planning`, commit de código `33ef514ddcca647905cb957e4be57f1ed9592756`, ejecución https://github.com/omenorgonza/AcademIA/actions/runs/45141272804:
- backend: **SUCCESS** (incluye instalación, sintaxis PHP, migraciones, PHPUnit, smoke HTTP y aislamiento).
- frontend: **SUCCESS** (build TypeScript/Vite, pruebas Node y smoke).
- e2e: **SUCCESS** (migración y fixtures desechables, smoke DB y Playwright real).
- Ningún job fallido. Esta evidencia no implica comprobación manual en producción.

## Riesgos residuales y decisión
- Solo entorno de desarrollo/test con estudiantes ficticios. No se habilita uso con datos reales de menores.
- Falta cobertura de E2E específico de nuevo endpoint y escenarios pedagógicos sofisticados; deuda explícita para siguiente incremento.
- Duraciones orientativas, sin ajuste por disponibilidad ni consentimiento real.

**Resultado: segunda revisión superada para un piloto sintético de solo lectura.** No autoriza despliegue público ni la entrada de menores reales.
