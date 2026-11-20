# SPEC-008 — Primera revisión: arquitectura, identidad y privacidad

- El caso de uso `PasswordAuthenticationService` solo conoce puertos de identidad y credenciales; no accede directamente a Symfony ni a SQL.
- La identidad de retorno proviene de `app_user.id` recuperado por el repositorio, no de campos del cliente.
- No se devuelven hashes, detalles de usuario ni distinción pública entre cuenta inactiva y contraseña incorrecta.
- Se comprueban longitud y sintaxis de email y contraseña antes de buscar en base de datos.
- El adaptador DBAL parametriza SQL y busca `lower(email)` con índice único para prevenir colisiones.
- No existe login HTTP ni capacidad pública de registro. Datos de menores siguen sin endpoints públicos.
- **Riesgo pendiente:** las rutas futuras requerirán política de rate limit, errores indistinguibles con consideración de tiempos, CSRF y sesiones seguras.
- **Riesgo pendiente:** migración SQL de desarrollo no es motor versionado de producción. El índice `lower(email)` podría fallar sobre datos reales duplicados; comprobar y reconciliar antes de operar en producción.

Revisión 1 completada en alcance de infraestructura, sujeta a CI.
