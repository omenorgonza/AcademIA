# PR #18 — Revisión 2: regresión, integración y aislamiento

Fecha: 2026-11-22. Segunda lectura posterior a corregir tipado de payload.

## Revisión independiente de criterios
- Un tutor puede crear jerarquía curso → asignatura → tema, vincular asignatura a un perfil Demo N y recargar con los registros persistidos.
- El estudiante autenticado no puede obtener catálogo ni crear curso aunque envíe token CSRF válido; la UI también oculta el panel.
- Un tutor de otra familia no puede obtener el catálogo, crear registros ni referenciar cursos/asignaturas de otra familia.
- POST sin CSRF devuelve 403; título HTML o campos imprevistos en JSON devuelven 400.
- El modelo de vínculo impide asociar alumnos que no se encuentren registrados explícitamente como perfiles de prueba.
- Una segunda asignación igual resulta en conflicto y no crea un duplicado.
- El smoke SQL revoca un tutor y verifica que no pueda continuar leyendo o escribiendo.
- No se cambia el comportamiento de login/logout, creación de familia, invitaciones o permisos existentes.
- No se añaden extensiones externas ni un motor de IA; las pruebas solo utilizan fixtures desechables.

## Evidencia de ejecución
Workflow #45032211481, GitHub Actions, jobs `backend`, `frontend`, `e2e` todos SUCCESS:
- 98 pruebas PHPUnit, 160 aserciones.
- 25 pruebas frontend Node y build React/TypeScript.
- 15 Playwright Chromium React → Symfony → PostgreSQL, con persistencia tras recarga, roles, referencias maliciosas, CSRF y aislamiento.
- SQL smoke de currículo: jerarquía, aislamiento, vínculo exclusivo sintético, duplicados y revocación.

## Decisiones y límites
- No se han implementado modificaciones/eliminaciones de cursos/temas, ni metadatos escolares o calificaciones reales.
- Las etiquetas académicas admiten títulos de temas, pero no deben incluir nombres propios de menores ni información confidencial.
- El piloto solo se habilita con flag temporal en dev/test; no sustituye consentimiento legal, políticas de retención ni verificación de identidad adulta.
- El diseño se podrá migrar a flujos de producción solo tras una política de consentimiento verificable y revisión legal independiente.

**Resultado segunda revisión:** satisfactoria para el alcance declarado; apertura de PR condicionada a la auditoría intensiva y CI final sobre la rama.
