import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import EmptyState from '../../components/EmptyState';
import StatusBadge from '../../components/StatusBadge';
import { formErrorClassName } from '../../components/formStyles';

export default function Modulos({ name, basePath, assignment, modules, flash }) {
    const [busy, setBusy] = useState(false);
    const { errors } = usePage().props;

    function change(module, active) {
        setBusy(true);
        router.post(`${basePath}/asignaciones/${assignment.AplicativoClienteId}/modulos/${module.Id}`, { activo: active }, { preserveScroll: true, onFinish: () => setBusy(false) });
    }

    return <PanelLayout name={name} basePath={basePath} current="asignaciones">
        <Head title="Módulos asignados" />
        <section className="hero"><span className="eyebrow">ASIGNACIÓN</span><h1>Módulos</h1><p>{assignment.ClienteNombre} · {assignment.AplicativoNombre || assignment.AplicativoId}</p></section>
        <Link className="text-button" href={`${basePath}/asignaciones`}>← Volver a asignaciones</Link>
        {flash?.success && <p className="success-message" role="status">{flash.success}</p>}
        {errors.modulo && <p className={formErrorClassName} role="alert">{errors.modulo}</p>}
        <section className="table-card"><div className="table-scroll"><table className="responsive-table"><thead><tr><th>Código</th><th>Módulo</th><th>Estado</th><th>Acceso</th></tr></thead><tbody>
            {modules.map((module) => <tr key={module.Id}><td data-label="Código">{module.ModuloId}</td><td data-label="Módulo">{module.Nombre || '—'}</td><td data-label="Estado"><StatusBadge status={module.Estado} /></td><td data-label="Acceso"><button className="secondary-button" type="button" disabled={busy || (!module.ModuloAccesoId && module.Estado !== 'A')} onClick={() => change(module, !module.ModuloAccesoId)}>{module.ModuloAccesoId ? 'Deshabilitar' : 'Habilitar'}</button></td></tr>)}
        </tbody></table></div>{modules.length === 0 && <EmptyState message="Este aplicativo no tiene módulos disponibles." />}</section>
    </PanelLayout>;
}
