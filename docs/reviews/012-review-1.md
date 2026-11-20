# SPEC-012 — Primera revisión: autorización y contratos

## Código revisado
- `ListMyFamilyContexts` depende de un puerto hexagonal, `FamilyContextRepository`, y no de Doctrine/Symfony.
- `DbalFamilyContextRepository` filtra usando exclusivamente `m.user_id = :actor`, membresía activa y cuenta activa; no existe filtrado por parámetros del cliente.
- `MyFamilyContextsController` obtiene el actor únicamente mediante `Security::getUser()`. Devuelve 401 sin una identidad de base de datos y `Cache-Control: private, no-store`.
- Los datos devueltos son únicamente `familyId` y el rol de la membresía del actor. No se incluyen nombres, email, IDs de alumno, calificaciones o perfiles de hermanos.
- Al resolver la lista, no se usa el rol de demo del frontend ni se concede permiso a una familia ajena.
- `frontend/src/families.ts` verifica esquema, UUID y rol permitido antes de permitir su presentación; utiliza cookies same-origin sin persistencia en almacenamiento.
- El portal muestra estados de carga, error y lista vacía sin atribuir automáticamente rol de tutor/alumno.
- Se añadió prueba de caso de uso que rechaza actor vacío y comprueba que el repositorio recibe el actor del servidor.

## Riesgos y límites
- Esta ruta solo revela las membresías *propias* del actor y no datos escolares. Sigue faltando un flujo parental de alta y consentimiento verificado.
- Mostrar UUID de familia a miembros activos es aceptable para el contrato de datos, pero debe evitarse utilizarlo como sustituto de una comprobación de acceso en otros endpoints.
- La selección de rol de demostración no concede identidad real.

**Resultado primera revisión:** satisfactoria en el alcance del incremento, pendiente de ejecución final de CI.
