# SPEC-033 · Accesibilidad y pruebas en móvil

El tutor debe poder consultar el progreso y revisar una respuesta. El alumno debe poder entrar con código, consultar su plan, marcar deberes, practicar y leer la corrección. Ambos deben poder cerrar sesión con teclado.

- Al cambiar de vista, el foco llega al título. Al solicitar un ejercicio llega a la respuesta y al enviarla llega a la corrección. Los estados de deberes y revisiones se anuncian al cambiar.
- Los controles muestran el foco, los textos largos se ajustan y la página debe caber en el ancho disponible.
- Desde `frontend`, con las dependencias, Chromium y el entorno E2E desechable preparados, `npm run test:e2e` ejecuta la suite de escritorio y los casos `@mobile` en Chromium con emulación Pixel 5. Para aislarlos se usa `npm run test:e2e -- --project=mobile`.
- En móvil se prueba la demo mediante pulsaciones táctiles y el flujo de práctica y revisión mediante teclado. El catálogo, la matrícula y el código se preparan por API con datos sintéticos. Los dos navegadores lógicos de tutor y alumno usan el mismo perfil de dispositivo y sesiones independientes.
- Cada auditoría de axe debe devolver cero infracciones serious o critical y se comprueba que no haya desplazamiento horizontal. La comprobación manual con lector de pantalla debe confirmar títulos, etiquetas, cambios de estado y lectura de la corrección sin revelar la identidad del tutor al alumno.

La aceptación exige también la suite completa, las dos revisiones y `checks` en verde.
