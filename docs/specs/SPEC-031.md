# SPEC-031 — Proveedor del tutor con un modelo local (Ollama), sin red externa

## Objetivo
Desacoplar el tutor de proveedores (V1) y explorar el uso local/aislado (FUTURE-MODULES): un adaptador `TutorProvider` que pide explicación, ejercicio y pista a un Ollama en la propia máquina. Ningún dato sale a terceros y se conservan las puertas de SPEC-021/022.

## Diseño
- `Infrastructure\Tutoring\OllamaTutorProvider` implementa `Tutoring\TutorProvider`. `TutorService` no cambia: sigue validando entrada cerrada, familia, cuota diaria y la envoltura de salida.
- `LoopbackEndpoint`: solo `http://127.0.0.1[:puerto][/]` o `http://[::1][:puerto][/]` (puerto por defecto 11434). Se rechazan `localhost`, otras IP, HTTPS, credenciales, rutas, consultas y saltos de línea: **URL no local ⇒ `InvalidArgumentException`** al construir.
- `LocalHttpTransport` (puerto) y `SocketLocalHttpTransport` (adaptador): HTTP/1.0 por socket TCP al endpoint de loopback, **plazo absoluto** compartido por conexión, escritura y lectura (8 s por defecto, máx. 30 s), respuesta máx. 64 KiB, solo estado 200 y sin `Transfer-Encoding`. No usa `file_get_contents` ni sigue redirecciones.
- Petición `POST /api/generate` con `stream:false`, `format:"json"`, `temperature 0.2`, `num_predict 400`. El *prompt* se construye solo con el vocabulario cerrado (tema y nivel traducidos); nunca nombres, texto libre ni identificadores.
- Respuesta válida: `done === true` y `response` es un objeto JSON con exactamente `explanation`, `exercise`, `hint`; cada texto UTF-8, no vacío, ≤ 1000 caracteres y sin caracteres de control. Si la respuesta trae `remote_model` o `remote_host` (modelo servido en remoto) se descarta. El modelo se etiqueta `ollama-<modelo>` (`:` → `-`).

## Puertas SPEC-022 en el adaptador
1. `TutorCircuitBreaker::canAttempt('ollama-local')`; si está abierto ⇒ respuesta offline sin tocar la red.
2. `TutorProviderLease::acquire` con UUID v4 nuevo (máx. 2 concurrentes; 1 en semiabierto); si se deniega ⇒ offline.
3. Resultado: primero `TutorProviderProbeOutcome::resolve` con el lease exacto (sonda semiabierta); si no era sonda, `reportSuccess`/`reportFailure`.
4. `release` del lease siempre (`finally`).
- **Respuesta inválida** o error de conexión ⇒ se usa `OfflineDemoTutorProvider` y cuenta como fallo.
- **Tiempo agotado** ⇒ fallo; tres seguidos **abren el circuit breaker** (60 s) y las siguientes peticiones no llegan al modelo.
- Presupuesto en tokens/céntimos (`TutorBudget`, `TutorUsageLedger`): no se reserva; un modelo local no tiene coste por petición y la cuota diaria de 20 consultas sigue limitando el uso. Pendiente si se mide consumo de CPU/GPU.

## Interruptor de despliegue
`TutorProviderSelector` (fábrica de `TutorProvider` en `services.yaml`):
- Por defecto, offline. Solo con `ACADEMIA_TUTOR_PROVIDER=ollama-local` **y** `APP_ENV` `dev`/`test` se usa Ollama. En producción siempre offline (prueba negativa incluida).
- `ACADEMIA_OLLAMA_URL` (por defecto `http://127.0.0.1:11434`) y `ACADEMIA_OLLAMA_MODEL` (por defecto `llama3.2`; `[a-z0-9][a-z0-9._:-]{0,48}`). Se rechaza cualquier nombre que contenga `cloud` (p. ej. `gpt-oss:120b-cloud`): Ollama reenviaría el *prompt* a su nube aunque el socket sea de loopback.
- Un valor desconocido del interruptor falla cerrado con excepción.
- La ruta del tutor sigue exigiendo `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes` (SPEC-021).

## Pruebas (sin red en CI)
- `OllamaTutorProviderTest` con doble HTTP: respuesta válida; once respuestas inválidas (dos con campos `remote_*`) ⇒ offline; tiempo agotado ×3 ⇒ circuito abierto y sin más llamadas; fallo de conexión; lease denegado; sonda semiabierta resuelta con su lease; URL no local rechazada; modelo inseguro o *cloud* y tema fuera de vocabulario.
- `OllamaTutorProviderDbalGatesTest` (PostgreSQL): circuito, lease y sonda reales; tres tiempos agotados abren el circuito persistente y, tras el enfriamiento, una respuesta válida lo cierra.
- `TutorProviderSelectorTest`: valor por defecto, producción, valores por defecto en dev/test, URL remota, modelo *cloud* y proveedor desconocido.

## Fuera de alcance
`ExerciseProvider` (SPEC-029) sigue offline. Moderación de salida, revisión humana, auditoría y evaluación de privacidad de SPEC-021 siguen siendo requisitos antes de datos reales. `SocketLocalHttpTransport` no tiene prueba automática contra un servidor real (requeriría Ollama o un servidor de sockets en CI).
