# SPEC-028 — Revisión 1 (agente desarrollador)

Fecha: 2026-12-27. Rama `agente/claude/issue-51`. Autor: Claude.

## Alcance revisado
Migración `Version202612270014.sql`; dominio `StudentAccess*`/`StudentSession*`; repositorios DBAL; `StudentSessionBoundary`; `DbalUserProvider`/`DatabaseUser`; controladores nuevos y rutas; React (`student-access.ts`, `StudentHome.tsx`, `StudentAccessControls.tsx`, `session.ts`, `main.tsx`); pruebas PHPUnit, node y Playwright.

## Hallazgos y correcciones durante el desarrollo
1. **Sesiones nativas en PHPUnit.** Un test HTTP en proceso con `NativeSessionStorage` falla en CLI («headers already sent»). Se añade el entorno de kernel `phpunit` (`config/packages/phpunit/framework.yaml`, sesiones `mock_file`). `APP_ENV` sigue siendo `test`; e2e y smokes no cambian.
2. **Escalada mediante login por contraseña.** Una cuenta de alumno podría cargarse por email en `json_login`. El proveedor excluye el dominio reservado al buscar por email; solo carga por ID (refresco). Prueba en `DbalUserProviderTest` y en el test HTTP.
3. **Acciones de tutor desde la sesión de alumno.** Además de los repositorios que exigen `guardian`, se añade denegación por defecto (`StudentSessionBoundary`) para que ninguna ruta futura quede expuesta por omisión.
4. **Revocación inmediata y rotación.** Se borra la cuenta (no basta `is_active`, que reactivaría sesiones viejas). La reemisión y el canje rotan la cuenta.
5. **Carreras.** Canje, emisión, revocación y marcado bloquean primero la fila `family` y luego el código (`FOR UPDATE OF c`), igual que el resto del repositorio. Un segundo canje concurrente vuelve a evaluar `used_at` y falla.
6. **Fuga de datos.** El alumno solo recibe su alias y sus actividades. Familia y alumno se derivan en servidor; el cuerpo del PATCH solo acepta `{status}` (asignación masiva → 400). Los exámenes no se pueden marcar.
7. **Contrato `/api/auth/me`.** Se añade `studentAccess` (booleano). El cliente lo trata como opcional, así que los tests de sesión anteriores siguen válidos.
8. **Colisiones con TestCase.** Los auxiliares se llaman `http`, `guardianJar`, `studentJar`, `issueCode`, `csrfHeader`, `decoded`, `seedFixtures`, `removeFixtures` y `fakeRepository`. No hay `name`, `run`, `count`, `fail` ni `setUp` sin `parent` problemático.
9. **Cobertura incompleta de acciones de tutor (hallazgo de la revisión 2).** `testStudentSessionIsDeniedEveryGuardianAction` omitía crear actividades, modificar el currículo, emitir invitaciones y otras rutas. Ahora recorre todas las rutas de tutor de `config/routes.yaml` (tokens CSRF, familias, invitaciones, perfiles demo, currículo `course|subject|topic|enrollment`, actividades GET/POST/PATCH, plan, tutor IA, acceso de alumno, canje y recurso) contra la familia propia y una ajena, con cabecera CSRF falsificada. Exige 404 en todas y compara un recuento de filas de 13 tablas antes y después para probar que no hubo efectos.

## Privacidad de menores
Solo perfiles «Demo N» registrados como demo; emails `@student-access.example.invalid`; códigos guardados como hash; respuestas `no-store`; todo tras `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`.

## Evidencia de pruebas
**No se ha ejecutado ninguna prueba en este entorno**: no hay PHP, PostgreSQL, Docker ni `node_modules`, y la ejecución de `node --test` necesitaba una aprobación que no estaba disponible. La revisión es estática (lectura del diff, comprobación manual de sintaxis, firmas y nombres). La evidencia válida debe ser `checks` sobre el HEAD de la PR o `bash scripts/verify-local.sh`.

## Riesgos residuales
- El canje no tiene un limitador de intentos propio (80 bits, 15 min y un código pendiente por alumno lo hacen inviable por fuerza bruta). Conviene revisarlo en la auditoría intensiva.
- Si se desactiva al tutor emisor después del canje, la sesión del alumno sigue hasta que otro tutor la revoque.
- Eliminar un perfil con acceso activo devuelve 409: hay que revocar antes.
- Cuenta para la próxima auditoría intensiva (autenticación).

Pendiente: revisión 2 por otro agente y `checks` en verde.
