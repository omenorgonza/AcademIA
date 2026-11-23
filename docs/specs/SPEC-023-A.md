# SPEC-023-A — Núcleo criptográfico para campos académicos (infraestructura pasiva)

## Contexto
Los títulos de actividades y nombres de asignaturas ficticias se guardan hoy en claro. **No existe autorización para introducir datos reales de menores**. Antes de habilitar perfiles reales es necesario proteger respuestas, calificaciones, progreso y otros textos identificativos con un esquema cifrado y auditar el acceso y ciclo de vida completo.

## Alcance de este incremento
- Crear un puerto separado de dominio `AcademicFieldCipher` para cifrado reversible de información académica (que debe poder leerse por tutores autorizados).
- Implementación `SodiumAcademicFieldCipher`: libsodium XChaCha20-Poly1305 AEAD con nonce aleatorio único de 24 bytes por operación, autenticación de contexto por familia + alumno + campo, y formato versionado `ac1:<keyId>:<base64>`.
- Llaves independientes de 32 bytes provistas como base64 por un gestor de secretos externo. **No derivarlas de APP_SECRET, contraseñas ni de datos de alumnos; no almacenar llaves en BD, repositorio, logs ni parámetros de consulta.** La clase exige un llavero explícito y nunca hace fallback a texto plano.
- Identificador de llave permite descifrar con la anterior tras rotación; cifrar siempre con la activa. Para retirar una llave habrá que volver a cifrar todo lo que dependa de ella y verificar la migración.
- Errores de autenticación, llaves ausentes, valores inválidos o contexto incorrecto fallan cerrados con error sin contenido académico.
- Pruebas de ida/vuelta, aleatoriedad, sustitución entre familias/alumnos/campos, corrupción, formato y rotación.

## Excluido expresamente
- **No se cambia el esquema DB ni se empieza a cifrar persistencia aún.** Faltan diseño de despliegue de llaves, migración de campos existentes, índice de búsqueda, control de acceso, gestión de backups, borrado/retención y auditoría legal.
- La clave/descifrado debe quedar detrás del repositorio con comprobación de permisos antes de solicitar el texto; no aceptar el contexto de familia del usuario sin comprobar autorización.
- No se habilitan alumnos reales ni IA externa. No se cifran contraseñas: estas se almacenan con hash unidireccional.

## Próximo incremento
- Definir modelo de campos protegidos, clasificación de datos, migración segura (sin pérdida/retroceso accidental), retención/exportación/borrado, controles de acceso y custodia de secretos. Auditoría legal y técnica independiente antes de despliegue público.
