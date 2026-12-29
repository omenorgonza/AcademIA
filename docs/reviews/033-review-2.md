# SPEC-033 · Revisión 2 · Accesibilidad y pruebas en móvil

Claude · Revisión retrospectiva de la PR #82 (autor Codex) sobre el cambio integrado (`git diff 96d0814^1 96d0814`, rama de un solo commit `8fa3e9a` sobre `f4f9f9b`). Referencias de [especificación](../specs/SPEC-033.md) y [revisión 1](033-review-1.md).

## Contratos, permisos y persistencia

Solo cambian `frontend/src`, `frontend/e2e`, la configuración de Playwright y una dependencia de desarrollo (`@axe-core/playwright`). No hay cambios en la API, el backend, las consultas de autorización ni las migraciones. Las aserciones de aislamiento entre familias (403 al revisar desde otra familia) y la ausencia del correo del tutor en la vista del alumno se conservan.

## Regresiones e integración

- El foco va al `h1` al cambiar de vista (`App`), a la respuesta al pedir un ejercicio y a la corrección al enviarla (`StudentExercises`, `useLayoutEffect` tras `busy=false`). Cumple el contrato de la SPEC.
- `disabled` pasa a `aria-disabled` en «Marcar como hecho» y «Ver progreso». Así el botón conserva el foco. Los manejadores siguen protegidos: `toggle` y el `onClick` del panel comprueban `busy`, así que no se duplican mutaciones.
- Se elimina `aria-label` de un `div` sin rol y el código de acceso pasa a un `span role="group"`. El nombre accesible se mantiene para `getByLabel`.
- Nuevas reglas CSS globales (`form { display: grid }`, `:focus-visible`, `max-width` en controles) afectan a todos los formularios. Las auditorías axe y el control de desplazamiento horizontal de los recorridos E2E las cubren en parte. Las pantallas no recorridas quedan sin comprobar visualmente.
- Observación (baja): los alias `Demo 950/960 + retry` son deterministas. Si se repite la suite sobre la misma base sin recrearla, podrían colisionar perfiles y temas. CI y `verify-local.sh` crean `academia_e2e` desde cero.
- Observación (informativa): `aria-live` en el `h1` del alumno y `role="status"` por actividad generan varias regiones vivas. No es un fallo, pero conviene validarlo con un lector de pantalla.

## Cobertura y comprobaciones pendientes

Casos `@mobile anonymous visitors…` y `@mobile SPEC-030…` (hoy `SPEC-037 V1`) en los proyectos `desktop` y `mobile` (Pixel 5), con `audit()` (cero infracciones serious/critical y sin desplazamiento horizontal) y navegación por teclado (`tabTo`, `activate`, `exitSession`). Sigue pendiente la comprobación manual con lector de pantalla que pide la SPEC.

## Evidencia y dictamen

`git diff --check 96d0814^1 96d0814` terminó sin diagnósticos. En este entorno (HEAD `17b4139`) no hay PHP, `frontend/node_modules` ni `backend/vendor`, y no se autorizó ejecutar `verify-local.sh` ni `node --test`. No se acredita aquí ninguna ejecución de pruebas. El caso afectado se ejecutó después en CI como parte de SPEC-037 (véase [037-review-2](037-review-2.md)). **Aprobada en revisión estática, sin fallos bloqueantes.** La validación funcional depende de `checks` sobre el HEAD de la PR de SPEC-044 y de la prueba manual con lector de pantalla.
