# SPEC-020 — Revisión 1: diseño y cambios nuevos

Fecha: 2026-11-23. Rama: `feature/020-weekly-planning`.

## Alcance revisado
- Motor `WeeklyPlanner` sin estado, con duración fija explícita y desempate determinista.
- GET solo lectura sobre actividades ya autorizadas para guardian, filtro de alumno sintético y doble bloqueo por entorno/flag.
- Configuración de ruta e inyección, UI de consulta explícita en React y cliente con credenciales same-origin/no-store.
- Sin migraciones, sin nuevos datos personales ni cambios en los flujos de escritura.

## Hallazgos y correcciones
1. **Alcance**: la hoja de ruta #20 es planificación semanal, no alta real de menores. Se mantiene bloqueo a datos reales; se actualizó la roadmap.
2. **UX**: inicialmente el calendario empezaba en fecha fija; corregido a lunes de la semana local actual.
3. **Seguridad**: no aceptar ID de actor desde request; la lista de actividades del backend aplica aislamiento por familia y guardian activo. Ningún acceso público al endpoint en producción.
4. **Carga y determinismo**: propuesta sin escrituras ni IA; tareas sin capacidad permanecen visibles. Duraciones fijas declaradas como orientativas.

## Riesgos conocidos
- Sin prueba HTTP adversarial nueva específica de esta ruta; la autorización delega en `ActivityService` y `DbalActivityRepository`, ya cubiertos por pruebas de regresión. Recomendable incorporar prueba dedicada antes de habilitar cualquier uso real.
- El motor no comprueba existencia de perfiles sin actividades: UUID sin tareas produce un plan vacío; no se interpreta como identidad validada.
- Falta personalización de disponibilidad y refuerzo pedagógico, fuera de este incremento.

## Verificación
Inspección estática de diff y pruebas añadidas: `WeeklyPlannerTest` y `weekly-plan.test.mjs`. La batería completa de Actions está en curso; no se declara superada antes de finalizar.
