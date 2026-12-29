# SPEC-028 · Revisión 2 · Sesión de alumno

Codex · Revisión retrospectiva de la PR #66 sobre el cambio integrado (`git diff 7e21606^1 7e21606`). Referencias de [especificación](../specs/SPEC-028.md) y [revisión 1](028-review-1.md).

## Contratos, permisos y persistencia

La migración 014 vincula cada cuenta a familia y perfil. El canje usa el hash del código y bloquea la fila para impedir su reutilización. DbalUserProvider excluye las cuentas reservadas del acceso por correo. La revocación elimina la cuenta que se refrescaría en la siguiente petición.

## Regresiones e integración

StudentSessionBoundary permite cuatro rutas auxiliares y el prefijo /api/student/. Cada nueva ruta bajo ese prefijo debe derivar el perfil de la sesión. En 0e94e18 se reforzó StudentAccessHttpTest con una instantánea del estado del tutor y una cabecera CSRF falsificada.

## Cobertura y comprobaciones pendientes

testIssuedCodeIsFormattedAndOnlyItsHashReachesStorage y StudentAccessHttpTest. Repetir dos canjes simultáneos y comprobar que tras revocar la sesión tampoco accede a ejercicios o progreso.

## Evidencia y dictamen

`git diff --check 7e21606^1 7e21606` terminó con código 0. En `512783e` faltó PHP para la batería completa y siete archivos de pruebas del frontend no cargaron TypeScript. Véase el [registro de ejecución](043-review-1.md). La revisión estática queda documentada. La validación funcional y `checks` siguen pendientes.
