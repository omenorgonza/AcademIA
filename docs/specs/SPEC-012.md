# SPEC-012 — Contextos familiares del usuario autenticado

## Objetivo
Mostrar en React las familias y roles **confirmados en el servidor** sin permitir aún operaciones de alta o modificación y sin exponer información de menores.

## Contrato
GET /api/auth/families. Solo accesible con sesión válida. Respuesta: {"families":[{"familyId":"UUID","role":"guardian|student"}]}. Lista vacía si no hay membresías activas; nunca nombres de familiares, email ni perfil de alumno.

- El UUID del actor se obtiene exclusivamente de Symfony Security.
- La consulta PostgreSQL filtra por actor y usuarios/membresías activos; usa parámetros DBAL.
- No acepta actorId ni rol desde query o body.
- La API aplica Cache-Control private, no-store.
- React nunca interpreta una vista de demo como autorización real.
- React obtiene roles del endpoint y muestra un panel neutro para cada familia; no carga datos académicos.
- Revocar membresía elimina inmediatamente su contexto al siguiente GET.

## Criterios de aceptación
- 401 anónimo, 200 con lista vacía para autenticado sin familia.
- Guardian ve únicamente membresía propia; alumno únicamente las suyas.
- No aparecen membresías de otros usuarios o revocadas.
- No se devuelven nombres ni datos de alumnos.
- Frontend muestra estados vacío/error/carga y roles verificados; no infiere rol.
- Pruebas unitarias, PostgreSQL y HTTP adversariales más regresión de todo el proyecto.

## Límites
No existe aún registro público ni validación de consentimiento parental. No cargar datos reales de menores. Las acciones mutadoras siguen fuera de alcance.
