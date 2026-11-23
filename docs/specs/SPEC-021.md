# SPEC-021 — Tutor educativo: contrato reemplazable y piloto local seguro

## Objetivo
Validar el circuito de sugerencias pedagógicas sin exponer datos reales ni conectar servicios de IA.

## Alcance
- Puerto `TutorProvider` intercambiable, caso de uso `TutorService` y adaptador `OfflineDemoTutorProvider`. El proveedor actual **no es un LLM**: entrega textos fijos revisables, sin red ni costes de tokens.
- POST `/api/families/{familyId}/tutor/explain` con sesión de guardian activo, CSRF de un solo uso, JSON estricto `{"topic":"fractions|equations|reading","level":"primary|secondary"}`.
- Respuesta `{"answer":{"explanation":"...","exercise":"...","hint":"...","model":"offline-demo-v1"}}`.
- Solo dev/test con `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`. No nombres, texto libre, mensajes del alumno ni identificadores de menor; no se persiste conversación.
- Siempre `private, no-store`. 403 sin CSRF, 400 JSON inválido, 404 ajeno/no demo. Límite pequeño de payload.
- Capacidad de edición y publicación pedagógica reservada al tutor humano; los ejemplos son orientativos.

## Puerta de proveedor real
No habilitar llamadas LLM externas hasta contar con revisión específica de privacidad y menores, decisión del responsable sobre proveedores y región de tratamiento, anonimización demostrable, cuotas persistentes por cuenta, presupuesto máximo, timeouts, circuit breaker, auditoría sin contenido sensible, salida moderada y políticas de retención. El puerto no implica que esos controles estén implementados.

## Aceptación
Unit tests del puerto, entrada estricta, autorización y salida. Compilación/CI y regresión. Dos reviews obligatorias y auditoría intensiva #21 antes de PR. Sin afirmar que el adaptador está conectado a IA generativa.
