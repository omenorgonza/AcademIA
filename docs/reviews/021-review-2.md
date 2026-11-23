# SPEC-021 — Revisión 2: integración y regresiones

Fecha: 2026-11-23. Segunda revisión independiente del diff respecto a `main`, después de corregir la conservación de respuestas al cambiar de familia.

## Verificación de fronteras
- Nuevas rutas específicas y DI sin modificar contratos existentes.
- `TutorService` solo acepta valores controlados y delega al puerto reemplazable; no conexión de red, no claves ni gasto. Adaptador offline explícito.
- `TutorController` obtiene el actor de Symfony Security, bloquea producción y exige bandera sintética, token CSRF de un solo uso y respuesta no-cache.
- El acceso family-scoped se resuelve mediante repositorio existente y membresía guardian activa; no se aceptan parámetros de roles ni ID de tutor.
- React permite elegir solamente nivel/tema; no solicita nombre o datos escolares. El panel cambia su identidad por familia para eliminar respuesta visible anterior.
- No alteraciones de esquema, permisos previos ni datos de alumnos.

## Regresión ejecutada
GitHub Actions https://github.com/omenorgonza/AcademIA/actions/runs/45168081711, commit `4cafc02f99526ac56ef4450c9b156b1acef64e2a`:
- backend: **SUCCESS** — Composer, PHP lint, PHPUnit, DB/HTTP smokes.
- frontend: **SUCCESS** — TypeScript/Vite build y pruebas Node.
- e2e: **SUCCESS** — Playwright real y smokes DB previos.
- Commits posteriores a ese SHA: exclusivamente documentos de revisión y auditoría.

## Límites
No existe tutor IA remoto activo ni funciones de chat libre. Los E2E existentes no prueban expresamente nuevo endpoint, y controles de cuotas/timeout/moderación son bloqueantes antes de integrar proveedores reales. No apto para uso con menores reales.

**Resultado**: revisiones 1/2 y auditoría intensiva documentadas; se permite abrir PR para demostración sintética, nunca producción con menores.
