# PR #15 — Revisión 2: regresiones e integración

Fecha: 2026-11-22. Segunda iteración separada sobre el conjunto de cambios de SPEC-015.

## Contratos de API y UX anteriores
- No se modifica ninguna ruta pública o protegida ni el esquema; los clientes React existentes siguen consultando `/api/auth/me`, `/api/auth/families` y `/api/families`.
- El aprovisionamiento se realiza offline (CLI) y deja cuenta/tutor con el mismo esquema de membresías consumido por `MyFamilyContextsController` y la interfaz familiar.
- El hash de contraseña es producido por `SymfonyCredentialHasher` y es compatible con el proveedor de identidad actual.
- La suite de login, logout, revocación, aislamiento entre familias y creación por tutor autorizado se ejecuta ANTES de crear el primer tutor de CI.
- El sembrado usa base `academia_test` efímera; el job E2E usa otra base `academia_e2e` y no está autorizado para ejecutar el bootstrap.

## Verificaciones adversariales
- Segunda creación: rechazada aunque el email y alias sean distintos; la condición no depende del actor que solicita.
- Email inválido, alias vacío, largo, no ASCII/HTML y contraseña fuera de límites: fallan antes del repositorio.
- Fallo en cualquiera de las tres inserciones DBAL debe revertir transacción; no hay creación parcial de membresía.
- El script no recibe datos personales de menores y no existe ruta de autoservicio para alumnos.
- Un proceso distinto que invoque bootstrap también utiliza el mismo bloqueo advisory sobre el mismo DB.

## Evidencia
CI de implementación #45023652955: **backend/ frontend / e2e SUCCESS**. PHPUnit 73 pruebas, 114 aserciones; React 15 pruebas; Playwright 7; smoke de bootstrap con PostgreSQL 17 verificado.

## Riesgos residuales
- No es un flujo de registro adulto completo: falta identidad y correo verificados, recuperación de acceso, invitaciones, consentimiento, límites de intentos de aprovisionamiento y políticas de producción.
- El CLI es útil para desarrollo y demos sin datos reales; no se debe señalar como apto para producción.
- La base PostgreSQL de desarrollo debe configurarse de forma aislada y no contener datos personales.

**Decisión:** revisión de regresiones superada en el alcance, condicionada a CI final sobre la rama antes de abrir PR.
