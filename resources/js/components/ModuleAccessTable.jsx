import EmptyState from './EmptyState';
import StatusBadge from './StatusBadge';

export default function ModuleAccessTable({ modules, busy, onChange, emptyMessage }) {
    return <>
        <div className="table-scroll"><table className="responsive-table"><thead><tr><th>Código</th><th>Módulo</th><th>Estado del módulo</th><th>Acceso del cliente</th></tr></thead><tbody>
            {modules.map((module) => {
                const active = Boolean(module.ModuloAccesoId);
                const unavailable = !active && module.Estado !== 'A';
                const helpId = `modulo-acceso-${module.Id}-ayuda`;

                return <tr key={module.Id}><td data-label="Código">{module.ModuloId}</td><td data-label="Módulo">{module.Nombre || '—'}</td><td data-label="Estado del módulo"><StatusBadge status={module.Estado} /></td><td data-label="Acceso del cliente"><div className="grid justify-items-start gap-2">
                    <button className="inline-flex min-h-11 w-28 flex-col items-center gap-1 rounded-md text-sm font-semibold text-[var(--text)]" type="button" role="switch" aria-label={`Acceso al módulo ${module.Nombre || module.ModuloId}`} aria-checked={active} aria-describedby={unavailable ? helpId : undefined} disabled={busy || unavailable} onClick={() => onChange(module, !active)}>
                        <span aria-hidden="true" className={`relative inline-flex h-6 w-11 shrink-0 items-center rounded-full ${active ? 'bg-[var(--color-prosof-button)]' : 'bg-[var(--color-prosof-gray)]'}`}><span className={`ml-0.5 size-5 rounded-full bg-white ${active ? 'translate-x-5' : ''}`} /></span>
                        <span>{active ? 'Activado' : 'Desactivado'}</span>
                    </button>
                    {unavailable && <small id={helpId} className="text-xs text-[var(--muted)]">El módulo debe estar activo para habilitar el acceso.</small>}
                </div></td></tr>;
            })}
        </tbody></table></div>
        {modules.length === 0 && <EmptyState message={emptyMessage} />}
    </>;
}
