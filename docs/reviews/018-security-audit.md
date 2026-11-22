# PR #18 — Auditoría intensiva de seguridad (cada 3 PR)

Fecha: 2026-11-22. Cadencia acordada: PR #3, #6, #9, #12, #15, #18.

## Activos y amenazas
Los activos que podrían llegar a ser sensibles son estructura curricular, asociaciones con menores, identidades guardian y sesiones. Amenazas revisadas: IDOR/BOLA entre familias, escalada de alumno a tutor, CSRF, asignación masiva, vínculos cruzados, duplicación de asignaciones, revocación, persistencia de datos reales, API de creación no autorizada, exfiltración por respuestas cacheadas.

## Controles validados
1. **Autorización backend**: identidad exclusiva de Symfony Security. `guardian` activo exigido para listar y crear. Cada escritura la revalida dentro de transacción y fila `family FOR UPDATE`.
2. **Aislamiento físico**: las claves foráneas compuestas `(family_id,id)` garantizan que curso→asignatura→tema y asignatura→alumno no puedan relacionar familias distintas. La API verifica existencia de referencia en su familia.
3. **Alumnos**: el vínculo exige un registro activo de `demo_student_registration` en la familia; una cuenta de estudiante o perfil no sintético no puede darse de alta en el catálogo piloto.
4. **CSRF**: token específico de 256 bits generado en sesión, cabecera `X-Academia-CSRF`, `hash_equals`; consumido tras POST exitoso. Navegador envía cookies same-origin y no incluye token en URLs o almacenamiento local.
5. **Validación**: JSON de estructura exacta, UUID estándar y títulos 1..80 caracteres; se rechazan saltos de línea/HTML, propiedades `userId` y roles suministrados por cliente. DBAL usa parámetros para valores.
6. **Cache/privacidad**: nuevos endpoints devuelven `Cache-Control: private, no-store`. El catálogo no devuelve emails, nombres de alumno ni perfiles escolares reales.
7. **Entorno**: doble condición `APP_ENV=dev|test` + `ACADEMIA_ALLOW_SYNTHETIC_STUDENTS=yes`, por defecto deshabilitado. No hay acceso público a estos recursos sin sesión.
8. **Pruebas adversariales**: Playwright para alumno, CSRF y familia ajena; PostgreSQL para jerarquía, referencias cruzadas, perfil ajeno/no sintético, duplicados y revocación. CI #45032211481 verde (98 PHP, 25 frontend, 15 E2E).

## Riesgos y bloqueos abiertos
- **CRÍTICO para uso real de menores:** ninguna sesión guardian acredita parentesco legal; no existe consentimiento parental verificable. No almacenar información académica real ni habilitar el módulo en producción.
- **ALTO para despliegue público:** faltan políticas formales de retención, auditoría, borrado/exportación, recuperación de acceso y controles regulatorios aplicables.
- **MEDIO:** el catálogo permite texto académico libre; en dev/test debe utilizarse únicamente contenido inventado o genérico, no información privada.
- **MEDIO:** no existe límite de creación de cursos/temas por familia; añadir cuotas y observabilidad antes de producción.
- **MEDIO:** la vinculación a perfiles de demo se elimina en cascada al borrar esos perfiles; antes de vincular registros evaluables reales hará falta una política de retención.
- **MEDIO:** actualmente E2E cubre principalmente Chromium desktop. Añadir Firefox/WebKit y pruebas de accesibilidad, sobre todo antes del lanzamiento.
- **BAJO:** el adaptador usa un nombre de tabla seleccionado por enum interno cerrado (`study_course`, `study_subject`, `study_topic`), nunca derivado de input SQL libre.

## Decisión
**APTO PARA INTEGRAR EN MAIN COMO PROTOTIPO DE DESARROLLO CON DATOS FICTICIOS**, CI verde. **NO APTO** para activar con información identificable de menores, uso público ni decisiones educativas automatizadas. La auditoría intensiva no equivale a un pentest externo o dictamen legal.
