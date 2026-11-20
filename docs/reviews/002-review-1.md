# SPEC-002 — Primera iteración de code review

## Alcance
Symfony HTTP bootstrap, selección de apuntes evaluables, revisión de transcripciones, PHPUnit y frontend existente.

## Hallazgos y correcciones
1. **Bloqueante:** enums inicialmente no autocargables por PSR-4. Separados en ficheros individuales.
2. **Bloqueante:** faltaban dependencias Symfony para levantar la app y ejecutar pruebas HTTP. Añadidos framework-bundle, YAML, dotenv y string.
3. **Bloqueante:** error de sintaxis en test añadido; corregido y añadido lint de todos los archivos PHP al pipeline.
4. **Educativo (prioritario):** los temas `in_progress` permitían evaluar un material completo sin delimitar conceptos impartidos. Se excluyen hasta disponer de validación granular. Se añadieron pruebas de regresión.
5. **Validación:** material transcrito necesita revisión explícita de adulto, vínculo a contenido mediante SHA-256 y estado de aprobación. Añadida política inmutable y tests.
6. **Seguridad:** autorización parental por familia no está implementada. La política de dominio no sustituye el control de accesos; no se habilitan endpoints de alumnos, materiales o familias.

## Evidencia
- GitHub Actions de la rama anterior: éxito para commit `01a1ac402c717b78993ccc0177c19047a4876574`.
- Ejecuciones posteriores identificaron error de sintaxis, corregido en `e9f723b34f093f7d80206b2170f47d847da1c54e`.
- Verificación del commit actual pendiente de GitHub Actions.

## Resultado
Primera revisión estática realizada y hallazgos corregidos. **Puerta de calidad aún abierta** hasta verificar último commit y completar segunda revisión de regresiones.
