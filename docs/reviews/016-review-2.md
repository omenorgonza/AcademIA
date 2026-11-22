# PR #16 — Segunda revisión: integración, regresión y seguridad de permisos

Fecha 2026-11-22. Segunda revisión sobre todos los cambios después de corregir el escenario E2E.

## Verificación
1. **Autenticación y protección**: las tres nuevas rutas permanecen detrás de Symfony Security. Los dos POST exigen CSRF de sesión, cabecera específica y contenido JSON estricto. La respuesta de invitación no se cachea.
2. **Identidad y roles**: el actor proviene de Symfony Security. El emisor necesita guardian activo de la familia de destino; el receptor necesita un correo coincidente y guardian activo de otra familia. No es un método para crear usuarios adultos ni validar legalmente su identidad. No hay ascenso automático de estudiantes.
3. **Aislamiento**: emisión comprueba familia real; aceptación referencia exclusivamente el token aleatorio, comprueba destinatario y no reactiva ni sobrescribe membresías previas. La API existente para recursos mantiene los filtros entre familias.
4. **Consistencia**: PostgreSQL aplica transacciones. La emisión bloquea familia para serializar comprobación de cuota (cinco/hora/familia/usuario). La aceptación bloquea token para evitar doble canje y solo añade un miembro guardian sin alumnos vinculados.
5. **Expiración y secretos**: token de 256 bits, solo digest SHA-256 en base de datos, expiración de 48 horas, token revelado una vez al emisor y recibido mediante formulario (no URL ni localStorage).
6. **Frontend**: campos controlados, cambios presentados tras respuesta del backend, familia seleccionable solo desde membresías propias. La autorización real se comprueba de nuevo en backend; no confiar en UI.
7. **No regresión**: se mantienen alta controlada de familia, login/logout, revocación, sesiones, recursos de alumnos y tests preexistentes.
8. **Privacidad**: no se crean perfiles de menores, recompensas ni datos académicos reales. El correo del destinatario debe someterse a política de borrado/retención antes de producción.

## Evidencia CI
- GitHub Actions #45024904996 (cambio de código ya corregido): backend, frontend y e2e **SUCCESS**.
- **78 PHPUnit, 123 aserciones**.
- **18 tests frontend**.
- **10 tests Playwright** reales React → Symfony → PostgreSQL.
- Smoke SQL contra PostgreSQL: digest/expiración, destinatario erróneo, uso único, aislamiento y cuota, con rollback.
- Se documentó y corrigió el único fallo inicial del test E2E en revisión 1.

## Riesgos residuales bloqueantes de lanzamiento
- No verificación legal de adultez o parentesco ni consentimiento parental: no habilitar menores reales.
- No hay entrega de invitaciones por correo; los tutores deben compartir códigos por un canal seguro.
- Revisar límites de tasa distribuidos, limpieza de correos y secretos expirados, registro de auditoría, revocación, HTTPS/cookies y CSP antes de producción.
- Los tests E2E cubren Chromium desktop, no otros navegadores.

**Resultado segunda revisión:** satisfactoria, sujeta a último CI verde sobre la rama incluyendo la documentación revisada.
