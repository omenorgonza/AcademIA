# SPEC-036 · Revisión 2 · Auditoría intensiva de V1

Codex · Revisión retrospectiva de la PR #86 sobre el cambio integrado (`git diff ac663c1^1 ac663c1`). Referencias de [especificación](../specs/SPEC-036.md) y [revisión 1](036-review-1.md).

## Contratos, permisos y persistencia

H-01 limita el PATCH del alumno a 1024 bytes antes de decodificar. El rechazo 415 conserva el CSRF. H-02 añade cabeceras a respuestas principales de la API con prioridad −128, después del registro de lecturas, incluidos errores. No cambia las consultas de autorización ni introduce migraciones.

## Regresiones e integración

H-03 restringe el contenido estático de la demo mediante CSP. La prueba HTTP de recuperación no acredita que el navegador cargue React. A-01 sigue bloqueando datos reales y A-04 se cubre solo parcialmente en SPEC-043.

## Cobertura y comprobaciones pendientes

testStudentMutationRejectsOversizedBodyWithoutSideEffects y testOnlyMainApiResponsesAreChanged. Pendiente cargar la demo en navegador con CSP, iniciar sesión y descargar la exportación sin infracciones. No se autoriza despliegue público.

## Evidencia y dictamen

`git diff --check ac663c1^1 ac663c1` terminó con código 0. En `512783e` faltó PHP para la batería completa y siete archivos de pruebas del frontend no cargaron TypeScript. Véase el [registro de ejecución](043-review-1.md). La revisión estática queda documentada. La validación funcional y `checks` siguen pendientes.
