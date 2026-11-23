# SPEC-024 — Demo integrada privada de AcademIA con datos sintéticos

## Problema
La vista React ilustrativa ya se puede abrir, pero las funcionalidades autenticadas requieren iniciar backend, base de datos y una cuenta de tutor ficticio. Las instrucciones antiguas necesitan procedimientos manuales y pueden conectarse por error a una base de datos preexistente.

## Objetivo / criterios de aceptación
- Un único comando `bash scripts/preview-integrated.sh` levanta PostgreSQL **desechable** en loopback con contraseña aleatoria, aplica migraciones, carga cuentas **exclusivamente ficticias**, inicia Symfony en 127.0.0.1:8000 y React en 0.0.0.0:5173 (Codespace **Private**).
- React puede solicitar una sesión de tutor de prueba y consultar **solo** las familias a las que su cuenta de test pertenece.
- El modo `--check` verifica realmente el flujo React/Vite → API Symfony → PostgreSQL y se desconecta borrando todo al finalizar, sin dejar datos persistentes.
- No se usan DB_URL/Compose externos, no se utilizan datos de menores, no se activa IA remota ni se provisionan credenciales reales. El proveedor de tutor sigue siendo `OfflineDemoTutorProvider`.
- Si los puertos 5173/8000 están ocupados, falla de forma explícita en lugar de secuestrar otros procesos. Si falla la inicialización de cualquier servidor, se cancela y limpia.
- Una guía simple describe el inicio, la URL en Codespaces, la cuenta ficticia, los límites de privacidad y cómo detener la demo.
- El backlog registra tres ideas futuras: ESO 1.º–4.º, IA guiada para menores, juegos de destrezas y conocimientos, con vínculo opcional a Kudos Rewards.

## Fuera de alcance
- Deploy público, secretos/HTTPS productivos, cuentas reales, migración de datos de menores, consentimiento legal y proveedor remoto de IA.
- Integrar datos reales de notas y alumnado: fuera del piloto.

## Pruebas
- `scripts/preview-integrated.sh --check`: end-to-end de arranque y login + lectura de familias.
- `scripts/verify-local.sh --local-postgres`: suite completa backend, frontend y E2E existentes.
- Dos code reviews antes de abrir PR, evidencia escrita de exit codes y regresiones.
