# SPEC-003 — Identidad familiar y autorización por recurso

Estado: implementación parcial (fase de dominio).

## Objetivo
Preparar una arquitectura multiusuario que evite que un estudiante o tutor vea información de otra familia. Antes de habilitar rutas de datos reales se exigirán autenticación y autorización verificadas.

## Modelo
- `User`: identidad individual (adulto o alumno), nunca identificada exclusivamente por un correo compartido.
- `Family`: espacio aislado de trabajo.
- `FamilyMembership`: relación activa entre persona y familia con rol `guardian` o `student`. Una persona podría pertenecer a más de una familia, con permisos siempre contextuales.
- `StudentProfile`: alumno asociado a la familia (identidad de usuario opcional al inicio).
- `AcademicResource`: cualquier temario, entrega, nota, apunte o evaluación, asociado siempre a familia y, cuando corresponda, alumno.

## Política mínima
1. Toda lectura/escritura de contenido exige usuario autenticado con membresía **activa** en la familia.
2. Tutores activos pueden gestionar recursos de su familia; alumnos activos pueden **leer** únicamente sus recursos, nunca datos de sus hermanos.
3. En caso de discrepancia de familia, usuario o alumno, denegar acceso aunque el ID de recurso exista.
4. Las cuentas desactivadas y membresías revocadas no tienen acceso.
5. No se considera al administrador técnico tutor de ninguna familia automáticamente.
6. Errores públicos no revelan la existencia de recursos de otras familias (404 en rutas de recurso cuando corresponda).
7. Las operaciones con información privada quedan auditadas, con minimización de contenido.

## Aceptación del dominio
- Tutor de familia A accede a un recurso de A, pero no a uno de B.
- Alumno de A accede únicamente a su ficha, no a la de otro alumno de A.
- Tutor puede escribir, alumno no puede escribir material parental.
- Una membresía revocada deja de permitir acceso.
- El recurso o contexto sin identificadores válidos falla de forma segura.

## Próximos incrementos de la misma SPEC
- Doctrine ORM, migraciones PostgreSQL, restricciones y claves foráneas.
- Symfony Security: hash de contraseñas, sesiones seguras y protección CSRF para flujos de formulario.
- Repositorios con filtros de familia obligatorios y comprobación por recurso.
- API de padres y alumnos con pruebas funcionales de aislamiento.
- Consentimiento parental y políticas de retención/borrado para datos de menores.

**Regla de despliegue:** no habilitar creación de cuentas de menores ni endpoints de datos académicos antes de superar seguridad, persistencia y pruebas funcionales.
