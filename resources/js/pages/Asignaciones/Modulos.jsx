import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import EmptyState from '../../components/EmptyState';
import StatusBadge from '../../components/StatusBadge';
import { formErrorClassName } from '../../components/formStyles';

export default function Modulos({ name, basePath, assignment, modules, filters }) {
    const [busy, setBusy] = useState(false);
    const { errors } = usePage().props;
    const query = new URLSearchParams(filters).toString();
    const querySuffix = query ? `?${query}` : '';

    function change(module, active) {
        setBusy(true);
        router.post(`${basePath}/asignaciones/${assignment.AplicativoClienteId}/modulos/${module.Id}${querySuffix}`, { activo: active }, { preserveScroll: true, onFinish: () => setBusy(false) });
    }

    return <PanelLayout name={name} basePath={basePath} current="asignaciones">
        <Head title="Módulos asignados" />
        <section className="hero"><span className="eyebrow">ASIGNACIÓN</span><h1>Módulos</h1><p>{assignment.ClienteNombre} · {assignment.AplicativoNombre || assignment.AplicativoId}</p></section>
        <Link className="text-button" href={`${basePath}/asignaciones${querySuffix}`}>← Volver a asignaciones</Link>
        {errors.modulo && <p className={formErrorClassName} role="alert">{errors.modulo}</p>}
        <section className="table-card"><div className="table-scroll"><table className="responsive-table"><thead><tr><th>Código</th><th>Módulo</th><th>Estado del módulo</th><th>Acceso del cliente</th></tr></thead><tbody>
            {modules.map((module) => <tr key={module.Id}><td data-label="Código">{module.ModuloId}</td><td data-label="Módulo">{module.Nombre || '—'}</td><td data-label="Estado del módulo"><StatusBadge status={module.Estado} /></td><td data-label="Acceso del cliente"><div className="grid justify-items-start gap-2"><span className={`status-badge ${module.ModuloAccesoId ? 'status-active' : 'status-undefined'}`}>{module.ModuloAccesoId ? 'Habilitado' : 'Sin acceso'}</span><button className="secondary-button" type="button" disabled={busy || (!module.ModuloAccesoId && module.Estado !== 'A')} onClick={() => change(module, !module.ModuloAccesoId)}>{module.ModuloAccesoId ? 'Deshabilitar' : 'Habilitar'}</button>{!module.ModuloAccesoId && module.Estado !== 'A' && <small className="text-xs text-[var(--muted)]">El módulo debe estar activo para habilitar el acceso.</small>}</div></td></tr>)}
        </tbody></table></div>{modules.length === 0 && <EmptyState message="Este aplicativo no tiene módulos disponibles." />}</section>
    </PanelLayout>;
}
