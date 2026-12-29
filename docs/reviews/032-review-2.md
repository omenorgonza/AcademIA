# SPEC-032 · Revisión 2 · Privacidad y registro de lecturas

Codex · Revisión retrospectiva de la PR #80 sobre el cambio integrado (`git diff f4f9f9b^1 f4f9f9b`). Referencias de [especificación](../specs/SPEC-032.md) y [revisión 1](032-review-1.md).

## Contratos, permisos y persistencia

DbalStudentDataRepository exige tutor de la familia y alias exacto para borrar. En una transacción elimina membresía, cuenta asociada, recursos y perfil. La migración 018 permite la cascada de accesos y queda un evento erasure sin el identificador del alumno. La exportación contiene datos descifrados y requiere protección tras la descarga.

## Regresiones e integración

En c8f3c68, DbalAccessLog da prioridad al propietario de la actividad o del recurso sobre studentId de la consulta. Así se evita atribuir la lectura a un hermano. AcademicReadRecorder sustituye la respuesta por un 503 si falla el registro.

## Cobertura y comprobaciones pendientes

testOwnerOfTheReadActivityOrResourceWinsOverAQueryStudentId y testErasureLeavesNoRowOfTheStudentAndKeepsEveryoneElse. Contrastar las tablas con student_id, la revocación de sesión y la conservación de la otra familia.

## Evidencia y dictamen

`git diff --check f4f9f9b^1 f4f9f9b` terminó con código 0. En `512783e` faltó PHP para la batería completa y siete archivos de pruebas del frontend no cargaron TypeScript. Véase el [registro de ejecución](043-review-1.md). La revisión estática queda documentada. La validación funcional y `checks` siguen pendientes.
