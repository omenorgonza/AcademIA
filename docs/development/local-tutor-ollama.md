# Tutor con un modelo local (Ollama) — SPEC-031

Solo para desarrollo con perfiles sintéticos (`Demo N`, cuentas `example.invalid`). En producción el tutor siempre usa el proveedor offline.

## Preparar Ollama
```bash
ollama pull llama3.2          # o el modelo que prefieras
ollama serve                  # escucha en 127.0.0.1:11434
```
No expongas Ollama en otras interfaces (`OLLAMA_HOST=0.0.0.0`): AcademIA solo acepta `127.0.0.1` o `[::1]`.
No uses modelos *cloud* (`gpt-oss:120b-cloud`, `…:cloud`): Ollama reenviaría el *prompt* a su nube. AcademIA rechaza cualquier nombre con `cloud` y descarta respuestas con `remote_model`/`remote_host`.

## Activarlo en AcademIA
```bash
export APP_ENV=dev
export ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes
export ACADEMIA_TUTOR_PROVIDER=ollama-local
export ACADEMIA_OLLAMA_URL=http://127.0.0.1:11434   # opcional
export ACADEMIA_OLLAMA_MODEL=llama3.2               # opcional
```
Sin `ACADEMIA_TUTOR_PROVIDER`, o con `offline`, se usa `OfflineDemoTutorProvider`.

## Qué esperar
- La respuesta del tutor indica `model: "ollama-llama3.2"` si contestó el modelo local y `offline-demo-v1` si se usó la reserva.
- Respuesta inválida, error de conexión o más de 8 s ⇒ respuesta offline. Tres fallos seguidos abren el *circuit breaker* 60 s.
- Tras el enfriamiento, una sola petición de prueba (*probe*). Si no llega su resultado en 60 s, cuenta como fallo y el circuito vuelve a abrirse 60 s más ([SPEC-041](../specs/SPEC-041.md)).
- Retención de *leases*: `php bin/tutor-lease-purge.php [días, 30 por defecto]` borra los antiguos. Es idempotente y sus UUID no se reutilizan.
- Desde contenedores (Compose/Codespaces), `127.0.0.1` es el propio contenedor: Ollama tiene que correr en el mismo contenedor o en la red del host (`network_mode: host`).
