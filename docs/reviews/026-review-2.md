# SPEC-026 · Revisión 2 · Catálogo y actividades

Codex · Revisión retrospectiva de la PR #68 sobre el cambio integrado (`git diff bba04de^1 bba04de`). Referencias de [especificación](../specs/SPEC-026.md) y [revisión 1](026-review-1.md).

## Contratos, permisos y persistencia

El bloqueo de familia en DbalCurriculumRepository protege la comprobación de dependencias antes de borrar. La migración 015 vincula el tema opcional a familia y asignatura. DbalActivityRepository comprueba también los antecesores activos al crear, sin exigir tema a clientes anteriores.

## Regresiones e integración

El selector abierto conservaba temas archivados. En bc18887, onCatalogChange actualiza catalogVersion y ActivityPanel descarta selecciones obsoletas. SPEC-029 añade los ejercicios a las dependencias de borrado.

## Cobertura y comprobaciones pendientes

testDeletePropagatesDependencyConflictAndMissingEntry y el escenario Playwright que archiva con Actividades abierto. Repetir cambiando de familia durante la recarga y comprobar que el historial sigue visible.

## Evidencia y dictamen

`git diff --check bba04de^1 bba04de` terminó con código 0. En `512783e` faltó PHP para la batería completa y siete archivos de pruebas del frontend no cargaron TypeScript. Véase el [registro de ejecución](043-review-1.md). La revisión estática queda documentada. La validación funcional y `checks` siguen pendientes.
