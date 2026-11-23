# SPEC-022-F — Auditoría intensiva de seguridad (pendiente)

Prevista como tercera revisión si la siguiente PR resulta ser #30, y por tratarse del cierre de endurecimiento de circuito.

## Checklist previo a integración
- [ ] Concurrencia: serialización bajo `FOR UPDATE`, comportamiento multiconexión, reintentos, transacciones abortadas, caducidad y feedback.
- [ ] Aislamiento: clave de proveedor validada, UUID único, no existen llamadas remotas ni datos personales en nuevas tablas.
- [ ] Amenazas: pérdida de feedback bloquea el proveedor; reporte de salud genérico sin identificación por UUID sigue siendo riesgo de diseño.
- [ ] Integridad de BD y migración `012` bajo PostgreSQL 17.
- [ ] Revisar resultados de PHPUnit, HTTP, React y E2E en la rama exacta.
- [ ] Dependencias, secretos, logs y límites de privacidad de menores.
- [ ] Decisión documentada antes de PR/merge y lista de bloqueos para despliegue real.

**No equivale a auditoría aprobada.** Sin pruebas ejecutadas y revisión definitiva no se abre PR.
