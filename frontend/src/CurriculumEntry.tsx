import React from 'react';
import type { EditableKind } from './curriculum';

const nouns: Record<EditableKind, string> = { course: 'curso', subject: 'asignatura', topic: 'tema' };

type Props = {
  kind: EditableKind;
  name: string;
  archived: boolean;
  busy: boolean;
  onRename: (name: string) => Promise<boolean>;
  onArchive: (archived: boolean) => void;
  onDelete: () => void;
  /** SPEC-029: topics only; a validated topic is offered to the student for practice. */
  validated?: boolean;
  onValidate?: (validated: boolean) => void;
};

/** Name of a course, subject or topic with rename, archive/restore and delete controls (SPEC-026). */
export function CurriculumEntry({ kind, name, archived, busy, onRename, onArchive, onDelete, validated, onValidate }: Props) {
  const [draft, setDraft] = React.useState<string | null>(null);
  const noun = nouns[kind];
  const Tag = kind === 'course' ? 'b' : kind === 'subject' ? 'strong' : 'span';

  if (draft !== null) {
    return <form className="curriculum-entry" onSubmit={event => {
      event.preventDefault();
      void onRename(draft.trim()).then(saved => { if (saved) setDraft(null); });
    }}>
      <input aria-label={`Nuevo nombre para ${name}`} maxLength={80} value={draft} required disabled={busy}
        onChange={event => setDraft(event.target.value)}/>
      <button className="button secondary" type="submit" disabled={busy}>Guardar nombre</button>
      <button className="button secondary" type="button" disabled={busy} onClick={() => setDraft(null)}>
        Cancelar
      </button>
    </form>;
  }

  return <div className="curriculum-entry">
    <Tag>{name}{archived ? ' (archivado)' : ''}{validated ? ' (validado)' : ''}</Tag>
    {onValidate && <button className="button secondary" type="button" disabled={busy}
      aria-label={`${validated ? 'Quitar validación del' : 'Validar'} tema ${name}`}
      onClick={() => onValidate(!validated)}>{validated ? 'Quitar validación' : 'Impartido y validado'}</button>}
    <button className="button secondary" type="button" disabled={busy} aria-label={`Editar ${noun} ${name}`}
      onClick={() => setDraft(name)}>Editar</button>
    <button className="button secondary" type="button" disabled={busy}
      aria-label={`${archived ? 'Restaurar' : 'Archivar'} ${noun} ${name}`}
      onClick={() => onArchive(!archived)}>{archived ? 'Restaurar' : 'Archivar'}</button>
    <button className="button secondary" type="button" disabled={busy} aria-label={`Eliminar ${noun} ${name}`}
      onClick={onDelete}>Eliminar</button>
  </div>;
}
