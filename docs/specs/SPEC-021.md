# SPEC-021 — Tutor IA desacoplado (piloto sintético)

## Alcance del primer incremento
- Puerto `TutorProvider` desacoplado del proveedor y caso de uso `TutorService`.
- Adaptador `SyntheticTutorProvider` sin conexión de red, determinista, destinado exclusivamente a desarrollo y pruebas.
- Temas permitidos por el servidor: `fractions`, `linear_equations`, `reading_comprehension`. Modos: `explain` y `practice`.
- Las instrucciones se generan exclusivamente con constantes del servidor. No se aceptan preguntas libres, nombres, identificadores, contenidos escolares subidos ni información personal.
- Límites declarados por llamada al puerto: 256 tokens de respuesta y 8 segundos de timeout. El adaptador real futuro deberá hacerlos cumplir; el puerto por sí solo no garantiza coste ni latencia.
- Respuestas vacías, de más de 1500 caracteres o con caracteres de control rechazadas. La validación estructural **no garantiza** seguridad semántica.
- Habilitación explícita del piloto sintético; falla en cerrado cuando se deshabilita.

## No incluido en este incremento
- Endpoint HTTP, interfaz React, modelos externos, facturación, persistencia, historial, streaming, evaluaciones ni despliegue para menores.
- Un adaptador real exigirá política de contenidos, redacción de PII, consentimiento/privacidad evaluados, filtrado de entrada/salida, cuotas por hogar, observabilidad sin datos sensibles y pruebas de abuso.
- La autorización y las restricciones de entorno se deberán verificar en el controlador antes de exponer un endpoint; los booleanos del servicio **no** son una comprobación de seguridad del cliente.

## Criterios de revisión previos a PR
- Revisión 1: seguridad de prompts, dominio, límites, validaciones y tests.
- Revisión 2: regresión de módulos existentes, batería completa y comprobación de aislamiento.
- Prohibido abrir PR si no se pueden ejecutar ambas revisiones y pruebas completas, conforme a `AGENTS.md`.

## Riesgos conocidos
El proveedor sintético devuelve un texto fijo, no una explicación personalizada. Este incremento establece una estructura de integración segura; **no** es todavía un tutor IA operativo.
