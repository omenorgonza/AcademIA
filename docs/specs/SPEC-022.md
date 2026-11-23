# SPEC-022 — Seguridad de límites del tutor y puertas para IA remota

## Entrega incremental
- Validar estrictamente la envoltura del proveedor educativo: únicamente `explanation`, `exercise`, `hint`, `model` y en orden conocido. Rechazar campos inesperados.
- Rechazar textos vacíos, demasiado largos o con caracteres de control; limitar identificadores de modelo a una sintaxis segura.
- Añadir pruebas unitarias de regresión para las respuestas malformadas.
- Mantener exclusivamente `OfflineDemoTutorProvider`; ninguna llamada externa, ningún secreto ni datos reales de menores.

## Cuota diaria incorporada en el piloto sintético
- Nueva tabla `tutor_daily_usage`, con clave (familia, tutor, fecha PostgreSQL); sin perfiles de menores, texto ni respuestas.
- `DbalTutorQuota` comprueba usuario activo y rol guardian en la familia, y reserva hasta 20 consultas al día con `INSERT .. ON CONFLICT .. DO UPDATE` atómico.
- `TutorService` invoca la cuota tras comprobar pertenencia familiar y antes de ejecutar el proveedor; ante agotamiento responde 429. Los intentos denegados no invocan el proveedor.
- Esta cuota limita **peticiones de demostración**, no tokens, tiempo de proceso ni euros. Reinicio diario según zona horaria de la BD.
- Conservación: antes de despliegue real añadir limpieza automatizada de contadores caducados (propuesta: 35 días) y monitorización sin datos personales de menores.
- Pruebas DB de límite, independencia entre familias/tutores y revocación.

## Requisitos bloqueantes para un futuro LLM
- La cuota persistente para solicitudes existe; aún faltan cuotas por tokens y controles por modelo, coste real y operaciones fallidas.
- Presupuesto máximo configurable y contador de costes con reservas para evitar carreras.
- Timeout absoluto, circuit breaker y límites de concurrencia.
- Moderación de entrada/salida, revisión humana y registro de auditoría sin mensajes ni PII.
- Evaluación documentada de privacidad, base jurídica, ubicación/retención del proveedor y tratamiento de datos de menores.
- Pruebas E2E dedicadas al flujo del tutor y a los rechazos de cuota.
- Interruptor de despliegue deshabilitado por defecto, incluidas pruebas negativas en producción.

## Criterios de aceptación de este incremento
- CI backend/frontend/E2E en verde en GitHub Actions tras la implementación.
- No se habilita IA real ni alumnado real.
- PR revisable; no declarar SPEC-022 completa hasta implementar los controles persistentes y pruebas dedicadas.
