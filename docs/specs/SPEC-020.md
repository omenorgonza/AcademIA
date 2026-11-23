# SPEC-020 — Propuesta semanal determinista (solo perfiles ficticios)

## Alcance
Exponer una **propuesta de planificación de solo lectura** para actividades pendientes del alumno ficticio seleccionado. No es una decisión pedagógica automatizada ni modifica el estado de actividades; requiere revisión humana.

## API
- `GET /api/families/{familyId}/weekly-plan?studentId=UUID&weekStart=YYYY-MM-DD&dailyMinutes=60`.
- `weekStart` debe ser lunes; `dailyMinutes` entero entre 15 y 180. Consulta con exactamente tres parámetros.
- Actor de sesión con rol guardian activo; familia ajena o entorno no demo: 404. Consulta inválida: 400. Anónimo: firewall. Respuesta: `Cache-Control: private, no-store`.
- Únicamente `APP_ENV=dev|test` con `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`. Todos los elementos proceden de la lista de actividades autorizada por familia. El filtro por alumno no hace consultas sobre identidades ajenas.

## Reglas iniciales explícitas
- Actividades completadas fuera del plan. Duración orientativa: deberes 30 min, preparación de examen 45 min.
- Orden: fecha de entrega más próxima; si coincide, exámenes antes de deberes; desempate por UUID.
- Intentar ubicar en el primer día disponible, de lunes a domingo, **sin superar capacidad diaria ni la fecha de entrega**.
- Si no cabe, mantenerla en `unscheduled` con motivo; si venció antes de la semana, `overdue`. No esconder la sobrecarga.
- Plan determinista a partir de los mismos datos y parámetros; sin llamadas a modelos IA ni servicios externos.
- No se altera BD, no se guardan propuestas ni se recopilan datos reales de menores.

## Límites conocidos
La asignación supone duraciones fijas; no modela vacaciones, disponibilidad particular, descansos, división de tareas, ni prioridades pedagógicas. Un perfil sintético sin tareas (o UUID sin actividades) genera un plan vacío y no certifica la existencia del perfil. Próximas fases: revisión del tutor y personalización de duración/agenda, sin habilitar producción con menores reales.

## Pruebas
Validar fechas/lunes, presupuestos, orden, empate, excedentes, vencidas, completadas, duplicados, acceso entre familias y bloqueo de entorno. Revisión obligatoria doble y CI.
