# SPEC-022-H — Revisión 1: diseño y pruebas de contención

Fecha: 2026-11-23. Rama: feature/022-h-multiconnection-concurrency.

- Se añaden pruebas de integración con dos conexiones DBAL separadas; la primera retiene `FOR UPDATE` y la segunda usa `lock_timeout` del servidor (200 ms), comprobando SQLSTATE `55P03`.
- Se comprueba adjudicación normal, half-open, liberación sin resolución, feedback correlacionado, replay y límite de cupo.
- Datos de proveedores aleatorios, limpieza en `tearDown`, sin nuevos secretos, endpoints ni datos de menores.
- Sin nuevos paquetes ni cambios en producción: prueba de regresión/contrato de concurrencia.
- Primer riesgo a verificar: comportamiento exacto de DBAL con timeouts y transacciones anidadas; si la prueba falla, se corregirá antes de revisión 2.
- Segunda revisión y ejecución integral **pendientes**; no abrir PR antes.
