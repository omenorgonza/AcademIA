# SPEC-004 — Base de identidad y credenciales (en desarrollo)

## Meta
Preparar credenciales seguras para cuentas de adultos sin exponer registro ni login HTTP hasta tener controles completos.

## Reglas
- Alta de alumnos solamente mediante consentimiento parental verificado y relación con familia.
- Nunca almacenar contraseñas en claro; usar el componente PasswordHasher de Symfony.
- Email normalizado para búsquedas, sin identificadores obtenidos de parámetros del cliente para autorización.
- Validación de longitud de contraseña antes de hacer hash, límites antidenegación de servicio, y nunca registrar contraseñas.
- Cuentas inactivas y membresías revocadas siempre rechazan acceso.
- Endpoint de acceso y rutas académicas permanecerán cerrados hasta implementar firewall con sesión segura, CSRF, rate limit, política de recuperación y tests HTTP de escalada de privilegios.

## Primer incremento
- Adaptador PasswordHasher con verificación, rechazo de contraseñas excesivamente largas y comprobación de rehash.
- Contrato de pruebas unitarias, CI y especificación de alta parental.
- No se crea aún flujo público de registro.

## Criterios de aceptación
1. La contraseña almacenada nunca coincide con el secreto en claro.
2. Contraseña correcta válida, incorrecta inválida.
3. No se acepta contraseña en blanco ni demasiado larga.
4. Una huella distinta se produce en dos operaciones independientes para la misma contraseña (sal aleatoria).
5. Las pruebas previas y aislamiento de familias siguen pasando.
