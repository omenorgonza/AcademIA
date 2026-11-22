# PR #15 — Revisión 1: alcance, calidad y diseño

Fecha: 2026-11-22. Revisión previa a la PR de SPEC-015.

## Elementos revisados
- `BootstrapInitialGuardian` valida email normalizado, alias y contraseña por el contrato `CredentialHasher`.
- `InitialGuardianRepository` mantiene el dominio desacoplado de Doctrine; `DbalInitialGuardianRepository` implementa la única transacción de tres tablas (`app_user`, `family`, `family_membership`).
- El bootstrap solo permite crear el primer tutor de una base vacía. La condición de guardián previo incluye cualquier membresía, activa o inactiva; evita reapropiación por revocación.
- El bloqueo advisory `pg_advisory_xact_lock(15015)` se adquiere dentro de la transacción antes de contar tutores; impide dos aprovisionamientos iniciales concurrentes.
- `bootstrap-guardian.php` impide uso fuera de APP_ENV=dev/test, exige bandera explícita y restringe DB al nombre `academia_dev` o `academia_test`; no existe API pública.
- Contraseña solo por STDIN no interactivo, con validación de longitud; nunca por argumentos, query string o logs. Adaptador de hash existente.
- Documentación de roadmap V1 y módulo opcional Kudos Rewards, sin alterar autorizaciones reales ni desplegar lógica de recompensa.

## Hallazgos
- Se añadió **prueba smoke de persistencia real** en base PostgreSQL efímera, después de las pruebas HTTP existentes; valida hash, rol, familia y rechazo del segundo intento.
- La operación manual de bootstrap es intencionadamente de una sola vez; no debe usarse como alternativa a gestión de cuentas en producción.
- El CI mantiene credenciales sintéticas que no deben usarse fuera de pruebas.

## Evidencia de ejecución
GitHub Actions run 45023652955, SHA de implementación 16aeca8bbd32c3db7a29abf9c7ed047b67dc4739:
- PHPUnit: 73 pruebas / 114 aserciones.
- Cliente React/Node: 15 pruebas correctas.
- Playwright Chromium: 7 pruebas completas contra PostgreSQL real.
- Smoke de inicialización: tutor/familia persistidos y segundo bootstrap denegado.
- Backend, frontend y e2e: SUCCESS.

**Decisión:** revisión 1 superada para el alcance de desarrollo, sin autorización de lanzamiento público.
