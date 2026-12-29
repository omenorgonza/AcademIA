# SPEC-027 · Revisión 2 · Edición y notas privadas

Codex · Revisión retrospectiva de la PR #72 sobre el cambio integrado (`git diff 4a47f2e^1 4a47f2e`). Referencias de [especificación](../specs/SPEC-027.md) y [revisión 1](027-review-1.md).

## Contratos, permisos y persistencia

ActivitiesController separa el cambio de estado de la edición de título y fecha. No permite reasignar alumno o tema. DbalActivityRepository bloquea la familia y calcula hasNote con EXISTS, sin descifrar en el listado que consumen el plan y el tutor.

## Regresiones e integración

Sin migración. La nota reutiliza el almacenamiento cifrado y se elimina en cascada con la actividad. El fallo de descifrado se limita al endpoint de nota (503). La exportación de SPEC-032 sí entrega texto claro al tutor autorizado.

## Cobertura y comprobaciones pendientes

testRejectsInvalidEdit y testRejectsInvalidNoteWithoutTouchingRepository. Verificar con PostgreSQL que otra familia no puede leer ni borrar la nota y que una clave incorrecta no rompe el listado.

## Evidencia y dictamen

`git diff --check 4a47f2e^1 4a47f2e` terminó con código 0. En `512783e` faltó PHP para la batería completa y siete archivos de pruebas del frontend no cargaron TypeScript. Véase el [registro de ejecución](043-review-1.md). La revisión estática queda documentada. La validación funcional y `checks` siguen pendientes.
