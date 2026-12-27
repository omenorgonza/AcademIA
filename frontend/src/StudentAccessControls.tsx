import React from 'react';
import { activateStudentAccess, revokeStudentAccess } from './student-access';

/** Guardian controls for one Demo N profile; the code is shown once and never stored. */
export function StudentAccessControls({ familyId, studentId }: { familyId: string; studentId: string }) {
  const [code, setCode] = React.useState('');
  const [status, setStatus] = React.useState('');
  const [busy, setBusy] = React.useState(false);

  async function run(action: 'activate' | 'revoke') {
    if (busy) return;
    setBusy(true);
    setStatus('');
    setCode('');
    try {
      if (action === 'activate') {
        setCode(await activateStudentAccess(familyId, studentId));
        setStatus('Código de un solo uso válido 15 minutos. Activarlo de nuevo cierra la sesión anterior del alumno.');
      } else {
        await revokeStudentAccess(familyId, studentId);
        setStatus('Acceso revocado. La sesión del alumno se ha cerrado.');
      }
    } catch (cause) {
      setStatus(cause instanceof Error ? cause.message : 'Operación no completada.');
    } finally {
      setBusy(false);
    }
  }

  return <span className="right">
    <button className="button secondary" type="button" disabled={busy}
      onClick={() => { void run('activate'); }}>Activar acceso del alumno</button>
    <button className="button secondary" type="button" disabled={busy}
      onClick={() => { void run('revoke'); }}>Revocar acceso</button>
    {code && <span role="group" aria-label="Código de acceso del alumno"><code>{code}</code></span>}
    {status && <small role="status">{status}</small>}
  </span>;
}
