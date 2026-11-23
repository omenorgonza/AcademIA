# SPEC-023-A — Auditoría intensiva de seguridad (hito PR #33)

Fecha: 2026-11-23. Tercera revisión separada de las dos revisiones de código obligatorias. El alcance se restringe al **componente criptográfico aislado**, no al cumplimiento GDPR de un sistema desplegado.

## Modelo de amenazas

1. **Lectura de respaldos o base de datos:** el primitivo permite AEAD autenticado usando llave separada, pero el esquema DB actual guarda ciertos títulos y nombres ficticios en texto claro y **NO se ha integrado el cifrado en la persistencia**. Es un bloqueo crítico para datos académicos reales.
2. **Intercambio entre familias/alumnos/campos:** el AAD liga el ciphertext a UUID de familia + alumno + nombre de campo. Prueba de rechazo de los tres traslados. Debe validarse autorización del actor antes de descifrar, cuando se integre en repositorios.
3. **Manipulación y truncamiento:** XChaCha20-Poly1305 valida autenticidad; decodificación base64 estricta, longitud mínima y excepción sin revelar texto ni clave. Pruebas de modificaciones y formatos corruptos.
4. **Reutilización de nonce:** nonce aleatorio de 192 bits por cifrado, no derivado del registro. El riesgo residual de colisión es despreciable para volúmenes razonables; no usar claves con el mismo propósito en otros sistemas.
5. **Filtración/gestión de llaves:** la implementación requiere llaves externas de 32 bytes y selecciona key ID; no hay lector de secretos, logging, API, variable de entorno por defecto ni derivación de APP_SECRET. Falta gestor de secretos, control de acceso, rotación operativa, restauración y separación de entornos. La documentación exige no registrar llaves.
6. **Rotación y pérdida de llaves:** escritura siempre bajo llave activa, lectura bajo llave indicada si permanece en el llavero. La pérdida de una llave impide leer sus registros; se necesita respaldo protegido, control de cambios y recifrado verificado antes de retirar una versión.
7. **Exposición de metadatos:** longitud aproximada del texto, tipo de campo por su contexto de uso, IDs de llave y correlación externa de registros podrían ser visibles en el almacenamiento. El AEAD no ofrece ocultación de longitud ni anonimización.
8. **Datos de menores / consentimiento:** la implementación no introduce ni desbloquea alumnos reales, y solo trabaja con un string recibido; el flujo de consentimientos reales y verificación de tutores está ausente. Debe quedar prohibida la entrada de datos reales hasta cumplir los hitos legales y técnicos.
9. **Disponibilidad y abuso:** no hay límite de tamaño de entrada en el componente, y no debe exponerse directamente a contenido no confiable sin límites de petición. La aplicación debe gestionar fallos de descifrado sin mostrar secretos en errores; revisar logs de excepciones y respuestas.
10. **Dependencias y despliegue:** usa la extensión PHP `sodium` de biblioteca criptográfica auditada; la suite confirma su presencia en Codespaces. No se ha evaluado entorno de producción ni escaneado todo el árbol transitivo. Ningún servicio remoto nuevo.

## Evidencia
- Tests de seguridad de aislamiento AAD, manipulación, rotación, falla ante llave desconocida y no determinismo: PHPUnit `164 tests / 467 assertions`.
- Batería completa frontend `34 passed`, Playwright `17 passed` y verificador `[8/8] PASSED`.
- Doble revisión: `023-a-review-1.md` y `023-a-review-2.md`.

## Dictamen y bloqueos
**Aprobado para merge de infraestructura pasiva, NO para procesamiento real de menores ni afirmación de cifrado en reposo de AcademIA.**

Bloqueos prioritarios antes de producción: (a) clasificación de datos sensibles y migración cifrada de repositorios, (b) controles de acceso de lectura/escritura, (c) gestión de llaves y rotación/backup, (d) auditoría, retención y borrado/exportación, (e) consentimiento verificable y evaluación legal de protección de datos, (f) procedimientos de recuperación y pruebas de desastre. La próxima PR debe abordar uno de estos puntos con tests y controles propios.
