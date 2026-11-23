# SPEC-022-C — Primera revisión: ledger de conciliación

Fecha: 2026-11-23.

## Alcance revisado
- Nueva migración: tabla de operaciones vinculadas a cuota familiar y día, con comprobaciones de valores, estado y liquidación.
- Nuevo puerto `TutorUsageLedger`, implementación DBAL interna sin ningún endpoint público ni conexión a LLM remoto.
- Reserva con UUID único de operación; una operación previamente reservada nunca permite volver a disparar una petición externa.
- Liquidación con métricas verificadas, idempotente para misma operación y valores. Diferencia entre reserva y consumo confirmado se devuelve al contador diario.
- Ningún dato de alumno, prompt o respuesta persistidos.
- El tutor offline y la cuota de 20 peticiones existente permanecen sin cambios.

## Amenazas examinadas
- Reintentos duplicados: índice primario único de operación, `ON CONFLICT DO NOTHING` y retorno fail-closed.
- IDOR familia/tutor: comprobación explícita de ambos valores en la liquidación y guardian activo antes de reservar.
- Inconsistencia entre dos solicitudes: bloqueo del contador familiar con `FOR UPDATE` antes de insertar/actualizar la operación. Reserva y liquidación dentro de transacción.
- Sobreconsumo: prohíbe liquidar importes superiores a reserva; si no hay medidas fiables, la operación queda pendiente, reteniendo el importe máximo.
- Confidencialidad: solo IDs técnicos de guardian/familia, fecha y cifras; aún tienen obligaciones de protección, conservación y purga.

## Riesgos pendientes
- Una llamada externa cuyo coste exceda el límite reservado exige reconciliación extraordinaria; no está implementada, por eso sigue bloqueada toda invocación remota.
- No hay recuperación por timeout, factura real, ni prueba multi-conexión independiente; modelado de errores inciertos conservador.
- Sin autenticación de sistemas que aporten métricas verificadas, no debe exponerse liquidación por API.
- Los registros de operaciones requieren retención y limpieza.
- No se ha activado procesamiento de datos reales de menores.

## Calidad
Pruebas de operaciones duplicadas, liquidación parcial, reintento idempotente, integridad del presupuesto, aislamiento y permisos incluidas. CI completo aún pendiente en el momento de redactar esta revisión.
