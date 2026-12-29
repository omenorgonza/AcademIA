# SPEC-041 · Revisión 1 de la issue #94

Base local `81a3146` más cambios sin commit. Autor: agente Claude. **Sin ejecución de pruebas acreditada.**

## Cambios
- **A-05.** `DbalTutorProviderLease::acquire()` falla un probe sin resultado 60 s después de adquirirlo (`failSilentProbe`). Deja `consecutive_failures = 3`, `blocked_until = adquisición + 120 s` y `probe_lease_id = NULL`. `DbalTutorCircuitBreaker::canAttempt()` calcula lo mismo sin escribir. `DbalTutorProviderProbeOutcome::resolve()` rechaza un resultado que llega pasado el plazo.
- **A-12.** La migración `Version202612290019.sql` crea `tutor_provider_lease_id`, el registro de UUID concedidos, y copia los existentes. `acquire()` inserta en el registro antes de crear el lease. El puerto `TutorProviderLeaseRetention` y `DbalTutorProviderLeaseRetention::purgeOlderThan()` purgan en una sola sentencia y registran el UUID purgado. Script `bin/tutor-lease-purge.php`. Alias en `services.yaml`.
- **Pruebas.** `DbalTutorProbeSignalDeadlineTest` (reloj simulado: `NOW()` fijo en la transacción y marcas desplazadas), `DbalTutorProviderLeaseRetentionTest` y tres pruebas multiconexión nuevas en `DbalTutorProviderConcurrencyTest`.

## Hallazgos de la revisión
- **Carrera en la recuperación (corregido durante la revisión).** La primera versión ejecutaba el `UPDATE` de `failSilentProbe` como primera sentencia. Con READ COMMITTED, si esperaba al bloqueo de otra conexión que acababa de conceder un probe nuevo, la recomprobación (EvalPlanQual) veía la fila nueva del circuito, pero el `NOT EXISTS` sobre `tutor_provider_lease` usaba la instantánea anterior. Así daba por vencido el probe recién concedido y podía conceder dos. Ahora primero se hace `SELECT … FOR UPDATE` y después el `UPDATE`, que toma una instantánea nueva. Lo cubre `testSilentProbeRecoveryGrantsASingleNewProbeUnderContention`.
- **UUID entre proveedores.** La clave primaria del registro serializa dos conexiones con el mismo UUID aunque bloqueen filas de circuito distintas. Prueba: `testSameLeaseIdCannotBeGrantedToTwoProvidersConcurrently`.
- **Purga frente a adquisición.** La purga solo toca leases de más de un día, ya caducados, y nunca el probe pendiente (`NOT EXISTS` sobre `probe_lease_id`). `acquire()` solo apunta el probe a un lease recién creado, así que la purga no puede borrar un probe vivo. El `DELETE` y el `INSERT` del registro van en una sola sentencia: no queda un intervalo con el UUID libre.
- **Compatibilidad.** `testExpiredHalfOpenProbeStillBlocksAnotherProbe` desplaza el probe 30 s, dentro del plazo, y sigue siendo válida. `OllamaTutorProviderDbalGatesTest` resuelve el probe en la misma transacción. Las pruebas que confirman datos (`DbalTutorProviderConcurrencyTest`) limpian ahora también el registro, y el segundo proveedor `<clave>-b`.
- **Plazo frente al transporte.** El plazo absoluto de Ollama es como mucho 30 s (SPEC-031), menor que los 60 s de señal. Un probe sano siempre informa a tiempo.
- **Colisiones con TestCase.** Los auxiliares son `openAndCool`, `shiftAcquired`, `circuitRow`, `age`, `leaseExists` e `id`. No chocan con PHPUnit.
- Sin datos de menores: el registro guarda solo el UUID y la clave del proveedor. Comentarios de una o dos líneas.

## Riesgos residuales
- Si un probe vencido responde con éxito después de que otro `acquire()` lo haya dado por fallido, el adaptador de Ollama llama a `reportSuccess`, que cierra el circuito. Es lo mismo que hace hoy cualquier respuesta con éxito durante el circuito abierto (diseño de 022-D). Con el plazo de transporte de 30 s no debería ocurrir.
- El registro de UUID crece sin purga, con unas decenas de bytes por petición.
- La purga no está programada. Los registros externos (A-05) siguen sin revisar.

## Evidencia local
En este entorno no hay PHP, Docker, `vendor/` ni PostgreSQL. No se ejecutaron `php -l`, PHPUnit ni `verify-local.sh`. No existe `pruebas/`. La evidencia válida será `checks` sobre el HEAD de la PR. Queda pendiente la revisión 2, que debe hacer otro agente.
