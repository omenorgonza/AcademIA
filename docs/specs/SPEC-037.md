# SPEC-037 — Validación y resumen ejecutivo de la V1

Issue #60 · [Hito #24](../roadmap/V1.md) · [Informe de validación](../roadmap/V1-validation.md)

## Contrato de la demostración

Ampliar el escenario móvil y de escritorio de SPEC-030 en [academia.spec.ts](../../frontend/e2e/academia.spec.ts). El mismo perfil debe enlazar planificación, trabajo del alumno y supervisión del tutor. Conservar las comprobaciones de teclado, accesibilidad, aislamiento familiar y CSRF.

- Preparar en PostgreSQL desechable una matrícula, un tema validado, un deber y un examen pendientes. Usar cuentas sintéticas y sesiones separadas.
- Mostrar el deber en el plan semanal. Al completarlo, el contador debe pasar de 0 a 1. El examen carece de botón de cambio para el alumno.
- Responder un ejercicio del tema y comprobar la corrección. El tutor debe ver un deber completado, un examen pendiente y una respuesta.
- Anular la corrección con comentario. Al recargar, el alumno debe ver el comentario sin el correo del tutor, los criterios actualizados y ambos estados de actividad conservados.

## Aceptación

1. El job `e2e` de `checks` registra el caso `SPEC-037 V1` aprobado en desktop y mobile.
2. El informe identifica alcance, pasos, resultados esperados, evidencia disponible, límites y acciones pendientes.
3. Los tres jobs de `checks` pasan en el mismo SHA de la PR. Registrar el enlace y el SHA antes del cierre y completar la segunda revisión independiente.

La aceptación se limita al piloto sintético de la [auditoría SPEC-036](../security/V1-audit.md).
