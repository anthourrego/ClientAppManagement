import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import ModuleAccessTable from '../../components/ModuleAccessTable';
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
        <Link className="secondary-button" href={`${basePath}/asignaciones${querySuffix}`}>← Volver a asignaciones</Link>
        {errors.modulo && <p className={formErrorClassName} role="alert">{errors.modulo}</p>}
        <section className="table-card"><ModuleAccessTable modules={modules} busy={busy} onChange={change} emptyMessage="Este aplicativo no tiene módulos disponibles." /></section>
    </PanelLayout>;
}
