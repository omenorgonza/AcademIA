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
