# SPEC-023-B — Revisión 2 de integración y regresión

Fecha: 2026-11-23. Commit de implementación probado: `cf2aac3bb6fc6528c4bbe20e79f4a755038ef017`.

## Revisión de diff
- Migración SQL `013` es aditiva e idempotente: crea tabla `study_private_note`, no reescribe títulos/actividades previas. No hay columna para texto plano de nota. FKs compuestas por familia + actividad, y familia + alumno. Cascada para eliminación del recurso o perfil.
- `DbalAcademicNoteRepository` exige tutor activo de familia, usuario activo y alumno expresamente `demo_student_registration`. La lectura autoriza *antes de* obtener ciphertext y descifrar. La escritura valida UTF-8 y ≤4096 bytes, usa transacción y bloqueo de fila de familia, cifra y hace upsert de ciphertext.
- Sin rutas API, interfaz o activación de datos de menores. El cifrado se inyecta por constructor al repositorio; no se registra públicamente el adaptador en DI. Se evita exposición accidental en el navegador.
- `AcademicCipherFromEnvironment` no tiene clave de fallback ni depende de APP_SECRET. Exige mapa de claves y versión activa; los errores no muestran material secreto. Tests usan llaves ficticias de 32 bytes.
- El primer intento de pruebas detectó que el test de manipulación insertaba un ciphertext demasiado corto para el CHECK SQL. Se corrigió el test para mutar un ciphertext de longitud válida, de modo que se verifique el rechazo del tag autenticado.
- La segunda ejecución completa falló en **Playwright por ocupación del puerto 5173 por el preview React**. Se detuvo el preview, se repitió integralmente la prueba en Codespaces y pasó. No se modificó código de producción para solucionar el conflicto.
- Pendiente revisar revocación concurrente entre autorización de lectura y descifrado; esta funcionalidad permanece sin API/consumidores externos.

## Evidencia final de pruebas (Codespaces)
Comando:
```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
XDEBUG_MODE=off bash scripts/verify-local.sh --local-postgres
```

Log de la **tercera ejecución**, `/tmp/academia-023b-verify3.log`, sobre el árbol de código del commit:
- `OK (171 tests, 490 assertions)`.
- Frontend: `# pass 34`, `# fail 0`.
- Playwright: `17 passed (36.5s)`.
- `[8/8] All verification steps PASSED. The disposable database will now be deleted.`
- `git diff --cached --check` sin errores.
- No se usó GitHub Actions, ni datos reales, ni servicio LLM.

## Riesgos residuales
- **Las tablas existentes de títulos, planes y nombres siguen en texto claro**. No se declara cifrado integral de la aplicación ni protección GDPR de producto final.
- Secretos de producción, renovación/rotación, respaldo y borrado de backups, retención y exportación siguen pendientes.
- Falta revisión del control de acceso concurrente y futura API específica antes de permitir acceso de usuarios reales.
- No existe consentimiento parental verificable ni habilitación para introducir datos reales.

**Dictamen:** segunda revisión aprobada. Integración permitida **solo como infraestructura interna de demo con perfiles ficticios**.
