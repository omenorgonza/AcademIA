# AcademIA — Reglas de desarrollo para agentes

## Regla obligatoria: doble revisión antes de abrir cualquier Pull Request

**Nunca abrir una PR sin completar y documentar dos iteraciones separadas de code review sobre los cambios de la rama.** Aplica a nuevas funcionalidades, correcciones, refactors, documentación y migraciones.

### Iteración 1 — Revisión de los cambios nuevos
- Revisar requisitos, especificaciones y criterios de aceptación.
- Auditar diseño, legibilidad, SOLID, arquitectura hexagonal, tipos, validaciones, seguridad y privacidad de menores.
- Añadir o actualizar pruebas unitarias, de integración y funcionales según corresponda.
- Ejecutar linters, análisis estático, compilación y pruebas disponibles; corregir errores.
- Registrar hallazgos, correcciones y evidencia verificable.

### Iteración 2 — Revisión de regresiones e integración
- Volver a revisar el diff completo después de las correcciones de la primera iteración.
- Verificar compatibilidad con funcionalidades anteriores, contratos de API, permisos entre familias y persistencia/migraciones.
- Ejecutar **toda** la batería de pruebas existente, no únicamente las pruebas nuevas.
- Analizar casos límite y detectar regresiones mediante pruebas adicionales cuando proceda.
- Registrar hallazgos, correcciones y evidencia verificable. Si hay cambios tras la revisión, revalidar las partes afectadas y ejecutar las pruebas pertinentes.

### Puerta de calidad
- La batería completa puede ejecutarse con `bash scripts/verify-local.sh` sobre PostgreSQL desechable. Registrar commit, comandos y resultados verificables de cada ejecución; GitHub Actions no es obligatorio.
- El hecho de que GitHub Actions no se ejecute o esté bloqueado **no implica pruebas aprobadas**; si tampoco hay ejecución local, bloquear la PR y el merge.

- No abrir PR si cualquiera de las dos revisiones está pendiente, hay fallos sin resolver o no se ha comprobado el impacto en funcionalidades existentes.
- Si el entorno impide ejecutar pruebas, explicar el bloqueo y **no** presentar la revisión como superada ni abrir una PR.
- Documentar en la descripción de cada PR: resultados de revisión 1 y 2, comandos de comprobación, resultados de tests y riesgos residuales.
- No afirmar que una prueba pasó si no hay evidencia de su ejecución.
- Las pruebas de GitHub Actions complementan, pero no sustituyen, las dos revisiones previas.

**Nota histórica:** La PR #1 se abrió antes de que se estableciera esta regla. Debe completar ambas revisiones antes de considerarla lista para merge.


## Auditoría intensiva por hitos
Además de las dos revisiones obligatorias de cada PR, realizar **una tercera revisión intensiva** antes de cada tercera PR (3, 6, 9, etc.) o al cerrar un módulo importante, lo que ocurra antes. Incluye:
- Modelo de amenazas y privacidad (especialmente datos de menores).
- Integridad de datos, límites entre familias y posibles escaladas de privilegios.
- Pruebas de integración con servicios reales y regresión de fases anteriores.
- Seguridad de dependencias, secretos y configuración de despliegue.
- Informe escrito con hallazgos, riesgo, correcciones y limitaciones pendientes.

La auditoría intensiva no autoriza automáticamente el despliegue público. Si existen controles críticos pendientes, el módulo debe quedar inaccesible para datos reales hasta completarlos.


## Trabajo con el Equipo IA (coordinador, panel y tablero)

AcademIA se gestiona desde el panel de Equipo IA (`omenorgonza/equipo-ia`). Estas reglas adaptan la doble revisión a ese flujo; no la relajan.

- **Quién hace qué.** Óscar decide qué tarjetas pasan a *To Do*; Codex (TL) redacta las issues; el coordinador crea el worktree, lanza al agente, hace commit, sube la rama y abre la PR. El agente **no** hace commits, push ni PR.
- **Alcance.** Solo se modifican archivos que encajen en «Archivos permitidos» de la issue. Toda issue debe permitir también `docs/reviews/<id>-review-1.md` y `docs/reviews/<id>-review-2.md`, donde `<id>` es el número de SPEC o de issue.
- **PR borrador ≠ PR abierta para merge.** El coordinador abre la PR como **borrador** para que se ejecute `checks` (jobs `backend`, `frontend` y `e2e`). Mientras sea borrador no se considera presentada a revisión. Solo pasa a «lista» con la CI en verde **y** las dos revisiones documentadas.
- **Evidencia de pruebas.** Los agentes sin acceso a terminal no pueden ejecutar pruebas: no deben escribir que las pruebas pasaron. La evidencia válida es la ejecución de `checks` sobre el HEAD de la PR o una ejecución de `bash scripts/verify-local.sh` con commit y salida registrados.
- **Revisión 1** la escribe el agente que desarrolla, en `docs/reviews/<id>-review-1.md`. **Revisión 2** la hace un agente distinto (o el TL) sobre el diff completo. Si la revisión 2 encuentra fallos dos veces seguidas, la tarea pasa al agente más senior (Claude).
- **Datos de menores.** Nunca usar datos reales en issues, prompts, fixtures, logs ni capturas. Solo cuentas sintéticas en `example.invalid`.
- **Agente local (Ollama).** Solo tareas acotadas sin impacto en autenticación, permisos entre familias, cifrado ni migraciones; esas van siempre a Claude.
- **Secretos.** Nunca escribir tokens, contraseñas ni claves reales en el repositorio (público). Los valores de desarrollo deben ser evidentes (`*-only`, generados al vuelo o leídos de variables de entorno).
