# SPEC-034 · Revisión 2 · Observabilidad y documentación de seguridad

Claude · Revisión retrospectiva de la PR #78 (autor Codex) sobre el cambio integrado (`git diff bd3c006^1 bd3c006`, rama de un solo commit `ccfb693` sobre `0efac05`). Referencias de [especificación](../specs/SPEC-034.md) y [revisión 1](034-review-1.md).

## Contratos, permisos y persistencia

- `GET /api/health` no cambia. La prueba añade un parámetro con correo sintético para detectar reflejos en el JSON exacto. POST sigue devolviendo 405 (`AuthFirewallTest`).
- `SafeLogger` decora el servicio `logger`. El backend no usa Monolog (`composer.json` solo requiere FrameworkBundle y SecurityBundle), así que no hay canales `monolog.logger.*` que se salten la decoración. El alias `Psr\Log\LoggerInterface` apunta a `logger` y, por tanto, pasa por el decorador. No se ha comprobado en un contenedor compilado si el `ErrorHandler` de PHP lo usa.
- El decorador nunca convierte el mensaje a texto ni reenvía el contexto. Solo emite `academia.log`, `academia.exception` o `academia.http.NNN` (entero de 400 a 599). Un nivel fuera de los ocho de PSR-3, incluido uno con saltos de línea, pasa a `warning`.
- Sin cambios en permisos entre familias, esquema ni migraciones.

## Regresiones e integración

- Al decorar se pierde la interfaz `DebugLoggerInterface` del logger por defecto. No afecta: no hay profiler ni WebProfilerBundle.
- La pérdida de diagnóstico es deliberada y está documentada en `SECURITY.md`. Para reproducir un fallo hay que usar datos sintéticos.
- No cubre la salida directa de PHP, el servidor web ni el proxy. Ya figura en A-05 de la [auditoría V1](../security/V1-audit.md).
- El código sigue sin cambios en HEAD `17b4139` (`git diff bd3c006 HEAD` no toca `SafeLogger.php` ni su prueba, y en `services.yaml` solo añade servicios de SPEC-032 antes de su definición).

## Cobertura y comprobaciones pendientes

`SafeLoggerTest` (contexto anidado con correo y token, excepción HTTP 404 con ruta personal, nivel manipulado y `Stringable` que nunca se evalúa), `HealthEndpointTest` y `AuthFirewallTest`. Falta una prueba de integración que compruebe que el contenedor resuelve `logger` como `SafeLogger`. La compilación del kernel en las pruebas HTTP lo cubre de forma indirecta.

## Evidencia y dictamen

`git diff --check bd3c006^1 bd3c006` terminó sin diagnósticos. En este entorno no hay PHP ni `backend/vendor`, y no se autorizó ejecutar `verify-local.sh`. No se acredita aquí ninguna ejecución de pruebas. **Aprobada en revisión estática, sin hallazgos bloqueantes.** La validación funcional depende de `checks` sobre el HEAD de la PR de SPEC-044.
