# V1 · Resumen ejecutivo y validación

**Decisión pendiente.** El piloto permite evaluar si un tutor puede seguir el trabajo de un alumno ficticio y corregir el feedback automático. El recorrido está definido en código. El último intento comunicado falló al crear las actividades. Falta repetir la CI con la corrección y completar la revisión independiente. El lanzamiento público y el uso de datos reales de menores siguen bloqueados.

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

| Control | Dónde comprobarlo | Estado |
| --- | --- | --- |
| Recorrido completo | Informe Playwright de `e2e`, caso SPEC-037 V1 en desktop y mobile | Ambos fallaron antes de la corrección. Nueva ejecución pendiente |
| Regresión y compilación | [checks](../../.github/workflows/checks.yml), jobs backend, frontend y e2e en el mismo SHA | e2e falló. Sin evidencia de los otros dos jobs en el extracto |
| Recuperación de la demo | Paso de bootstrap del backend y [prueba de recuperación](../../scripts/demo-recovery-test.sh) | Pendiente de ejecución verificable |
| Privacidad y seguridad | [Auditoría intensiva SPEC-036](../security/V1-audit.md) y casos SPEC-028 y SPEC-032 | Informe estático disponible. Regresión pendiente |
| Revisión de cambios | [Revisión 1](../reviews/037-review-1.md) | Comprobaciones parciales. Falta revisión 2 |

Para reproducir el recorrido aislado desde `frontend/`, preparar la base desechable y las fixtures del job e2e y ejecutar `npm run test:e2e -- --grep "SPEC-037 V1"`. Para la batería completa seguir la [verificación local](../development/local-verification.md). Una ejecución filtrada solo acredita los casos ejecutados.

## Límites y próximos pasos

1. **Cierre del piloto.** Registrar SHA, enlace a la ejecución de checks y resultados de ambos proyectos. Resolver fallos y repetir las comprobaciones sobre el último cambio. El TL u otro agente debe revisar el diff completo.
2. **Antes de compartir la demo.** Mantener acceso protegido y tutor offline. Verificar restauración, usar TLS fuera de loopback y resolver cifrado y rotación de copias (A-09). La emulación móvil y axe dejan pendiente la evaluación manual con dispositivos y tecnologías de asistencia.
3. **Antes de admitir menores reales.** Resolver A-01 con responsables de producto, privacidad y seguridad. Verificar identidad adulta, vínculo y consentimiento parental, retención y ejercicio de derechos. Revisar dependencias y realizar pruebas de seguridad del despliegue. El perfil ficticio y la revisión humana de ejercicios no acreditan estos controles.
