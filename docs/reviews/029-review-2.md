# SPEC-029 · Revisión 2 · Ejercicios formativos

Codex · Revisión retrospectiva de la PR #70 sobre el cambio integrado (`git diff 9d1390a^1 9d1390a`). Referencias de [especificación](../specs/SPEC-029.md) y [revisión 1](029-review-1.md).

## Contratos, permisos y persistencia

ExerciseService comprueba la elegibilidad antes de gastar cuota y valida la corrección por criterios sin nota. La migración 016 enlaza el ejercicio con tema e inscripción mediante claves compuestas. Respuesta y corrección se persisten cifradas.

## Regresiones e integración

Restaurar una asignatura podía recuperar una validación anterior. fd1b118 limpia validated_at de los temas al archivar el curso o la asignatura. El catálogo también consulta study_exercise antes de borrar un tema con historial.

## Cobertura y comprobaciones pendientes

testUnauthorizedOrIneligibleTopicNeverSpendsQuotaOrCallsProvider y testBudgetExhaustionStopsCorrection. Verificar que restaurar exige nueva validación y que un rechazo por presupuesto revierte el consumo de cuota.

## Evidencia y dictamen

`git diff --check 9d1390a^1 9d1390a` terminó con código 0. En `512783e` faltó PHP para la batería completa y siete archivos de pruebas del frontend no cargaron TypeScript. Véase el [registro de ejecución](043-review-1.md). La revisión estática queda documentada. La validación funcional y `checks` siguen pendientes.
