# SPEC-001 — AcademIA MVP

Estado: borrador implementable (2026-11-19).

## Propósito
Cada alumno dispone de una agenda diaria basada en un plan trimestral, reajustable según deberes, exámenes, progreso y temas efectivamente impartidos. Los padres supervisan y pueden programar evaluaciones.

## Actores y autorización
- Padre/madre/tutor legal: administra alumnos bajo su familia; carga y valida materiales, calificaciones, exámenes y entregas; programa evaluaciones; consulta informes.
- Alumno: consulta su propia agenda, realiza ejercicios, registra propuestas de deberes y exámenes (sujetas a confirmación).
- Administrador: mantiene la plataforma; no debe acceder al contenido académico privado por defecto.
- Las relaciones alumno-familia, recursos y permisos se comprueban **en el servidor**, nunca solo ocultando botones.
- Las cuentas de menores requieren consentimiento parental, política de retención y borrado, y tratamiento mínimo de datos.

## Conceptos de dominio
Family, GuardianMembership, Student, AcademicYear, Term, Enrollment, Subject, Topic, TeachingStatus, Material, MaterialVersion, AssessmentScope, Exam, Assignment, DailyPlan, Activity, Attempt, Evaluation, KudosLedger.

## Materiales y alcance
- Los padres crean temas y cargan transcripciones o archivos, con imagen original opcional.
- Todo material comienza como `pending_review`; solo `validated` alimenta ejercicios evaluables.
- Un tema tiene `not_taught`, `in_progress` o `completed`.
- Examen `specific`: temas seleccionados de manera explícita.
- Examen `cumulative`: incluye los temas anteriores marcados como evaluables, no todos los temas del curso indiscriminadamente.
- Un examen o lectura pueden tener material delimitado (páginas/capítulos). La IA cita la versión del material y el tema del que deriva la pregunta.
- Temas no impartidos quedan excluidos de evaluaciones; en curso solo se evalúan los conceptos/páginas confirmados, a la dificultad pertinente.
- Ante material insuficiente, el generador no inventa cobertura: solicita una ampliación a los padres.

## Prioridades para la agenda
1. Entrega obligatoria pendiente, según vencimiento.
2. Preparación de exámenes próximos (sesiones repartidas y simulacro configurable el día previo).
3. Refuerzo indicado por resultados y comprensión.
4. Lecturas y repaso espaciado.

Restricciones:
- Las tareas se ordenan por prioridad, vencimiento y orden estable de entrada.
- Se respeta el presupuesto diario de minutos; las tareas que no caben se señalan como pendientes para replanificar.
- Ante tareas obligatorias que no caben, se muestra sobrecarga y aviso a los padres; nunca se descartan silenciosamente.
- Un examen futuro incrementa preparación desde que se registra, no solo la víspera; una evaluación solicitada por padres tiene prioridad frente a repaso opcional.
- Replanificar preserva historial, intentos y decisiones parentales.

## Evaluación y antifraude
- Modo práctica: pedir intento antes de ofrecer pistas incrementales.
- Modo evaluación: sin pistas durante el intento, corrección al cierre.
- La prueba autónoma requiere controles adicionales (supervisión externa/papel) y no se considera infalible.
- Los resultados distinguen acierto, ayuda utilizada, tiempo y error conceptual.
- Las calificaciones del colegio no se sustituyen por puntuaciones de IA.

## Kudos
- El servidor calcula puntos por hitos demostrados y auditables, nunca por mensajes enviados.
- Registro inmutable de movimientos con referencia al evento origen e idempotencia.
- Recompensar revisión de errores, constancia y progreso; evitar castigar descansos o fomentar competición tóxica.

## Criterios de aceptación iniciales
- Dada una tarea de entrega, otra de examen y un repaso, el planificador prioriza entrega > examen > repaso.
- Dadas dos tareas de igual prioridad, primero vence la más próxima.
- Con un presupuesto fijo no excede minutos disponibles y devuelve pendientes.
- Con material no validado o tema no impartido, no se usa como fuente de preguntas evaluables.
- Un padre no puede consultar recursos de otra familia.
- Una evaluación programada no publica respuestas antes de su cierre.

## Fuera de alcance en fase 001
Autenticación, permisos implementados, OCR, IA, almacenamiento de materiales y despliegue público. Esta fase sienta las reglas y el primer núcleo de planificación.
