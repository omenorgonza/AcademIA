# SPEC-017 — Consentimiento simulado y perfiles de alumnos ficticios (solo desarrollo)

## Motivo de alcance limitado
La PR #16 no acredita identidad ni potestad parental. Por eso **NO se permitirá dar de alta perfiles reales de menores**. Este incremento proporciona un flujo seguro para validar interfaz, persistencia, permisos y eliminación en demos, y prepara los contratos para un posterior consentimiento verificable legalmente. No llamamos a esta confirmación "consentimiento parental verificado".

## API
Con sesión Symfony activa:
- `GET /api/families/{familyId}/demo-students`: solo guardian activo; devuelve perfiles ficticios creados por esta herramienta (no lista todos los student_profile previos).
- `GET /api/auth/demo-student-csrf`: token CSRF dedicado de sesión, no cacheable.
- `POST /api/families/{familyId}/demo-students`: requiere guardian activo, CSRF válido, APP_ENV=dev/test, flag `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`, cuerpo estricto `{"alias":"Demo 1","acknowledged":true}`. No acepta nombres libres ni identidad de otro usuario. Alias permitido `Demo N` (N=1..999). Crea student_profile no vinculado a cuenta + registro de confirmación de demo, de forma atómica. Responde 201 con UUID. No promete cumplimiento legal.
- `DELETE /api/families/{familyId}/demo-students/{studentId}`: misma autorización, CSRF, entorno restringido; elimina físicamente ambos registros ficticios cuando no hay recursos o miembros asociados. Código 409 si no puede eliminar con seguridad; no elimina perfiles creados por otras vías.
- Se niega 404 a familia ajena, usuario alumno o perfil inexistente, 403 sin CSRF, 400 JSON/alias inválido. Respuestas privadas `Cache-Control: no-store`.

## Diseño
- Adaptador DBAL parametrizado y transaccional; comprobar membresía guardian activa en cada operación.
- Tabla `demo_student_registration` con FK student_profile y fecha de confirmación ficticia, asociada a guardian emisor; solo perfiles de demos.
- Ningún alumno puede iniciar sesión con un perfil creado de este modo.
- La interfaz no solicita nombre, fecha de nacimiento, centro, teléfono ni otros datos identificativos.
- E2E real: crear -> listar -> denegar acceso alumno/otra familia -> eliminar -> no listar; CSRF y flag de entorno.
- Cuando se implemente consentimiento real, la vía ficticia no será promovida automáticamente: los consentimientos simulados nunca servirán como prueba de consentimiento legal.

## Prohibiciones
No usar nombres reales ni otros datos de menores. No usar esta funcionalidad fuera de bases de desarrollo vacías o fixtures desechables. No desplegar públicamente.
