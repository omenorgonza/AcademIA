# SPEC-011 — Revisión 2: regresión e integración completa

## Evidencia previa del mismo código funcional
- Pipeline https://github.com/omenorgonza/AcademIA/actions/runs/44737981036 completó frontend y backend satisfactoriamente.
- 7 pruebas cliente: sesión anónima, payload válido, payload defectuoso, login seguido de verificación, credenciales erróneas, logout verificado y detección de sesión aún activa.
- 56 pruebas / 82 aserciones de PHPUnit, sin regresiones.
- Smoke HTTP de login/sesión/revocación/logout; aislamiento de familias y hermanos, membresías revocadas.
- **Nuevo smoke HTTP cruzado:** Vite `5173` entrega correctamente las rutas Symfony `/api/health`, `/api/auth/me` anónima y login inválido a través del proxy.
- Vite `npm run dev` y build TypeScript validados por CI; no cambios de Composer ni esquema SQL.

## Casos límite revisados
- Red desconectada al consultar sesión: no se concede identidad falsa; solo demos ficticias.
- Respuesta 200 con cuerpo malformado no se acepta como sesión.
- Respuesta de login 200 sin cookie no produce estado autenticado.
- Respuesta de logout no se considera confirmada hasta que el backend devuelve sesión anónima.
- No hay permisos familiares derivados de la elección de una vista ilustrativa.

## Limitaciones pendientes
- Falta alta parental, verificación de correo, recuperación de cuenta y datos académicos autorizados.
- El siguiente incremento deberá probar interfaz de rol real con datos filtrados por membresías, consentimientos y CSRF para mutaciones.
- La fase no autoriza cuentas reales ni exposición de menores.

**Revisión 2:** completada; revalidación de último CI obligatoria antes de PR.
