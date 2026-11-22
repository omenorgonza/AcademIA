# SPEC-016 — Invitaciones de tutor a tutor, sin registro público

## Decisión de seguridad
Este incremento solo permite invitar a **cuentas ya existentes que tengan una membresía guardian activa en otra familia**. No crea cuentas de adultos, no verifica legalmente identidad o parentesco y no vincula perfiles de menores. La funcionalidad permanece de desarrollo hasta disponer de verificación adulta real.

## API
- `GET /api/auth/guardian-invitation-token`: sesión autenticada, devuelve token CSRF específico de invitaciones, privado y no cacheable.
- `POST /api/families/{familyId}/guardian-invitations`: JSON estricto `{"email":"..."}`, sesión, CSRF, guardian activo de esa familia. Devuelve 201 `{"invitationToken":"...","expiresAt":"..."}`; la credencial se revela exactamente una vez, no se guarda en claro.
- `POST /api/guardian-invitations/accept`: JSON estricto `{"invitationToken":"64 hex"}`, sesión, CSRF, cuenta activa de email destinatario que ya sea guardian activo de otra familia; no acepta cambio de `role` o `familyId`. Responde 200 `{"familyId":"..."}`.
- Expiración a las 48 horas, token aleatorio de 32 bytes, SHA-256 persistido. Un solo uso, con bloqueo de fila `FOR UPDATE` y transacción.
- Se requiere una comprobación del propio usuario de su cuenta; nunca enviar token por email desde servidor ni insertarlo en URLs.
- No se envía invitación por correo automáticamente. Quien invita debe **compartir el token por un canal independiente y seguro**.
- Un guardian no puede invitarse a sí mismo ni aceptar dos veces. Sin información de tutores ajenos en la respuesta de errores.
- Cuota: máximo 5 invitaciones emitidas por tutor y familia en ventana móvil de una hora (incluye caducadas, evita abuso).
- La aceptación nunca incluye detalles de alumnos ni permisos fuera de la familia invitante.
- Solo se permiten datos ficticios en pruebas hasta completar comprobación adulta/parental.

## Pruebas
- PHPUnit: validación de correo, token, rol y error homogéneo.
- PostgreSQL real en CI: transacción, no reproducción, caducidad, destinatario equivocado, uso por alumno, familia ajena y límites.
- Playwright: sesión y emisión por tutor; destinatario elegible acepta y ve membresía; alumno y usuario ajeno denegados.
- Doble revisión documentada antes de abrir la PR.

## Limitaciones
Esto no certifica que el invitado sea adulto ni tenga potestad legal sobre menores; solo valida una membresía guardian previamente verificada dentro de AcademIA. Antes de tener cuentas reales de menores se requerirá identidad adulta/consentimiento y mecanismos de auditoría/borrado.
