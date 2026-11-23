# SPEC-022-G — Revisión 2: integración y regresión completa

Fecha: 2026-11-23. Código probado en commit `5f2796faf32e834a9762a914d37bf98b3b6527ea` de `feature/022-g-correlated-provider-feedback`.

## Diff revisado y correcciones
- El puerto interno `TutorProviderProbeOutcome` valida UUID y clave de proveedor; su implementación adquiere `FOR UPDATE` del circuito y solo resuelve el probe si el marcador y el lease pertenecen exactamente al proveedor.
- Éxito limpia marcador, desbloquea y restablece contador. Fallo abre 60 segundos adicionales; duplicados y UUID ajenos devuelven `false`, sin efecto.
- Las funciones legacy `reportSuccess/Failure(providerKey)` solo actualizan cuando `probe_lease_id IS NULL`; `canAttempt` indica indisponibilidad durante el probe. No hay endpoints nuevos, acceso a red ni persistencia de datos personales.
- Se detectó un fallo en la primera ejecución de la nueva suite: `DbalTutorProviderProbeOutcomeTest::testFailedProbeReopensAndOldFeedbackCannotResolveNewProbe`, al mantener activo el primer lease después de comunicar su fallo. **Se corrigió el test** para liberar explícitamente el lease anterior antes de iniciar el ciclo siguiente (commit `5f2796faf32e834a9762a914d37bf98b3b6527ea`). No se relajó el límite de concurrencia ni se modificó producción para enmascarar el fallo.

## Evidencia de pruebas
Usuario ejecutó en Codespaces, tras sincronizar dicha rama:

```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
XDEBUG_MODE=off bash scripts/verify-local.sh --local-postgres
```

Salida final facilitada:

```text
17 passed (34.9s)
[8/8] All verification steps PASSED. The disposable database will now be deleted.
```

Con `set -Eeuo pipefail` el final demuestra que migraciones, lint PHP, PHPUnit, smokes HTTP y de separación de familias, frontend build/tests, pruebas adversariales DB y Playwright terminaron sin fallo. No se proporcionó el recuento PHPUnit de esta segunda ejecución; la primera mostró 156 tests con un fallo, ahora corregido.

## Amenazas y riesgos residuales
- No se habilita tráfico LLM externo ni se hace tratamiento de datos reales de menores.
- Las funciones internas no autentican resultados de un proveedor remoto; la invocación queda restringida a código de confianza. Un futuro adaptador debe proteger secretos, transporte y correlación real.
- Las reservas de 15 segundos no cancelan trabajo ni aplican timeout físico; queda pendiente antes de activar conectores.
- Falta prueba de adquisición con múltiples conexiones realmente concurrentes, modelo de recuperación de feedback perdido, retención de tombstones y controles legales de privacidad/cifrado.
- El suite Docker no se ejecutó: la evidencia procede de Codespaces con PostgreSQL temporal, no de GitHub Actions.

## Dictamen
**Segunda revisión completada** y batería local integral informada como correcta. Aprobado para integración de infraestructura pasiva exclusivamente, sin implicar autorización de producción, IA externa o uso de datos personales de menores.
