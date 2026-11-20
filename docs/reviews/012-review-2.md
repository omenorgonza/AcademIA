# SPEC-012 — Segunda revisión: integración y regresión

## Regresión
- Se mantienen los tests PHPUnit de identidad, contraseñas y autorización por familia y recurso.
- El smoke HTTP existente de PostgreSQL/Symfony ahora comprueba adicionalmente GET /api/auth/families: 401 anónimo, respuesta filtrada para tutor, alumno con rol propio incluso si solicita `role=guardian`, y lista vacía cuando la membresía es revocada.
- El smoke verifica que la familia ajena no aparece en la respuesta del tutor.
- El frontend añade pruebas de contrato: membresía del tutor, lista vacía, rechazo de roles arbitrarios, UUID inválido, sesión caducada y error de servidor.
- La interfaz React se compila con TypeScript; el pipeline mantiene las pruebas de login/logout, revocación de cuenta, aislamiento entre hermanos y proxy Vite->Symfony.
- No se han alterado migraciones, dependencias de Composer ni la política de permisos del dominio.
- La salida API es de solo lectura, sin CSRF/acciones de escritura nuevas.

## Límites y decisión
- No exponer el sistema al público ni cargar datos reales de menores: consentimiento parental, alta, recuperación de cuentas y controles de producción quedan pendientes.
- En una futura pantalla con información de alumnos, cada operación debe volver a consultar políticas del servidor; no confiar únicamente en `familyId`/rol mostrado.

**Resultado segunda revisión:** satisfactoria en el alcance del incremento, condicionada a CI final verde.
