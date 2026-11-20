# SPEC-008 — Validación de identidad contra PostgreSQL

## Alcance
Construir el caso de uso de verificación de credenciales sin publicar todavía un login HTTP. La siguiente fase conectará este servicio a un firewall, sesiones seguras y endpoints protegidos.

## Requisitos
- La identidad sale de un registro de usuario activo en PostgreSQL, no de un rol o ID suministrado por el cliente.
- La búsqueda de email ignora mayúsculas y espacios periféricos; se rechazan entradas inválidas o desmesuradas antes de acceder a la base.
- Un usuario inactivo y uno inexistente no reciben identidad.
- Solo se verifica el hash usando el puerto CredentialHasher (SPEC-004); no se almacena ni devuelve la contraseña.
- Un índice único `lower(email)` impide altas duplicadas que solo difieran en mayúsculas.
- Pruebas unitarias de autorización de credenciales y tests de integración con PostgreSQL 17 (incluidas cuentas inactivas y colisiones de email).
- Sigue prohibido exponer datos personales de menores en endpoints públicos.

## Fuera de alcance
Login HTTP, sesiones, CSRF, rate limiting, restablecimiento de contraseña, alta de tutores, consentimiento parental y recuperación de cuentas. Estos son requisitos previos para usar la plataforma con datos reales.
