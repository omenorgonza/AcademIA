# SPEC-034 — Revisión 1 de la issue #57

Base local `0efac0596cd15c2f30793ea3ec92509edde1ef58`, con cambios sin commit. Revisión estática realizada, validación de ejecución pendiente.

## Hallazgos y cambios

- HealthEndpointTest y AuthFirewallTest ya cubrían el contrato público y el rechazo de POST. Se añadió un correo sintético a la consulta para detectar reflejos en el JSON exacto. Se mantienen controlador, firewall y rutas.
- El contexto PSR-3 puede incluir objetos de excepción con rutas y datos personales. SafeLogger decora logger y entrega al destino únicamente nivel permitido, evento acotado y contexto vacío. SafeLoggerTest comprueba contexto anidado, excepción HTTP, nivel manipulado y mensaje diferido.
- El filtrado global reduce el detalle diagnóstico. No cubre salidas directas de PHP ni registros de infraestructura. SECURITY.md documenta estos límites. Sin cambios en permisos familiares, persistencia o migraciones.

## Evidencia local

- `git diff --check` terminó sin diagnósticos. Un script local con Python y pathlib verificó que existen los destinos de los enlaces a SECURITY.md y SPEC en README.md, SECURITY.md y SPEC-034.md.
- `cd backend && php vendor/bin/phpunit` terminó con código 127, `php: command not found`. Falta también backend/vendor. No existe pruebas/.
- Sin ejecución de checks ni de verify-local.sh. Quedan pendientes la compilación del contenedor Symfony, las pruebas completas y la revisión 2 independiente sobre el diff final. No se acredita la puerta de calidad.
