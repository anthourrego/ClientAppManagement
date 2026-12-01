import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import ModuleAccessTable from '../../components/ModuleAccessTable';
import { formControlClassName, formErrorClassName } from '../../components/formStyles';

export default function Modulos({ name, basePath, assignment, modules, filters }) {
    const [busy, setBusy] = useState(false);
    const [search, setSearch] = useState('');
    const { errors } = usePage().props;
    const query = new URLSearchParams(filters).toString();
    const querySuffix = query ? `?${query}` : '';
    const matchingModules = modules.filter((module) => `${module.Nombre || ''} ${module.ModuloId}`.toLocaleLowerCase().includes(search.trim().toLocaleLowerCase()));

    function change(module, active) {
        setBusy(true);
        router.post(`${basePath}/asignaciones/${assignment.AplicativoClienteId}/modulos/${module.Id}${querySuffix}`, { activo: active }, { preserveScroll: true, onFinish: () => setBusy(false) });
    }

    return <PanelLayout name={name} basePath={basePath} current="asignaciones">
        <Head title="Módulos asignados" />
        <section className="hero"><span className="eyebrow">ASIGNACIÓN</span><h1>Módulos</h1><p>{assignment.ClienteNombre} · {assignment.AplicativoNombre || assignment.AplicativoId}</p></section>
        <Link className="secondary-button" href={`${basePath}/asignaciones${querySuffix}`}>← Volver a asignaciones</Link>
        {errors.modulo && <p className={formErrorClassName} role="alert">{errors.modulo}</p>}
        <section className="table-card">
            <div className="mb-4"><label className="sr-only" htmlFor="buscar-modulo-asignado">Buscar módulo por nombre o código</label><input id="buscar-modulo-asignado" type="search" className={`${formControlClassName} max-w-[300px]`} value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Buscar por nombre o código" /></div>
            <ModuleAccessTable modules={matchingModules} busy={busy} onChange={change} emptyMessage={modules.length ? 'No se encontraron módulos para esta búsqueda.' : 'Este aplicativo no tiene módulos disponibles.'} />
        </section>
    </PanelLayout>;
}
