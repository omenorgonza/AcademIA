# PR #16 — Primera revisión: especificación, código y seguridad

Fecha 2026-11-22. Cumplimiento de SPEC-016.

## Revisión de cambios
- `GuardianInvitationService` aplica validaciones puras sin acoplarse a DBAL o Symfony; `GuardianInvitationRepository` es el puerto hexagonal.
- El adaptador DBAL exige guardian activo del emisor en la familia exacta; bloquea fila `family` antes de revisar cuota y persistir token, para serializar la emisión.
- No se envían roles, actores ni familias en el cuerpo de aceptación; la identidad es la cuenta autenticada de Symfony, el destinatario se verifica por correo normalizado y membresía guardian previa en cualquier otra familia.
- Token aleatorio de 256 bits y digest SHA-256 en PostgreSQL, expiración de 48 horas; emisión y aceptación transaccionales con bloqueo `FOR UPDATE`; no replay ni reactivación de roles revocados.
- Se añade CSRF específico de invitaciones ligado a sesión, cabecera `X-Academia-CSRF` y consumo tras cada operación satisfactoria.
- El módulo React no guarda credenciales en URLs ni localStorage; solo muestra el token al emisor durante la sesión y hace que el receptor lo introduzca explícitamente.
- Se limita emisión a 5 códigos por hora y emisor/familia; sin validación de identidad legal, no se registran adultos nuevos ni alumnos.
- Se conserva el filtro de familias y los controles por recurso existentes sin modificación.

## Hallazgo y corrección
- En la primera ejecución E2E, 9/10 escenarios pasaron y uno falló: la segunda cuenta había adquirido correctamente la membresía de la familia A en la prueba de aceptación, de modo que no era ya un intruso para la prueba posterior. Se cambió la prueba adversarial para utilizar la cuenta original sin acceso a la familia B; evita una expectativa contradictoria con el estado legítimo.
- PostgreSQL smoke transaccional de emisión, destinatario equivocado, expiración, token almacenado en hash, aceptación única y cuota pasó con rollback de todos los datos.
- Deben seguir sin introducirse datos personales de menores; en el módulo de producción se requerirá retención y eliminación de correos de invitación.

## Evidencia
CI con código funcional previo a corrección de prueba: https://github.com/omenorgonza/AcademIA/actions/runs/45024739778 — backend y frontend SUCCESS, SQL adversarial SUCCESS; 9/10 E2E, fallo de hipótesis del test subsanado en la rama. Pendiente CI final completo sobre el cambio.

**Decisión:** revisión primera completada, con fallo detectado y corregido. No abrir PR hasta confirmar nueva ejecución verde y documentar segunda revisión.
