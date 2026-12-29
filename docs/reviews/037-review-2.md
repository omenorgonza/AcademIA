# SPEC-037 · Revisión 2 · Validación y resumen ejecutivo de la V1

Claude · Revisión retrospectiva de la PR #88 (autor Codex) sobre el cambio integrado (`git diff 512783e^1 512783e`, commits `0cf4be0`, `4ac3951` y `cf1a212` sobre `ac663c1`). Referencias de [especificación](../specs/SPEC-037.md), [revisión 1](037-review-1.md) e [informe](../roadmap/V1-validation.md).

## Contratos, permisos y persistencia

El único cambio de código está en `frontend/e2e/academia.spec.ts`. Amplía el caso SPEC-030 con un deber y un examen creados por API con CSRF. No cambia producción, contratos, permisos, dependencias ni migraciones. El orden de claves `topicId` al final responde al contrato estricto de `ActivityService::create`, que compara `array_keys` en orden. Esa rigidez ya existía antes de esta SPEC y no se corrige aquí.

## Regresiones e integración

- El caso comprueba el plan semanal, el contador de 0 a 1, la ausencia de botón en el examen, ambos contadores del tutor (`Deberes hechos: 1 de 1`, `exámenes realizados: 0 de 1`, coherente con `ProgressSummaryView`) y que ambos estados se conservan tras recargar. Mantiene el 403 entre familias y la ausencia del correo del tutor.
- `dueDate: '2099-12-31'` es estable: `WeeklyPlanner` coloca los deberes pendientes con fecha futura en la semana actual.
- El título conserva el prefijo `@mobile`, así que el caso se ejecuta en `desktop` y `mobile`. `--grep "SPEC-037 V1"` lo selecciona.
- **Hallazgo H-1 (bajo, documental).** `V1-validation.md` abre con «V1 validada en CI» y cita los checks de `4ac3951`. Sin embargo, el propio informe, `README.md` y `V1.md` dicen que la validación sigue pendiente. Comprobación propia: `git diff 4ac3951 512783e` solo modifica `V1-validation.md`, así que el código validado coincide con el integrado. No se pudo consultar GitHub (sin red) para confirmar la ejecución citada. Recomendación: que el TL registre el enlace de Actions y unifique el estado. No se corrige aquí porque esos archivos no están permitidos en esta issue.

## Cobertura y comprobaciones pendientes

Caso `@mobile SPEC-030: SPEC-037 V1…` en ambos proyectos de Playwright. Siguen fuera del flujo `demo-recovery-test.sh` y la evaluación con dispositivos reales y lector de pantalla, tal como reconoce el informe.

## Evidencia y dictamen

`git diff --check 512783e^1 512783e` terminó sin diagnósticos. En este entorno no hay PHP ni dependencias, y no se autorizó ejecutar `verify-local.sh` ni `node --test`. No se acredita aquí ninguna ejecución de pruebas. **Aprobada en revisión estática con el hallazgo documental H-1.** La validación funcional depende de `checks` sobre el HEAD de la PR de SPEC-044.
