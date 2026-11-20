# SPEC-002 — Segunda iteración de code review y regresiones

## Método
Revisión independiente del conjunto de cambios tras las correcciones de la primera pasada, contrastando los contratos de SPEC-001 con SPEC-002, el planificador existente, los tests nuevos y las restricciones de seguridad.

## Comprobaciones
- **Regresión del planificador:** las clases `AcademIA\\Planning\\*` y sus cinco pruebas no se han modificado en esta fase.
- **Integración Symfony:** `GET /api/health` y rechazo de `POST` cubiertos por tests HTTP nuevos. No se exponen rutas de datos familiares.
- **Selección académica:** un tema no impartido, en progreso sin alcance granular, de otra asignatura o con transcripción pendiente/rechazada no puede aportar preguntas.
- **Exámenes acumulativos:** solo se consideran temas marcados como acumulativos.
- **Aprobación de apuntes:** transición de pendiente a validado o rechazado, vinculada a hash de contenido; no se puede aprobar otra vez sin nuevo ciclo.
- **Seguridad:** sin autenticación, persistencia o política de autorización por familia; por ello, no se habilitan endpoints de materiales o estudiantes y se bloquea producción para menores.
- **Frontend:** sin cambios funcionales respecto de SPEC-001.

## Evidencia automatizada
- GitHub Actions commit `dd37f0a55d4f844e3310a711382389fc5e8d3e02`: backend y frontend **success**.
- Backend ejecuta instalación, lint de todos los archivos PHP y PHPUnit, incluidas pruebas anteriores.
- Frontend ejecuta instalación y compilación TypeScript/Vite.
- Los resultados de la ejecución del commit de documentación más reciente deben comprobarse antes de abrir PR.

## Riesgos residuales (fuera de este alcance)
Persistencia Doctrine, permisos multi-familia, aprobación parental autenticada, delimitación por conceptos y páginas, OCR/IA y despliegue.

## Resultado
Revisión de regresiones completada sin hallazgos bloqueantes adicionales en los archivos y contratos revisados. La PR requiere la última comprobación CI en verde; este informe no declara la plataforma lista para usuarios reales.
