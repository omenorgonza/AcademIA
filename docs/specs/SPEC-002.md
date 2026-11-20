# SPEC-002 — Symfony HTTP y selección de material evaluable
- API objetivo: Symfony 7, PHP 8.4.
- Endpoint público técnico: GET /api/health. No exponer datos educativos aún.
- En exámenes específicos usar únicamente materiales validados de temas seleccionados y ya impartidos.
- En acumulativos usar únicamente materiales validados en temas marcados como acumulativos.
- Validar el material transcrito con un padre antes de usarlo para generar preguntas.
- Temas en progreso precisarán delimitación de conceptos/páginas antes de su evaluación: pendiente.
- Pendiente: Doctrine, migraciones, roles, aislamiento entre familias, pruebas HTTP y autenticación.
- **No apto para despliegue público con datos reales de menores.**
