# SPEC-031 — Revisión 1 (agente desarrollador)

## Alcance revisado
- `backend/src/Infrastructure/Tutoring/`: `LoopbackEndpoint`, `LocalHttpTransport`, `LocalHttpFailure`, `LocalHttpTimeout`, `SocketLocalHttpTransport`, `OllamaTutorProvider`, `TutorProviderSelector`.
- `backend/config/services.yaml`: `TutorProvider` pasa de alias offline a fábrica `TutorProviderSelector::select` (offline por defecto).
- `backend/tests/Infrastructure/Tutoring/`: `OllamaTutorProviderTest`, `OllamaTutorProviderDbalGatesTest`, `TutorProviderSelectorTest` y dobles `FakeLocalHttp`, `FakeCircuit`, `FakeLeases`, `FakeProbes`.
- `docs/specs/SPEC-031.md`, `docs/development/local-tutor-ollama.md`.

## Criterios de aceptación
| Criterio | Evidencia en pruebas |
|---|---|
| Respuesta válida | `testValidLocalResponseIsReturnedAndReportsSuccess` |
| Inválida ⇒ offline | `testInvalidResponsesFallBackToOfflineAndCountAsFailures` (11 casos, dos con `remote_*`) |
| Tiempo agotado ⇒ circuito abierto | `testTimeoutsOpenTheCircuitAndStopFurtherCalls` y `OllamaTutorProviderDbalGatesTest` (circuito PostgreSQL real) |
| URL no local rechazada | `testRejectsNonLocalUrls` (12 URL) y `TutorProviderSelectorTest` |
| Sin red en CI | Todas las pruebas usan `FakeLocalHttp`; ningún test instancia `SocketLocalHttpTransport` ni abre sockets. |

## Hallazgos y correcciones durante la revisión
1. **Dobles dentro del archivo de prueba**: los movidos a archivos PSR-4 propios para reutilizarlos en la prueba de PostgreSQL y evitar varias clases por archivo.
2. **Ternario con métodos `void`** en `feedback()`: cambiado a `if/else` por claridad.
3. **Limpieza con `DELETE` en la prueba DB**: sustituida por un `markTestSkipped` si ya hay estado para `ollama-local`, para no arriesgar una violación de FK; todo ocurre dentro de una transacción con `rollBack`.
4. **Colisiones con `TestCase`**: los auxiliares se llaman `localProvider`, `ollamaBody`, `gatedProvider` y `selector`; ninguno existe en `PHPUnit\Framework\TestCase`.
5. **Modelos de Ollama Cloud** (bloqueante de la revisión externa): `gpt-oss:120b-cloud` y similares pasaban la expresión regular y Ollama habría reenviado el *prompt* a su nube. Ahora el constructor rechaza cualquier nombre con `cloud` y se descarta la respuesta con `remote_model`/`remote_host`. Pruebas: `testRejectsUnsafeModelNamesAndOutOfVocabularyInput`, `testInvalidResponsesFallBackToOfflineAndCountAsFailures` y `TutorProviderSelectorTest`.

## Seguridad y privacidad de menores
- El *prompt* solo contiene el tema y el nivel del vocabulario cerrado; no hay nombres, texto libre ni identificadores de familia o alumno.
- Solo IP literales de loopback; `localhost` se rechaza para que no dependa de DNS ni de `/etc/hosts`. Sin HTTPS, redirecciones ni modelos *cloud* de Ollama, así que no hay salida a terceros.
- Plazo absoluto (8 s) y respuesta máx. 64 KiB; se rechazan cuerpos `chunked` y estados distintos de 200.
- Doble validación de salida: el adaptador (que usa offline como reserva) y `TutorService` (que sigue lanzando excepción si algo se cuela).
- Interruptor desactivado por defecto; en producción siempre offline (`testProductionNeverUsesTheLocalModel`).
- Los mensajes de excepción no incluyen ni el *prompt* ni la respuesta.

## Comprobaciones ejecutadas
- **No he podido ejecutar PHP ni PHPUnit**: este entorno no tiene `php` ni `vendor/`. No afirmo que las pruebas pasen. La evidencia válida será `checks` sobre el HEAD de la PR o `bash scripts/verify-local.sh`.
- Revisión manual: sintaxis PHP 8.4, `declare(strict_types=1)`, *namespaces* PSR-4, autowiring de `TutorProviderSelector` (todas sus dependencias son servicios o alias ya registrados).
- El diff solo toca archivos permitidos por la issue #54.

## Riesgos residuales
- `SocketLocalHttpTransport` no tiene prueba automática contra un servidor real; validarlo a mano con Ollama local (ver la guía de desarrollo).
- No se reservan `TutorBudget`/`TutorUsageLedger`: no hay coste por petición; la cuota diaria sigue vigente.
- Sigue faltando moderación de salida y revisión humana (SPEC-021/022) antes de cualquier dato real.
- `ExerciseProvider` sigue offline (fuera de alcance).

## Pendiente
Revisión 2 por un agente distinto, sobre el diff completo y con la batería entera de pruebas.
