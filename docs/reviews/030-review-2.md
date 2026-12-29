# SPEC-030 · Revisión 2 · Progreso y revisión del tutor

Codex · Revisión retrospectiva de la PR #76 sobre el cambio integrado (`git diff 0efac05^1 0efac05`). Referencias de [especificación](../specs/SPEC-030.md) y [revisión 1](030-review-1.md).

## Contratos, permisos y persistencia

ProgressAggregator agrupa por tema y semana ISO. Excluye del cómputo de criterios las correcciones anuladas. El alumno ve la decisión y el comentario, sin las notas privadas ni el correo del tutor. La revisión exige tutor de la familia y ejercicio respondido.

## Regresiones e integración

La migración 017 conserva el historial al borrar la cuenta revisora mediante SET NULL. El trigger limita las actualizaciones y la FK compuesta permite eliminar el historial con el ejercicio. La vista vigente debe coincidir con la última decisión incluso con dos tutores.

## Cobertura y comprobaciones pendientes

testReviewHistoryIsAppendOnlyAndSurvivesTheReviewerAccount y testCountsCriteriaPerTopicAndWeekAndSkipsOverriddenCorrections. Contrastar ambos paneles tras confirmar y anular, incluido el límite de 20 revisiones.

## Evidencia y dictamen

`git diff --check 0efac05^1 0efac05` terminó con código 0. En `512783e` faltó PHP para la batería completa y siete archivos de pruebas del frontend no cargaron TypeScript. Véase el [registro de ejecución](043-review-1.md). La revisión estática queda documentada. La validación funcional y `checks` siguen pendientes.
