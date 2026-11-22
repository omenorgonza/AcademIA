# PR #15 — Tercera revisión intensiva de seguridad

Fecha 2026-11-22. Hito #15 (cadencia cada tres PR). Abarca nuevas superficies y riesgos acumulados.

## Modelo de amenazas
- Atacante sin acceso al proceso PHP: no existe ruta HTTP para dar de alta primer tutor; puede intentar usar login pero no aprovisionamiento.
- Atacante con acceso al Codespace/terminal: podría controlar credenciales de una DB de desarrollo. El aprovisionamiento no es una frontera de seguridad frente a quien ya controla el host y DATABASE_URL; no sustituye permisos del sistema operativo ni aislamiento de entornos.
- Operador accidental: comandos erróneos contra otra DB o entorno. Validación obligatoria de APP_ENV, bandera explícita y nombre DB exacto; evita ejecutar el script de forma inadvertida sobre una DB de producción con nombre ordinario.
- Dos procesos compitiendo por bootstrap: serialización mediante advisory lock transaccional, revalidación de ausencia de guardian dentro de la transacción.
- Intentos de exponer contraseñas: la CLI exige STDIN no interactivo y no acepta password como argumento; hash mediante adaptador Symfony y mensajes de error genéricos.
- Actor malicioso con membresía desactivada: no puede borrar el hecho de que existió tutor; `count(*)` incluye guardian revocado.

## Revisiones por superficie
1. **Identidad:** no se introduce endpoint para crear cuentas, resetear claves ni promover rol del cliente.
2. **Multi-tenant:** el bootstrap asigna guardian únicamente al usuario recién creado dentro de una nueva familia; no modifica otras familias. La API existente sigue verificando cada acceso.
3. **DB:** transacción atómica, IDs UUID v4 aleatorios, advisory lock para carrera, restricciones relacionales existentes.
4. **Secretos:** password por STDIN, sin imprimirlo ni guardar hash en archivos; los ejemplos de CI son sintéticos.
5. **Privacidad:** sin perfiles de menores; el documento de Kudos desaconseja evaluaciones automáticas opacas, compra/pago automático o manipulación de comportamiento.
6. **Dependencias:** sin cambios en `composer.json` ni `package.json`; auditorías adicionales sobre CVEs y despliegue aún necesarias.
7. **Evidencia:** 73 pruebas PHP / 114 aserciones, 15 Node y 7 Playwright, CI verde (ejecución 45023652955); smoke explícito de provisioning y bloqueo de segundo intento.

## Hallazgos y bloqueos
- **Crítico para producción:** no existe identidad adulta verificada ni consentimiento parental comprobable; **no activar cuentas de menores**.
- **Alto para despliegue público:** falta política centralizada de registro, recuperación, invitaciones de un solo uso, protección contra abuso y privacidad por diseño.
- **Medio:** el bootstrap permite usar cuenta adulta con alias no identificativo para desarrollo, pero su flag de entorno no es una barrera contra un operador malicioso con acceso total al servidor.
- **Medio:** el módulo futuro de conducta puede producir presión indebida sobre menores; debe ser opt-in, transparente, limitado, reversible y revisado por responsables.
- **Medio:** rotación de secretos, CSP, cookies Secure forzadas y borrado/exportación de datos necesitan revisión antes de servir tráfico real.

**Decisión:** APTO PARA MERGE DE PROTOTIPO DE DESARROLLO, NO APTO PARA DATOS REALES DE MENORES NI LANZAMIENTO PÚBLICO. Debe mantenerse el bloqueo de funciones sensibles.
