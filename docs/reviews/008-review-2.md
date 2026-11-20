# SPEC-008 — Segunda revisión: regresión y pruebas reales

- Tests unitarios verifican email normalizado, contraseña incorrecta, usuario inactivo o ausente y validación de parámetros.
- Tests de integración PostgreSQL verifican búsqueda por email sin distinguir mayúsculas, validación con hasher Symfony, cuenta desactivada y rechazo por índice único.
- PHPUnit de SPEC-001/002 (planificador y temarios), SPEC-003 (aislamiento por familia) y SPEC-004 (hashing) permanece en el pipeline.
- Se preservan Health API y frontend demo; no hay endpoints nuevos ni cambios en el comportamiento del navegador.
- El ejecutor `bin/migrate.php` sigue restringido explícitamente a `APP_ENV=dev/test`, y aplica migraciones SQL declarativas ordenadas.
- El cambio no altera la configuración de Codespaces ni requiere un Full Rebuild.
- **No certifica** login público, restablecimiento de credenciales, consentimiento ni acceso escolar con datos reales.

Revisión 2 completada en alcance, sujeta a último CI.
