# SPEC-021 — Revisión 1: contrato, código y alcance

Fecha: 2026-11-23.

## Archivos revisados
Puerto TutorProvider; implementación OfflineDemoTutorProvider; caso de uso TutorService; controllers TutorController y TutorCsrfController; configuración DI/rutas, cliente, panel y tests.

## Hallazgos y decisiones
- El proveedor local es un adaptador **sin modelo de IA, sin HTTP externo, sin credenciales** y con 6 variantes estáticas por tema/nivel. Se describe como simulador, no como tutor IA generativa funcional.
- Entrada cerrada: solo topic/level, enums definidos, sin texto libre ni datos identificativos de menores. La capa de aplicación rechaza campos extra.
- Autoriza guardian activo y familia por la misma frontera de ActivityService y DbalActivityRepository. Entorno dev/test + bandera de demo. La API del cliente nunca define actor ni roles.
- POST con CSRF de sesión consumible y respuesta no cacheable, límite 200 bytes. Sin conversación persistida.
- No se introduce infraestructura de proveedores externos, coste o latencia; controles de costes de uso remoto **no aplican aún**, pero bloquean su activación futura.
- Corregido riesgo de presentación obsoleta al cambiar de familia: remount del panel mediante key familiar.

## Verificación
Pruebas PHPUnit para contrato, entrada estricta, autorización y salida; tests Node para credenciales/CSRF; pendiente constancia definitiva de CI antes de declarar la fase superada. No se abren PR antes de una segunda revisión y auditoría intensiva.
