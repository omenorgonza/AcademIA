# PR #17 — Revisión 2: regresiones, autorización, privacidad y consistencia

Fecha 2026-11-22. Segunda lectura del diff completo tras corregir el patrón de ruta DELETE y el fixture de SQL de revocación.

## Regresiones funcionales
- Se mantienen login/logout, persistencia de sesión, creación de familias, invitaciones guardian, cuotas, revocación y aislamiento entre familias. No se cambian sus endpoints ni modelos de autorización.
- Migración nueva `demo_student_registration` referencia `student_profile` y `family` por claves foráneas; no convierte las filas antiguas en perfiles de demo.
- La API de alumnos ficticios se niega por defecto y exige simultáneamente APP_ENV=dev/test y una bandera explícita. Cuenta alumno u otro guardián ajeno no puede listar, crear ni borrar.
- La interfaz solo solicita un número ficticio y confirmación de que no se almacenan datos reales. La autorización no depende del rol seleccionado en React.
- La confirmación `acknowledged` no se presenta ni se guarda como consentimiento parental verificado; el roadmap mantiene un bloqueo específico para cuentas reales de menores.

## Segunda revisión de seguridad y adversarios
- El servidor valida alias con patrón estricto `Demo N`, cuerpo JSON sin campos extra, CSRF de sesión y rol guardian activo en la familia.
- API no permite vincular cuenta de alumno ni aceptar datos personales en el nuevo flujo.
- El DELETE solo se aplica a los registros marcados por la herramienta de demo y deniega eliminación si hay recursos/membresías asociados (409). La transacción DBAL permite rollback si ocurre un fallo.
- Se revocan permisos de tutor en el smoke SQL y se verifica que no pueda seguir listando/creando.
- Se comprueba que la ruta DELETE con UUID 8-4-4-4-12 se reconoce en un test de Symfony Router antes de Playwright, impidiendo regresión del error original.
- No se usan servicios IA o envíos externos ni se exponen nombres de alumnos o centros.

## Evidencia
- GitHub Actions #45026288035: 87 pruebas PHPUnit / 143 aserciones, 22 Node, 13 Playwright y smoke router, todo SUCCESS tras corregir el patrón de UUID.
- GitHub Actions #45026658765: **frontend, backend, e2e SUCCESS**, 87 PHPUnit/143 aserciones, 22 frontend y 13 E2E; PostgreSQL smoke extra PASS (aislamiento, perfiles asociados, eliminación, revocación).
- El smoke SQL adicional falló inicialmente por usar `false` sin tipo DBAL en un UPDATE, convertido a cadena vacía para PostgreSQL. Se corrigió con `SET is_active = FALSE` literal SQL parametrizando IDs, y la nueva CI quedó verde.
- Queda ejecutar CI una última vez sobre el SHA con revisiones y documentación antes de abrir la PR.

## Riesgos residuales / no objetivos
- Identidad adulta/legal y consentimiento verificable, política de retención, exportación, rectificación y ejercicio de derechos siguen pendientes.
- Los entornos locales deben ser privados y aislados; no permitir despliegue público ni introducir datos reales.
- No se valida creación de alumnos reales ni alta pública de cuentas.
- Se requiere expandir navegadores, accesibilidad y pruebas de concurrencia cuando exista la V1 educativa real.

**Decisión:** segunda revisión satisfactoria únicamente para el alcance de desarrollo y pruebas ficticias. No apta para producción con menores.
