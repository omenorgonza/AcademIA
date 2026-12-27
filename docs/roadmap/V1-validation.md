# V1 · Resumen ejecutivo y validación

**V1 validada en CI para el piloto sintético.** El alumno completó un deber y recibió feedback automático. El tutor revisó la corrección y el alumno pudo consultar el comentario tras recargar. El recorrido pasó en escritorio y móvil emulado. El lanzamiento público y el uso de datos reales de menores siguen bloqueados.

## Guion de demostración

Usar una familia de prueba, una cuenta de tutor en `example.invalid` y un perfil `Demo N`. Para una presentación manual, seguir la [guía de demo protegida](../development/protected-demo.md). Abrir la sesión del alumno en otro contexto de navegador.

| Paso | Acción | Resultado esperado |
| --- | --- | --- |
| 1 | El tutor matricula al perfil en Matemáticas, valida Proporciones, crea un deber y un examen y activa el acceso. | El alumno entra con el código de un solo uso y reconoce su alias. |
| 2 | El alumno localiza el deber en el plan y lo marca como hecho en sus actividades. | El resumen pasa de 0 a 1 de 1. El examen sigue pendiente y sin control de edición. |
| 3 | En Practicar, el alumno pide un ejercicio y explica una proporción con un ejemplo. | Aparecen una corrección formativa y una respuesta en el resumen. |
| 4 | El tutor abre el progreso, comprueba los dos contadores y anula la corrección con un comentario. | El historial registra la revisión. Los criterios anulados dejan de computar. |
| 5 | El alumno recarga y consulta la revisión. Ambos cierran sesión. | Se conserva el deber hecho y el examen pendiente. El comentario se muestra sin el correo del tutor. |

El [caso SPEC-037 V1](../../frontend/e2e/academia.spec.ts) prepara el perfil, catálogo, actividades y código por API con CSRF. Usa la interfaz para el inicio de sesión, trabajo, revisión y cierre. Los casos de catálogo, actividades y SPEC-028 del mismo fichero cubren por separado el alta por interfaz y la revocación.

## Evidencia para aceptar el hito

La revisión de la issue #60 confirma que los tres jobs de [checks del commit validado](https://github.com/omenorgonza/AcademIA/commit/4ac395105af59b83773f9d05a41d00cef25ab559/checks) pasaron en `4ac395105af59b83773f9d05a41d00cef25ab559`. El enlace abre los resultados por SHA. La revisión no incluyó el identificador de ejecución de Actions.

| Control | Evidencia | Resultado |
| --- | --- | --- |
| Recorrido SPEC-037 V1 | El job `e2e` ejecuta la suite completa. La [configuración de Playwright](../../frontend/playwright.config.ts) incluye el caso marcado con `@mobile` en ambos proyectos. | `desktop` aprobado y `mobile` aprobado según el resultado del job tras corregir la creación de actividades. |
| Regresión y compilación | [Flujo checks](../../.github/workflows/checks.yml) | `backend`, `frontend` y `e2e` aprobados en el mismo SHA. |
| Recuperación de la demo | El job `backend` comprueba el alta inicial del tutor en una base efímera. | Alta aprobada. La [prueba de restauración](../../scripts/demo-recovery-test.sh) queda fuera del flujo y sin evidencia de ejecución. |
| Privacidad y seguridad | [Auditoría intensiva SPEC-036](../security/V1-audit.md) y regresiones automatizadas de aislamiento familiar y privacidad | Regresiones aprobadas dentro del alcance del piloto. Siguen abiertos los controles para datos reales. |
| Revisión de cambios | [Revisión 1](../reviews/037-review-1.md) y hallazgo de la revisión independiente de la issue #60 | Informe actualizado tras el hallazgo. Falta documentar la aprobación independiente del diff final. |

Para reproducir el recorrido aislado desde `frontend/`, preparar la base desechable y las fixtures del job e2e y ejecutar `npm run test:e2e -- --grep "SPEC-037 V1"`. Para la batería completa seguir la [verificación local](../development/local-verification.md). Una ejecución filtrada solo acredita los casos ejecutados.

## Límites y próximos pasos

1. **Cierre del piloto.** Para cerrar la PR, comprobar que el nuevo HEAD mantiene los tres jobs en verde, registrar el enlace directo de Actions de esa ejecución y completar la revisión 2 del diff final.
2. **Antes de compartir la demo.** Mantener acceso protegido y tutor offline. Verificar restauración, usar TLS fuera de loopback y resolver cifrado y rotación de copias (A-09). La emulación móvil y axe dejan pendiente la evaluación manual con dispositivos y tecnologías de asistencia.
3. **Antes de admitir menores reales.** Resolver A-01 con responsables de producto, privacidad y seguridad. Verificar identidad adulta, vínculo y consentimiento parental, retención y ejercicio de derechos. Revisar dependencias y realizar pruebas de seguridad del despliegue. El perfil ficticio y la revisión humana de ejercicios no acreditan estos controles.
