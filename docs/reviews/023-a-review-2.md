# SPEC-023-A — Revisión 2: integración y regresión completa

Fecha: 2026-11-23. Commit de implementación verificado: `67088db689803fed099ea6a406451d77b58ef11f`.

## Comprobación de integración
- Se incorpora un puerto y una implementación criptográfica independiente en `src/Privacy/`; **no está cableada a un endpoint, repositorio o servicio externo**, ni altera contratos HTTP, datos existentes, migraciones o dependencias.
- Se verifica formato versionado `ac1:keyId:base64(nonce+AEAD)`; longitud fija de claves, IDs y contexto; nonce aleatorio; comparación autenticada de contenido y AAD delegado a libsodium.
- El contexto incluye familia, alumno y campo, con UUID canónicos, impidiendo descifrar el texto de una familia o alumno distinto.
- Errores de integridad, formato y clave ausente no retornan información académica ni intentan fallback a texto claro.
- Las claves concretas se aportan explícitamente; las usadas por el test son públicas y ficticias, **nunca** válidas para producción.
- Validación de PHP y diff del commit sin errores.

## Evidencia de ejecución
Codespace `/workspaces/AcademIA`, PostgreSQL temporal. Ejecutada batería íntegra sobre el mismo árbol de código antes del commit:

```bash
unset DATABASE_URL COMPOSE_PROJECT_NAME
XDEBUG_MODE=off bash scripts/verify-local.sh --local-postgres
```

Resultados registrados en el log:
- `OK (164 tests, 467 assertions)` — PHPUnit.
- `# pass 34`, `# fail 0` — frontend.
- `17 passed (33.0s)` — Playwright.
- `[8/8] All verification steps PASSED. The disposable database will now be deleted.`

## Limitaciones
- **Ningún dato de la base está cifrado todavía**, dado que no existe integración a persistencia, provisión de llaves, ni migración de contenido.
- Falta definir qué campos son sensibles, cómo se autorizan las lecturas y cómo se hace retención/borrado seguro. No permite uso real con menores.
- No se realiza pentest, prueba de integración con gestor de secretos ni validación de restauración de backups cifrados.

**Dictamen:** revisión 2 completada, batería completa superada. Apto para integrar el primitivo aislado, **no para activar un procesamiento de datos personales**.
