# SPEC-033 · Primera revisión de la implementación

Base local `f4f9f9bfca5ea40cafa7b9d0791aebb17a0c402f` con cambios sin commit. Revisión estática realizada, validación pendiente.

## Hallazgos y cambios

- El cambio de vista y la sustitución del formulario de respuesta dejaban el foco sin destino. Se enfoca el título, la respuesta o la corrección según la transición. Los botones de deberes y progreso conservan el foco durante la espera y sus manejadores bloquean la repetición.
- Los controles de formulario, identificadores largos y filas anidadas podían superar el ancho móvil. Se ajustaron tamaños, distribución, contraste y foco visible. Se corrigieron etiquetas ARIA en elementos sin semántica adecuada.
- Repetir todas las mutaciones de escritorio alteraría las precondiciones de familias e invitaciones. Se serializan los proyectos y se reservan perfiles sintéticos distintos por dispositivo y reintento para la práctica. Se mantienen las aserciones de aislamiento entre familias y privacidad del revisor. Sin cambios en contratos, permisos ni persistencia.
- El informe de axe limita el diagnóstico a reglas y selectores. Las trazas de E2E deben seguir usando solo datos sintéticos.

## Evidencia local y límites

- `git diff --check` sin errores. Desde `frontend`, `node --check` sobre `playwright.config.ts`, `e2e/accessibility.ts` y `e2e/academia.spec.ts` comprueba sintaxis únicamente.
- `node --test tests/*.test.mjs` con Node 26.13.1 registró 6 archivos aprobados y 7 fallidos al importar TypeScript (ERR_MODULE_NOT_FOUND).
- Faltan las dependencias locales del frontend. Sin acceso autorizado a la red no se instalaron. Compilación, Playwright, axe, lector de pantalla, batería completa y CI sin verificar. No existe directorio `pruebas/`.

La puerta de calidad sigue bloqueada. Quedan pendientes la ejecución completa sobre el cambio y la segunda revisión independiente por otro agente o el TL.
