# SPEC-021 — Auditoría intensiva (hito tercera PR)

## Modelo de amenazas
Activos: sesiones de guardian, pertenencia familiar, datos de menores potenciales, contenido educativo y costes de servicio. Amenazas: IDOR entre familias, invocación sin CSRF, prompt injection, exfiltración de datos sensibles, gasto descontrolado, salida inapropiada, registro de conversaciones y filtración por caché.

## Controles presentes
1. El endpoint solo está disponible en dev/test con bandera explícita de perfiles sintéticos.
2. El actor procede de sesión Symfony; el repositorio comprueba rol guardian activo en familia. Sin ID de alumno en payload.
3. Vocabulario cerrado en backend, longitud corta, token CSRF, respuesta `private, no-store`.
4. Adaptador sin dependencias de red, sin modelo LLM, sin logs de prompts, sin secretos o coste por token.
5. Payload fijo evita inyección de instrucciones de usuarios; la respuesta está limitada por longitud y campos conocidos.
6. No hay nuevas migraciones ni tablas de perfiles.

## Riesgos y gates pendientes
- No activar un proveedor LLM sin configuración de cuotas persistentes, timeouts, cancelación, presupuesto, moderación, privacidad de menores, contrato de encargado de tratamiento, observabilidad sin contenido sensible, revisión humana y pruebas adversariales.
- Sin garantía legal de identidad de adulto o potestad parental; prohibida producción con datos personales de menores.
- Faltan E2E específicas de la nueva ruta HTTP, ataques de CSRF/IDOR y accesibilidad exhaustiva: la CI actual comprueba regresión general, no implica pentest.
- Auditoría de dependencias específica contra vulnerabilidades y restauración de backups no verificada aquí.
- Cambios de familia con respuesta en vuelo mitigados parcialmente por remount; un verdadero entorno multi-familia requiere pruebas E2E de cambios rápidos.

## Conclusión
Aceptable **solo** como demostración local cerrada. No habilitar proveedores remotos ni datos reales hasta cubrir los controles abiertos.
