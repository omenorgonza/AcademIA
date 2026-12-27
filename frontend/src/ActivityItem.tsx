import React from 'react';
import { NOTE_MAX_LENGTH, type Activity, type ActivityEdit } from './activities';

type Props = {
  activity: Activity;
  details: React.ReactNode;
  /** Decrypted note; undefined while loading, null when it could not be read. */
  note: string | null | undefined;
  busy: boolean;
  onToggle: () => void;
  onEdit: (edit: ActivityEdit) => Promise<boolean>;
  onSaveNote: (note: string) => Promise<boolean>;
  onDelete: () => Promise<boolean>;
};

/** One saved activity with status, edit, note and two-step delete controls (SPEC-027). */
export function ActivityItem({ activity, details, note, busy, onToggle, onEdit, onSaveNote, onDelete }: Props) {
  const [mode, setMode] = React.useState<'view' | 'edit' | 'note' | 'delete'>('view');
  const [title, setTitle] = React.useState(activity.title);
  const [dueDate, setDueDate] = React.useState(activity.dueDate);
  const [draft, setDraft] = React.useState('');
  const close = (saved: boolean) => { if (saved) setMode('view'); };
  const id = activity.id;

  return <article className="activity activity-managed">
    <div className="activity-details">
      <b>{activity.title}</b>
      <span>{activity.kind === 'exam' ? 'Examen' : 'Deberes'} · {activity.dueDate}</span>
      {details}
      <span>{activity.status === 'completed' ? 'Realizada' : 'Pendiente'}</span>
      {activity.hasNote && <span>Nota del tutor: {note === undefined ? 'cargando…' : note ?? 'no disponible'}</span>}
    </div>
    <div className="activity-actions">
      <button className="button secondary" type="button" disabled={busy} onClick={onToggle}>
        {activity.status === 'completed' ? 'Marcar pendiente' : 'Marcar realizada'}
      </button>
      <button className="button secondary" type="button" disabled={busy} aria-label={`Editar actividad ${activity.title}`}
        onClick={() => { setTitle(activity.title); setDueDate(activity.dueDate); setMode('edit'); }}>Editar</button>
      <button className="button secondary" type="button" disabled={busy} aria-label={`Nota de ${activity.title}`}
        onClick={() => { setDraft(note ?? ''); setMode('note'); }}>{activity.hasNote ? 'Cambiar nota' : 'Poner nota'}</button>
      <button className="button secondary" type="button" disabled={busy}
        aria-label={`Eliminar actividad ${activity.title}`} onClick={() => setMode('delete')}>Eliminar</button>
    </div>
    {mode === 'edit' && <form className="activity-form" onSubmit={event => {
      event.preventDefault();
      void onEdit({ title, dueDate }).then(close);
    }}>
      <label htmlFor={`activity-edit-title-${id}`}>Nuevo título</label>
      <input id={`activity-edit-title-${id}`} maxLength={100} value={title} required disabled={busy}
        onChange={event => setTitle(event.target.value)}/>
      <label htmlFor={`activity-edit-date-${id}`}>Nueva fecha</label>
      <input id={`activity-edit-date-${id}`} type="date" min="2020-01-01" max="2100-12-31" value={dueDate}
        required disabled={busy} onChange={event => setDueDate(event.target.value)}/>
      <button className="button primary" type="submit" disabled={busy}>Guardar cambios</button>
      <button className="button secondary" type="button" disabled={busy} onClick={() => setMode('view')}>Cancelar</button>
    </form>}
    {mode === 'note' && <form className="activity-form" onSubmit={event => {
      event.preventDefault();
      void onSaveNote(draft).then(close);
    }}>
      <label htmlFor={`activity-note-${id}`}>Nota del tutor (se guarda cifrada)</label>
      <textarea id={`activity-note-${id}`} maxLength={NOTE_MAX_LENGTH} rows={3} value={draft} required
        disabled={busy} onChange={event => setDraft(event.target.value)}/>
      <button className="button primary" type="submit" disabled={busy}>Guardar nota</button>
      <button className="button secondary" type="button" disabled={busy} onClick={() => setMode('view')}>Cancelar</button>
    </form>}
    {mode === 'delete' && <div className="activity-form" role="group" aria-label="Confirmar borrado">
      <p>¿Eliminar definitivamente esta actividad y su nota?</p>
      <button className="button primary" type="button" disabled={busy}
        onClick={() => { void onDelete().then(close); }}>Confirmar borrado</button>
      <button className="button secondary" type="button" disabled={busy} onClick={() => setMode('view')}>Cancelar</button>
    </div>}
  </article>;
}
