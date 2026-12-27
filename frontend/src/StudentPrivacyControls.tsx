import React from 'react';
import { eraseStudentData, exportFileName, exportStudentData } from './student-privacy';

type Props = { familyId: string; studentId: string; alias: string; onErased: () => void };

/** SPEC-032: the guardian downloads every datum of a Demo N profile or erases them all. */
export function StudentPrivacyControls({ familyId, studentId, alias, onErased }: Props) {
  const [confirming, setConfirming] = React.useState(false);
  const [typed, setTyped] = React.useState('');
  const [busy, setBusy] = React.useState(false);
  const [status, setStatus] = React.useState('');

  async function download() {
    if (busy) return;
    setBusy(true);
    setStatus('');
    try {
      const data = await exportStudentData(familyId, studentId);
      const url = URL.createObjectURL(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }));
      const link = document.createElement('a');
      link.href = url;
      link.download = exportFileName(alias);
      document.body.append(link);
      link.click();
      link.remove();
      // Revoking on the next tick lets the browser start the download first.
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      setStatus(`Exportación descargada: ${data.activities.length} actividades y ${data.exercises.length} ejercicios.`);
    } catch (cause) {
      setStatus(cause instanceof Error ? cause.message : 'No se han podido exportar los datos.');
    } finally {
      setBusy(false);
    }
  }

  async function erase(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy || typed !== alias) return;
    setBusy(true);
    setStatus('');
    try {
      await eraseStudentData(familyId, studentId, typed);
      onErased();
    } catch (cause) {
      setStatus(cause instanceof Error ? cause.message : 'No se han podido eliminar los datos.');
      setBusy(false);
    }
  }

  return <div className="activity-form" role="group" aria-label={`Privacidad de ${alias}`}>
    <button className="button secondary" type="button" disabled={busy}
      onClick={() => { void download(); }}>{`Exportar datos de ${alias}`}</button>
    <button className="button secondary" type="button" disabled={busy} aria-expanded={confirming}
      onClick={() => { setConfirming(!confirming); setTyped(''); }}>{`Eliminar todos los datos de ${alias}`}</button>
    {confirming && <form onSubmit={erase}>
      <p>Se borrarán el perfil, sus actividades y notas, ejercicios, revisiones, accesos y su registro de accesos. No se puede deshacer.</p>
      <label htmlFor={`erase-${studentId}`}>{`Escribe «${alias}» para confirmar`}</label>
      <input id={`erase-${studentId}`} value={typed} disabled={busy} autoComplete="off"
        onChange={event => setTyped(event.target.value)}/>
      <button className="button primary" type="submit" disabled={busy || typed !== alias}>Eliminar definitivamente</button>
    </form>}
    {status && <small role="status">{status}</small>}
  </div>;
}
