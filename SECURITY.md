# Seguridad de AcademIA

Piloto privado con perfiles ficticios y cuentas en `example.invalid`. El consentimiento simulado no autoriza el uso de datos reales de menores ([SPEC-017](docs/specs/SPEC-017.md), [SPEC-024](docs/specs/SPEC-024.md)).

## Controles y alcance

| Control | Especificación |
| --- | --- |
| Hash de credenciales, límite de intentos de acceso y cookie de sesión HttpOnly y SameSite Strict | [SPEC-004](docs/specs/SPEC-004.md), [SPEC-009](docs/specs/SPEC-009.md) |
| Autenticación por defecto en la API y autorización por familia y recurso | [SPEC-009](docs/specs/SPEC-009.md), [SPEC-010](docs/specs/SPEC-010.md) |
| Alta de familias por tutor verificado e invitaciones entre tutores | [SPEC-014](docs/specs/SPEC-014.md), [SPEC-016](docs/specs/SPEC-016.md) |
| Sesión restringida del alumno ficticio y protección CSRF de sus operaciones | [SPEC-028](docs/specs/SPEC-028.md) |
| Cifrado de notas académicas y comentarios de revisión | [SPEC-023-A](docs/specs/SPEC-023-A.md), [SPEC-023-B](docs/specs/SPEC-023-B.md), [SPEC-027](docs/specs/SPEC-027.md), [SPEC-030](docs/specs/SPEC-030.md) |
| Límites del tutor y proveedor local opcional | [SPEC-022](docs/specs/SPEC-022.md), [SPEC-031](docs/specs/SPEC-031.md) |
| Respuesta pública mínima de salud y filtrado del servicio de logs | [SPEC-034](docs/specs/SPEC-034.md) |

## Diagnóstico e incidentes

1. Comprueba `GET /api/health` sin credenciales. Espera HTTP 200 y `{"status":"ok","service":"academia-api"}`. Solo confirma que la aplicación responde. PostgreSQL y el proveedor del tutor pueden seguir caídos.
2. Agrupa los registros por hora, nivel y evento. `academia.http.4xx` y `academia.http.5xx` conservan el código exacto de la excepción HTTP, por ejemplo `academia.http.403`. Revisa permisos ante un aumento de 403. Para `academia.exception`, reproduce el fallo en privado con datos sintéticos. `academia.log` agrupa los demás mensajes. Los filtros del destino pueden omitir niveles.
3. Ante una posible exposición, restringe el acceso a los registros y avisa al responsable por un canal privado. Comunica versión, intervalo, evento y pasos sintéticos. Evita adjuntar trazas, cabeceras, cuerpos, capturas o identificadores a incidencias públicas.

El filtro cubre el servicio Symfony `logger`. Revisa por separado los registros del proxy, servidor web, PHP y herramientas de depuración antes de desplegar. Desactiva el modo debug y evita registrar URL completas, cookies y cuerpos en esas capas ([SPEC-034](docs/specs/SPEC-034.md)).
