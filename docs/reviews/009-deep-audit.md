# SPEC-009 — Auditoría intensiva (tercer PR desde la anterior: #9)

## Modelo de amenazas
Actores: usuario anónimo, alumno que intenta acceder a datos de hermanos, tutor de otra familia, cuenta desactivada, atacante por fuerza bruta, atacante CSRF, atacante con un cookie robado y operador de infraestructura mal configurada.

Activos: contraseñas, cookies de sesión, identidad y asociaciones familiares, materiales y notas académicas de menores.

## Límites de confianza
Navegador/cliente -> servidor Symfony -> SecurityBundle -> `DbalUserProvider` -> PostgreSQL. Autenticación no equivale a autorización de recurso. La validación de acceso académico permanece exclusivamente en el servicio de acceso por familia. Las credenciales y roles no se toman de afirmaciones del cliente.

## Hallazgos
- **Alto, corregido:** el login exitoso continuaba a un controlador inexistente (404); añadido handler JSON terminal.
- **Alto, corregido:** controlador autenticado privado (500); añadido atributo de controlador.
- **Alto, corregido:** bcrypt verifica contraseñas de más de 72 bytes truncando silenciosamente; añadida validación previa a autenticación.
- **Alto, corregido:** sesión de usuario desactivado retenía autorización de acceso si el provider no renovaba; ahora consulta estado activo en cada refresh y lo prueba con HTTP real.
- **Alto, pendiente / bloqueo de despliegue:** no hay alta parental verificada ni consentimiento para menores, autorización HTTP de recursos familiares, políticas de eliminación y retención, recuperación de credenciales, auditoría de acceso, ni protección CSRF integral en operaciones mutadoras.
- **Medio, pendiente / bloqueo de despliegue:** debe imponerse HTTPS, cookie Secure y proxy confiable en despliegue real. `cookie_secure: auto` es únicamente aceptable en desarrollo.
- **Medio, pendiente:** rate limiter de login puede requerir almacenamiento compartido para varios nodos y controles adicionales frente a ataques distribuidos.
- **Medio, pendiente:** no hay todavía auditoría automática de dependencias y gestión de secretos de producción.

## Regresión y estado
- GitHub Actions ejecuta Composer validate/install, sintaxis PHP, PHPUnit con PostgreSQL 17, smoke HTTP de sesión y build/HTTP smoke frontend.
- Revisión 1 y 2 completadas y registradas en archivos independientes.
- Ningún endpoint académico con datos personales se publica en esta entrega.

## Decisión de despliegue
**Apto para fusionar como infraestructura de autenticación de desarrollo únicamente. NO apto para cuentas reales, información de menores ni acceso público.** No confundir CI verde con autorización legal/operativa de lanzamiento.
