# Auditoría intensiva de la V1 (SPEC-036, issue #59)

Fecha: 2026-12-27. Base: `c8ee477` (merge de la PR #84). Auditor: agente Claude, autor de las correcciones de esta rama. La revisión 2 la hará otro agente.

## Dictamen
**V1 aceptable solo como piloto sintético** (perfiles `Demo N`, cuentas `example.invalid`, tutor offline o Ollama en loopback, demo protegida). Esta auditoría no encontró ningún hallazgo crítico abierto dentro de ese alcance. Hay un control **crítico para datos reales** que sigue pendiente (A-01). Mientras no se complete, la V1 debe seguir inaccesible para datos reales de menores. Este informe **no autoriza** despliegue público ni producción.

## Método y limitaciones
- Revisión estática del código en `backend/src`, `backend/config`, `backend/bin`, `backend/migrations`, `frontend/src`, `scripts/` y `.github/workflows/`. Se contrastó con las auditorías previas (003, 006, 009, 012, 015, 018, 021, 022-F, 023-A y 025) y con las SPEC 026 a 035.
- En el entorno del auditor no hay PHP, PostgreSQL ni dependencias instaladas, y no se pudo ejecutar ni `node --test`. **No se acredita aquí ninguna ejecución de pruebas.** La evidencia válida será `checks` sobre el HEAD de la PR o `bash scripts/verify-local.sh` con commit y salida registrados.
- No incluye pentest de un servicio desplegado, pruebas de carga ni auditoría del árbol transitivo de dependencias contra bases de CVE (requiere red).

## Seguimiento posterior de A-04

La [SPEC-043](../specs/SPEC-043.md) reúne las revisiones retrospectivas de 026–032, 035 y [036](../reviews/036-review-2.md). La [SPEC-044](../specs/SPEC-044.md) añade la revisión de Claude sobre 033, 034 y 037 (autor Codex). El hallazgo original se conserva como fotografía de la auditoría. La documentación no acredita la ejecución de CI. A-04 se cerrará cuando la revisión 2 de SPEC-044 y `checks` estén en verde.

## Modelo de amenazas
| Activo | Amenaza | Control verificado |
| --- | --- | --- |
| Sesión de tutor | Fuerza bruta, fijación de sesión, CSRF | `login_throttling` 5/min. `LoginPayloadGuard` limita la contraseña a 12–72 bytes (bcrypt). Sesión migrada al iniciar. Cookie HttpOnly, SameSite Strict y `secure: auto`. Token CSRF de 64 hex, comparado con `hash_equals` y de un solo uso en toda mutación. |
| Sesión de alumno | Escalada a acciones de tutor, reutilización de código, sesión tras revocación | `StudentSessionBoundary` niega por defecto fuera de `/api/student/*` y una lista cerrada. Código de 80 bits, 15 min y un solo uso; solo se guarda su SHA-256. La cuenta solo por código no admite contraseña (`DbalUserProvider`). Rotación al canjear y borrado de la cuenta al revocar; la sesión cae en el siguiente `refreshUser`. |
| Límites entre familias | IDOR por `familyId`/`studentId` en la URL | Todas las consultas filtran por `(family_id, student_id)` tras comprobar rol `guardian` activo (`DbalExerciseRepository::GUARDIAN` y equivalentes). Mutaciones con `FOR UPDATE` sobre `family` en orden fijo. Claves foráneas compuestas por familia. Cubierto por `DbalTenantIsolationTest` y las pruebas HTTP. |
| Datos académicos | Lectura en claro de notas, respuestas y comentarios | XChaCha20-Poly1305 con AAD `(familia, alumno, campo)` y anillo de claves con identificador. La clave sintética solo existe con `APP_ENV` dev/test y `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`. En otro caso, sin `ACADEMIA_ACADEMIC_KEYS_JSON` falla cerrado. |
| Privacidad (SPEC-032) | Lectura sin rastro, exportación ajena, borrado parcial | `AcademicReadRecorder` registra cada lectura académica y devuelve 503 si no puede registrar. La exportación es solo para tutores de la familia. El borrado exige CSRF y el alias exacto, y se ejecuta en una sola transacción. |
| Tutor IA | Exfiltración a terceros, coste, salida inapropiada | En producción, siempre offline. Ollama solo en dev/test y con IP literal de loopback (`LoopbackEndpoint`). Plazo absoluto ≤ 30 s, tope de bytes, cuota, presupuesto, circuito y lease correlacionado por UUID (022-G). |
| Registros | Fuga de PII en logs | `SafeLogger` descarta mensaje y contexto. Solo emite `academia.log`, `academia.exception` o `academia.http.NNN`. |
| Demo protegida | Exposición pública, datos reales | `demo-guard.php` rechaza un bind público sin puerta, contraseñas débiles o conocidas, claves reales, tutor no offline y datos fuera de `example.invalid` o de `Demo N`. Puerta Basic Auth comparada con `hash_equals`, que no se reenvía a la aplicación. |
| Frontend | XSS, filtrado de secretos | Sin `dangerouslySetInnerHTML`, `innerHTML` ni `eval`. Ni `localStorage` ni `sessionStorage`. Los tokens de invitación nunca van en la URL. |

## Hallazgos corregidos en esta rama
| ID | Riesgo | Hallazgo | Corrección y prueba |
| --- | --- | --- | --- |
| H-01 | Bajo | `PATCH /api/student/activities/{id}` decodificaba el cuerpo sin límite de tamaño, a diferencia del resto de mutaciones. | `MAX_BODY = 1024`, con 415 antes de decodificar y sin consumir el token. `StudentAccessHttpTest::testStudentMutationRejectsOversizedBodyWithoutSideEffects`. |
| H-02 | Bajo | Las respuestas JSON de la API no llevaban cabeceras defensivas: sin `nosniff` y sin protección frente a framing. | `ApiSecurityHeaders` (respuesta principal bajo `/api`, prioridad −128, para cubrir también 401, 404 del límite del alumno y 405). `ApiSecurityHeadersTest`. |
| H-03 | Bajo | La demo protegida servía el HTML sin CSP. | CSP `default-src 'self'` con `object-src 'none'`, `base-uri 'none'`, `form-action 'self'` y `frame-ancestors 'none'`. `demo-recovery-test.sh` sigue probando la demo por HTTP, pero ningún navegador carga la aplicación con esta CSP: comprobarlo a mano en la revisión 2. |

## Hallazgos abiertos, con riesgo y plan
| ID | Riesgo | Hallazgo | Mitigación actual | Plan |
| --- | --- | --- | --- | --- |
| A-01 | **Crítico para datos reales** (no aplica al piloto sintético) | No existen la verificación de identidad adulta, la de patria potestad ni un consentimiento parental documentado (bloqueo previo al lanzamiento de V1.md). | Todas las rutas de alumnos exigen dev/test y el flag sintético. La demo rechaza datos no ficticios. El consentimiento simulado no cuenta como legal (SPEC-017 y SPEC-024). | SPEC propia, con revisión legal y del responsable del producto, antes de cualquier dato real. Hasta entonces, prohibido. |
| A-02 | Medio → **corregido en [SPEC-038](../specs/SPEC-038.md)**, pendiente de `checks` | `backend/.env` versionado define `APP_ENV=dev` y `APP_DEBUG=1`, y `public/index.php` usa `dev` por defecto. Un despliegue que olvide sobrescribirlas expondría trazas de depuración y habilitaría las rutas del piloto si además se activara el flag. | Ahora el valor por defecto es `prod` sin depuración. `prod` con `APP_DEBUG=1`, una bandera del piloto o un `APP_ENV` desconocido no arranca. | Residual: `APP_SECRET` de desarrollo sigue en `.env`; un despliegue real debe definir el suyo. |
| A-03 | Medio → avisos de Symfony y nanoid en [SPEC-046](../specs/SPEC-046.md), pendiente de lock y `checks` | El frontend no tiene lockfile. CI y `verify-local.sh` usan `npm install`, y ningún paso ejecuta `composer audit` ni `npm audit`. | Dependabot semanal. Solo dos dependencias de ejecución (React). | Versionar `package-lock.json`, usar `npm ci` y añadir los pasos de auditoría a `checks.yml` (TL; fuera de los archivos permitidos). |
| A-04 | Medio (proceso) | Para las SPEC 026 a 035, `docs/reviews/` solo contiene la revisión 1. La revisión 2 consta solo como commits «corrige la revisión entre agentes». | El coordinador la ejecuta antes de la PR. No se ha podido comprobar el contenido de las PR (sin red). | El TL enlaza en cada PR la revisión 2 o la registra en `docs/reviews/<id>-review-2.md`, empezando por esta issue. |
| A-05 | Medio (heredado de 022-F y SPEC-034) → **circuito corregido en [SPEC-041](../specs/SPEC-041.md)**, pendiente de `checks` | El circuito del tutor puede quedar bloqueado indefinidamente si falta la señal de resultado. Los registros externos (proxy, servidor web, PHP) siguen sin revisar. | Ahora: un probe sin resultado en 60 s cuenta como fallido; el circuito se reabre 60 s y luego concede otro probe. Un resultado tardío se rechaza. | Residual: revisar los registros externos antes de cualquier despliegue. |
| A-06 | Bajo → **corregido en [SPEC-040](../specs/SPEC-040.md)**, pendiente de `checks` | `POST /api/auth/student-access` no limita los intentos. | Ahora: 5 intentos por minuto y por IP (`symfony/rate-limiter`); el siguiente recibe 429. | Residual: solo por IP; detrás de un proxy requiere `trusted_proxies`. |
| A-07 | Bajo → **corregido en [SPEC-040](../specs/SPEC-040.md)**, pendiente de `checks` | El logout no exige CSRF. | Ahora: `LogoutCsrfGuard` exige el token de sesión que entrega `/api/auth/me`; sin él, 403. | — |
| A-08 | Bajo → **corregido en [SPEC-040](../specs/SPEC-040.md)**, pendiente de `checks` | Las sesiones no tienen caducidad absoluta: dependen de `gc_maxlifetime` de PHP. | Ahora: `SessionLifetimePolicy` impone 8 h (tutor), 2 h (alumno) y 60 min de inactividad; `gc_maxlifetime: 3600`. | — |
| A-09 | Bajo (heredado de SPEC-035) → **corregido en [SPEC-042](../specs/SPEC-042.md)**, pendiente de `checks` | Basic Auth sobre HTTP, y copias de la demo sin cifrar ni rotar. | Ahora: copias `.dump.enc` (AES-256 + HMAC-SHA256) que no se restauran sin su clave, rotación de las N últimas (7 por defecto) y TLS obligatorio fuera de loopback (proxy propio). | Residual: certificado autofirmado (hay que comprobar la huella), todos los clientes comparten la IP 127.0.0.1 tras el proxy y la clave vive junto a `secrets/` salvo que se guarde aparte. |
| A-10 | Bajo | Las acciones de GitHub se referencian por etiqueta (`@v4`), no por SHA. | Token de `checks` de solo lectura. Dependabot de `github-actions`. | Fijarlas por SHA. |
| A-11 | Informativo | Al borrar un alumno se borra también su registro de accesos; la familia conserva solo el evento `erasure`. | Es la decisión de SPEC-032. | Validar la retención con la revisión legal (A-01). |
| A-12 | Bajo (heredado de 022-F) → **corregido en [SPEC-041](../specs/SPEC-041.md)**, pendiente de `checks` | No hay política de retención de los leases del tutor. | Ahora: purga idempotente (`bin/tutor-lease-purge.php`, 30 días por defecto). Los UUID quedan en `tutor_provider_lease_id` y no se reutilizan. | Residual: el registro de UUID no se purga, y la purga no está programada. |

Hallazgos previos ya cerrados: el resultado del probe sin correlación (022-F §1) lo cierra SPEC-022-G. La falta de una prueba multiconexión (§3) la cierra SPEC-022-H. El transporte sin plazo (§2) lo cierra SPEC-031, para loopback.

## Regresión de fases anteriores
- Los cambios son aditivos: una cabecera más en la API, un límite de cuerpo en una ruta y una CSP en la demo. No hay migraciones ni cambios de contrato JSON, permisos o persistencia.
- Ninguna prueba existente compara la lista exacta de cabeceras (búsqueda de `headers->all` y de las cabeceras nuevas en `backend/tests`, sin coincidencias).
- Pendiente de ejecución: la batería completa, incluidos los E2E de escritorio y móvil, `demo-recovery-test.sh` y los smokes adversariales.
