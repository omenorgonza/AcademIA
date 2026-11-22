# PR #14 — Primera revisión: diseño, seguridad y alcance

**Fecha:** 2026-11-22. **Especificación:** SPEC-014.

## Cambios examinados
- `CreateGuardianFamily` orquesta validación sin depender del framework y se apoya en un puerto `FamilyCreationRepository`.
- `DbalFamilyCreationRepository` ejecuta dentro de una transacción el `INSERT` de `family` y `family_membership`, revalidando la condición guardian/activo antes de escribir.
- La identidad del autor se obtiene de `Security::getUser()`, nunca del JSON enviado por el cliente; el nuevo endpoint es privado en el firewall.
- Formato estricto: un único campo `displayName`, texto de 1-80 caracteres con alfabeto limitado, sin posibilidad de asignar `role`, `userId` ni `familyId` a voluntad.
- CSRF generado mediante 32 bytes aleatorios y guardado en la sesión; token en header y comparación `hash_equals`; tras creación se consume el token. El endpoint token usa `Cache-Control: private, no-store`.
- React solicita token para cada operación, muestra el formulario únicamente si la API devuelve rol guardian verificado y vuelve a consultar las membresías después de crear.
- Las rutas de demostración no cambian y no se habilitan datos de menores.

## Hallazgos y correcciones
- Se corrigió el proveedor de datos de PHPUnit 13: se usa `#[DataProvider]` en vez de anotación heredada.
- La consulta de rol se repite dentro de la transacción para reducir el riesgo de autorización obsoleta.
- Se añadió test E2E que comprueba la ausencia de token, acceso de alumno, token consumido y rechazo de asignación masiva de campos.

## Riesgos y decisiones
- Sigue faltando el aprovisionamiento/verificación de la **primera** cuenta tutora; la creación de familias solo se ofrece a tutores ya autorizados.
- No hay alta de menores, consentimiento parental ni privacidad de producción; mantener el proyecto como prototipo.
- El formulario avisa de no utilizar nombres reales de menores. La app no debe habilitarse en Internet para datos personales.
- No se han modificado migraciones ni modelos de alumnos; no se requieren permisos extra en DB.

## Evidencia de la primera ejecución
GitHub Actions #45022666679:
- Frontend: 15/15 pruebas.
- Backend: 64 pruebas, 96 aserciones, smoke de autenticación/aislamiento/proxy.
- Playwright: 7/7 pruebas en Chromium real y Postgres efímero.

**Resultado:** primera revisión superada, a falta de segunda revisión documentada sobre regresión integral y CI definitivo.
