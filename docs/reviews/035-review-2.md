# SPEC-035 · Revisión 2 · Demo protegida y recuperación

Codex · Revisión retrospectiva de la PR #84 sobre el cambio integrado (`git diff c8ee477^1 c8ee477`). Referencias de [especificación](../specs/SPEC-035.md) y [revisión 1](035-review-1.md).

## Contratos, permisos y persistencia

La puerta Basic Auth precede a la API y al frontend. El guard comprueba configuración y datos ficticios. La copia incluye todas las familias de la demo. Su acceso debe restringirse como el de la base original. No cambia el esquema ni los permisos de la aplicación.

## Regresiones e integración

a736fd0 mueve la configuración de PostgreSQL a demo.conf para admitir rutas con espacios. cmd_restore comprueba la suma y migra academia_restore antes del intercambio transaccional de nombres. Persisten los riesgos de transporte y copias sin cifrar de A-09.

## Cobertura y comprobaciones pendientes

demo-recovery-test.sh contempla copias manipuladas e incompatibles. Comprobar que se conserva la base activa tras el rechazo y que el acceso funciona tras recuperar. Ejecuté bash -n por separado sobre scripts/demo-protected.sh y scripts/demo-recovery-test.sh con salida 0. Solo se comprobó la sintaxis.

## Evidencia y dictamen

`git diff --check c8ee477^1 c8ee477` terminó con código 0. En `512783e` faltó PHP para la batería completa y siete archivos de pruebas del frontend no cargaron TypeScript. Véase el [registro de ejecución](043-review-1.md). La revisión estática queda documentada. La validación funcional y `checks` siguen pendientes.
