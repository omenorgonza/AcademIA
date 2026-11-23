# SPEC-023-A — Revisión 1

Fecha: 2026-11-23. Diseño de infraestructura pasiva revisado:
- AEAD XChaCha20-Poly1305 (libsodium), nonce de 24 bytes y clave de 32 bytes; formato versionado y key ID validado.
- AAD con contexto canónico familia/alumno/campo, evita intercambio de ciphertext entre ámbitos.
- Claves recibidas externamente, sin acceso a APP_SECRET, logs, env por defecto o secretos hardcoded en producción. Fixtures con clave estática **solo** en tests.
- Decrypt fail-closed sin plaintext o entrada en mensajes de excepción; las operaciones no cambian BD ni endpoints.
- Añadidas pruebas de corrupción, rotación y segregación por contexto.
- Se requiere verificación local completa y segunda revisión. No integrar ni declarar cifrado activo hasta entonces.
