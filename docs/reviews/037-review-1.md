# SPEC-037 · Revisión 1 de la issue #60

Base local `ac663c149cc6e855bc98afd37d641f899954f3f3` más cambios sin commit. **Validación parcial, cierre bloqueado.**

## Hallazgos y cambios

- SPEC-028 comprobaba el deber y SPEC-030 la revisión con perfiles distintos. Se amplió SPEC-030 para detectar discrepancias entre el plan, los contadores de ambos roles y la persistencia tras recargar. El examen sirve de control para detectar un cambio indebido de estado.
- Se reutilizan las sesiones separadas, los tokens por operación y los alias sintéticos diferenciados por proyecto y reintento. Los selectores de actividad usan el nombre accesible exacto. Se conservan las denegaciones entre familias y la comprobación de privacidad del revisor.
- El README y el roadmap remitían a etapas anteriores. Ahora enlazan el informe y distinguen el piloto del lanzamiento. Se mantiene el bloqueo A-01 de la auditoría SPEC-036.
- Sin cambios en producción, contratos, permisos, dependencias ni migraciones. Riesgo pendiente de comprobar en navegador con ambos tamaños de pantalla y la base compartida de CI.

## Evidencia local

- `git diff --check` y `node --experimental-strip-types --check frontend/e2e/academia.spec.ts` sin errores. El segundo comprueba sintaxis, sin análisis de tipos.
- Desde frontend, `node --test tests/*.test.mjs` con Node 26.13.1 dio 6 aprobadas y 7 fallos de carga por `ERR_MODULE_NOT_FOUND` de TypeScript.
- Faltan `frontend/node_modules` y `backend/vendor`. Sin red no se instalaron dependencias ni se ejecutaron build, Playwright, verificación completa o consulta de CI. No hay resultado acreditado de checks para estos cambios.

Quedan pendientes la ejecución completa y la revisión 2 por otro agente o el TL sobre el diff final.

## Corrección tras el fallo de CI

Base local `0cf4be0beaff1595f9f773c94e60ec677a0eb29f` más cambios sin commit. El extracto recibido del 27 de diciembre de 2026 registra 23 casos aprobados y dos fallidos en e2e, sin SHA ni enlace. En ambos proyectos falló SPEC-037. La traza móvil señala la creación de actividades en la línea 749, donde se esperaba HTTP 201.

[ActivityService::create](../../backend/src/Activities/ActivityService.php) compara las claves en orden estricto. El escenario enviaba `topicId` en segundo lugar. Se movió al final para el deber y el examen, manteniendo la asociación al tema y la exigencia de HTTP 201.

- Una comprobación local con Node comparó las claves tras serializar y deserializar ambos objetos con las extraídas del servicio PHP. Coincidieron en los dos casos. Esta comprobación no ejecuta el servicio.
- Se repitieron los comandos de evidencia local con el mismo resultado. Sin dependencias instaladas ni acceso a red, quedan pendientes Playwright, la batería completa y checks sobre el nuevo SHA.
