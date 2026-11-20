# SPEC-009 — Primera revisión de código: autenticación HTTP

## Arquitectura y alcance
- Symfony SecurityBundle implementa autenticación HTTP y sesión. La identidad procede exclusivamente de `app_user` en PostgreSQL.
- `DbalUserProvider` verifica `is_active` tanto al entrar como al renovar la sesión. Un usuario inactivo pierde acceso sin esperar al logout.
- `DatabaseUser` nunca asigna roles de familia ni permisos de tutor/alumno. `ROLE_USER` solamente verifica que existe una sesión autenticada.
- `AuthenticatedUserController` devuelve el UUID autenticado pero nunca email, contraseña ni hashes. `/api/health` sigue público.

## Hallazgos y correcciones verificables
1. **Alto — login exitoso devolvía 404:** falta de manejador terminal de `json_login`. Añadido `JsonLoginSuccessHandler`; probado con HTTP real.
2. **Alto — acceso autenticado devolvía 500:** controlador no registrado como servicio. Añadido `#[AsController]`; probado con HTTP real.
3. **Alto — contraseña bcrypt truncada:** el autenticador Symfony no aplicaba el límite de 72 bytes del puerto de identidad previo. Añadido `LoginPayloadGuard` que limita longitud, formato, email y tamaño máximo del JSON antes del firewall; añadido test unitario.
4. **Medio — suite con PHPUnit notices:** dobles `createMock` sin expectativas. Sustituidos por `createStub`.
5. **Operativa:** lock de Composer regenerado para SecurityBundle y RateLimiter; eliminado el workflow temporal de escritura. La CI mantiene validación de lock.

## Límites
No se ha habilitado registro público, carga de información de menores ni rutas de recursos académicos. Faltan controles de producción, descritos en auditoría intensiva.

**Primera revisión:** completada, con correcciones incorporadas; el CI final debe validar la rama.
