# SPEC-022 — Seguridad de límites del tutor y puertas para IA remota

## Entrega incremental
- Validar estrictamente la envoltura del proveedor educativo: únicamente `explanation`, `exercise`, `hint`, `model` y en orden conocido. Rechazar campos inesperados.
- Rechazar textos vacíos, demasiado largos o con caracteres de control; limitar identificadores de modelo a una sintaxis segura.
- Añadir pruebas unitarias de regresión para las respuestas malformadas.
- Mantener exclusivamente `OfflineDemoTutorProvider`; ninguna llamada externa, ningún secreto ni datos reales de menores.

## Requisitos bloqueantes para un futuro LLM
- Cuotas persistentes atómicas por familia/cuenta y por periodo, con rechazo antes de invocar el proveedor.
- Presupuesto máximo configurable y contador de costes con reservas para evitar carreras.
- Timeout absoluto, circuit breaker y límites de concurrencia.
- Moderación de entrada/salida, revisión humana y registro de auditoría sin mensajes ni PII.
- Evaluación documentada de privacidad, base jurídica, ubicación/retención del proveedor y tratamiento de datos de menores.
- Pruebas E2E dedicadas al flujo del tutor y a los rechazos de cuota.
- Interruptor de despliegue deshabilitado por defecto, incluidas pruebas negativas en producción.

## Criterios de aceptación de este incremento
- CI backend/frontend/E2E en verde en GitHub Actions.
- No se habilita IA real ni alumnado real.
- PR revisable; no declarar SPEC-022 completa hasta implementar los controles persistentes y pruebas dedicadas.
