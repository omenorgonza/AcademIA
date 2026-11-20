# SPEC-012 — Auditoría intensiva de seguridad (PR #12)

## Modelo de amenazas
Actores: cliente no autenticado; usuario autenticado sin familia; alumno que fuerza el rol de tutor; tutor de otra familia; cuenta con membresía revocada; atacante con acceso a URLs de Codespaces; actor que intenta reutilizar respuestas cacheadas.

Activos: sesiones, identidad autenticada, pertenencia familiar, roles escolares y futuras calificaciones o materiales de menores.

## Límite de confianza y controles
1. **Navegador -> Symfony**: API de solo lectura protegida por el firewall ROLE_USER. La identidad deriva de la sesión, nunca de `actorId`, `role` ni `familyId` del cliente. No se aceptan parámetros para seleccionar otra identidad.
2. **Symfony -> DBAL/PostgreSQL**: consulta parametrizada filtra `m.user_id = :actor`, `m.is_active = TRUE`, `u.is_active = TRUE`. No se cargan filas de otros usuarios ni membresías revocadas.
3. **API -> navegador**: solo se devuelven `familyId` y rol verificado; no nombres, correo, identificadores de alumnos ni calificaciones. Respuesta con `Cache-Control: private, no-store`.
4. **React -> API**: consulta same-origin con `cache: no-store`; validación estricta de UUID y roles. No se considera válido ningún rol de demostración para la autorización.
5. **Integración real**: smoke HTTP con PostgreSQL verifica 401 anónimo, tutor, alumno, intento de suplantar roles mediante query string, negación de otra familia y membresía revocada.

## Hallazgos y mitigaciones
- **Alto — escalada mediante rol suministrado por el navegador:** mitigado, porque la API ignora ese parámetro; test adversarial documentado.
- **Alto — pérdida de autorización por membresía revocada:** mitigado, porque cada consulta comprueba la condición activa en BD; test de revocación.
- **Medio — filtración de datos por cache:** mitigado para el endpoint nuevo con private/no-store y fetch no-store.
- **Medio — referencias de familia como capacidades:** la UI muestra un UUID, pero no concede acceso a recursos; cada recurso requiere su autorización individual existente.
- **Alto — seguridad de despliegue pendiente:** consentimiento de responsables legales, creación verificada de cuentas, protección CSRF de mutaciones, recuperación de credenciales, HTTPS forzado, cookies Secure, políticas de auditoría y borrado, y rate-limiting distribuido siguen siendo bloqueantes del lanzamiento público.
- **Medio — scripts de prueba con fixtures destructivos:** los smoke existentes deben ejecutarse exclusivamente en CI contra una base de datos efímera y aislada; incorporar futuras validaciones adicionales de entorno antes de admitir ejecución fuera de CI. Nunca apuntar a BD con datos reales.

## Regresión y evidencia
- Pipeline con PHP 8.4, PostgreSQL 17, TypeScript/React: integración DB, PHPUnit, cliente Node y smoke HTTP de familias, login y Vite.
- Revisiones independientes en `012-review-1.md` y `012-review-2.md`.
- No se introducen escrituras ni datos reales de menores.

## Decisión
**Apto exclusivamente para integrar como prototipo de desarrollo**, condicionado a CI final verde. **NO apto** para cuentas de menores reales ni exposición pública.
