# PR #6 — Auditoría intensiva de hito

## Alcance
Revisión adicional a los dos code reviews: exposición de puertos Codespaces, disponibilidad del servicio, riesgo de acceso externo, regresión de seguridad y separación frontend/backend.

## Hallazgos
- **Resuelto:** frontend Vite ligado a 127.0.0.1 por defecto; ahora escucha en 0.0.0.0:5173 con puerto fijo y CI HTTP.
- **Control de seguridad:** 0.0.0.0 expone el servicio *dentro del contenedor*, pero Codespaces debe mantener visibilidad **Private** para los puertos reenviados. Este ajuste no sustituye autenticación.
- **No resuelto, requiere diagnóstico:** un error HTTP 500 en localhost no se explica por el bind de Vite; requiere determinar puerto/ruta/servidor y consultar stderr/logs locales. No mezclarlo con el timeout del preview remoto.
- **Integridad:** no se modificaron rutas de datos académicos, dominio, migraciones ni roles. Las pruebas PostgreSQL existentes siguen ejecutándose en CI.
- **Suministro:** los rangos de dependencias siguen sin lockfiles en esta fase; controlar reproducibilidad y auditoría de dependencias antes de producción.
- **Privacidad:** solo demo con datos ficticios; mantener accesos privados y no cargar datos de menores.

## Resultado
Apto para integrar esta corrección limitada de conectividad. No certifica el funcionamiento del Codespace concreto ni resuelve un 500 sin logs. No autoriza despliegue público.
