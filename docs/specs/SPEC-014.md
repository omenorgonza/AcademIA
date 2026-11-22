# SPEC-014 — Crear una familia desde una cuenta tutora verificada

## Alcance
Los usuarios que ya tienen una membresía **guardian** activa pueden crear una segunda unidad familiar con un alias no identificativo. No se habilita registro público, verificación de edad, consentimiento parental o altas de alumnos.

## API
- `GET /api/auth/family-creation-token` requiere sesión; devuelve `{"token":"..."}` en respuesta privada y no cacheable. La cookie de sesión es HttpOnly/SameSite Strict.
- `POST /api/families` requiere sesión, token CSRF en cabecera `X-Academia-CSRF`, `Content-Type: application/json`, cuerpo estrictamente `{"displayName":"alias"}`.
- Solo el actor con al menos una membresía guardian activa puede crear otra familia. Student, usuario sin familia, cuenta revocada y usuario anónimo no pueden.
- Alias de 1 a 80 caracteres ASCII alfanuméricos, espacios, guion y subrayado (sin datos de personas ni HTML); trim aplicado.
- El backend genera un UUID aleatorio, crea familia y membresía guardian activa en una transacción. No admite `role`, `userId` o `familyId` enviados por cliente.
- Respuesta 201: `{"familyId":"UUID"}`; 400 datos inválidos, 403 sin permiso/CSRF, 415 formato no JSON; nunca devuelve datos de menores.
- La interfaz únicamente muestra el formulario a tutores verificados, vuelve a consultar las familias tras crearla y presenta un aviso de no introducir información personal.
- Las suites de PHPUnit, Node y Playwright prueban validación, aislamiento, sesión y CSRF end-to-end usando exclusivamente datos sintéticos de CI.

## Límites
No es un alta abierta. La primera cuenta tutora debe ser aprovisionada de manera controlada. No se crean perfiles ni se recogen datos de menores. Exige controles adicionales antes de un despliegue público.
