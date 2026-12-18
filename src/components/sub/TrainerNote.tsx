export type Note = { label: string; text: string };

/** A highlighted selling point, e.g. who delivers WMP's training. */
export default function TrainerNote({ note, compact = false }: { note: Note; compact?: boolean }) {
  return (
    <aside className={`trainer-note${compact ? " is-compact" : ""}`} data-reveal={compact ? undefined : true}>
      <span className="label">{note.label}</span>
      <p>{note.text}</p>
    </aside>
  );
}
