# SPEC-023-B — Persistencia cifrada de notas académicas sintéticas

## Objetivo
Probar **cifrado real en PostgreSQL** con un campo académico nuevo y control de acceso, sin transcribir ni transformar campos existentes en claro.

## Alcance
- Migración `013`: `study_private_note` con `family_id`, `activity_id`, `student_id` y `ciphertext`. Las FKs compuestas impiden mezclar familias/actividades/alumnos. La eliminación en cascada del alumno o actividad elimina las notas; no supone garantía de borrado en backups.
- Un repositorio interno `AcademicNoteRepository` permite guardar y leer notas asociadas a **actividades ficticias** cuyos alumnos estén marcados en `demo_student_registration`.
- Solo tutor `guardian` activo en la familia, con cuenta activa. Se comprueba autorización **antes** de cifrar y descifrar; familia/actividad ajena da resultado indistinguible de inexistente.
- `SodiumAcademicFieldCipher` de SPEC-023-A cifra con contexto familia/alumno/campo `private_note`, y solo se almacena la cadena cifrada.
- Provisión *fail-closed* `AcademicCipherFromEnvironment`: requiere `ACADEMIA_ACADEMIC_KEYS_JSON` como mapa JSON de IDs a claves base64 de 32 bytes y `ACADEMIA_ACADEMIC_ACTIVE_KEY_ID` (sin claves predeterminadas). En despliegue, estos secretos deben inyectarse desde un gestor de secretos, no en código, Git ni logs.
- Limitación de 4 KiB por texto de nota en UTF-8; sustitución de la misma nota y rechazo de alteraciones.
- **No existen rutas HTTP ni interfaz para escribir o leer notas; no se registra el repositorio en DI pública**. Uso interno en integración de pruebas hasta auditar el diseño de permisos HTTP.

## Datos históricos
Los títulos existentes de actividades, asignaturas y otros campos siguen **sin cifrar**; no se migra ninguno. La migración SQL es aditiva, idempotente y sin lectura de contenido previo. Cualquier migración histórica deberá ser atómica y reversible y disponer de copias de seguridad cifradas antes de eliminar columnas en claro.

## Aceptación y exclusiones
Pruebas en PostgreSQL real de roundtrip cifrado, actualización, ausencia de plaintext, aislamiento de familias, revocación, corrupción y fallo de configuración de secretos. Batería total de CI local.

No se aceptan datos reales de menores, ni envío a IA externa, ni despliegue público. Pendientes retención/exportación, registro de accesos, borrado de backups, custodia real de claves y consentimiento verificable.
