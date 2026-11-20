# SPEC-009 — Segunda revisión de integración y regresión

## Verificación
- Test HTTP real con PHP/Symfony + PostgreSQL valida 401 anónimo, health pública, 401 con contraseña incorrecta, 200 con login correcto, cookie persistida, 200 con sesión activa, 401 inmediato tras desactivar usuario, y logout seguido de 401.
- Tests de `DbalUserProvider`: email, renovación de sesión por ID, rechazo de usuario desactivado y ausente.
- Tests de `LoginPayloadGuard`: JSON correcto, contraseña de 73 bytes, cuerpo desmesurado, tipo MIME incorrecto, email inválido.
- Tests de autorización de familias de SPEC-003 y de la identidad SPEC-008 permanecen en suite.
- Symfony Health y React demo siguen probados por CI.
- Ninguna API nueva permite inferir roles de tutor, calificaciones o recursos escolares.

## Riesgos que permanecen
- Cookie SameSite Strict y HttpOnly ayudan al aislamiento; HTTPS, proxies confiables y Secure obligatorio requieren configurar el despliegue.
- Rate limiting local configurado; un despliegue distribuido exige almacenamiento común y pruebas de carga.
- Ausentes recuperación de credenciales, verificación de email, consentimientos, CSRF explícito de operaciones mutadoras, permisos HTTP por familia y monitoreo.
- No hay datos reales ni autorización para publicación.

**Segunda revisión:** completada; integración definitiva supeditada al último pipeline verde.
