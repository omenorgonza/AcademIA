# SPEC-023-B — Revisión 1

- Diseño incremental sin backfill de columnas en claro: tabla nueva con FKs por familia/actividad y referencialidad del alumno. Sin afectar endpoints actuales.
- Autorización de guardian activo y estudiante sintético explícito antes del cifrado o descifrado; SQL parametrizado y límite UTF-8 4 KiB.
- El ciphertext liga familia/alumno/campo y requiere clave externa; sin uso de APP_SECRET ni secretos por defecto; el proveedor de claves falla cerrado.
- No existe interfaz ni endpoint nuevo. Ninguna credencial de menores ni respuesta de usuario real en pruebas.
- Riesgos identificados: mantenimiento de títulos previos en claro, revocación concurrente de lecturas, administración de llaves/retención/borrado fuera de alcance. Se ha programado validación de regresión completa; revisión 2 pendiente.
