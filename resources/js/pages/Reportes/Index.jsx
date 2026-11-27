import { Head } from '@inertiajs/react';
import PanelLayout from '../../components/PanelLayout';
import EmptyState from '../../components/EmptyState';

function Ranking({ title, items, code, name }) {
    return <section className="table-card"><h2>{title}</h2><div className="table-scroll"><table className="responsive-table"><thead><tr><th>Nombre</th><th>Total</th><th>Activos</th></tr></thead><tbody>
        {items.map((item) => <tr key={item[code]}><td data-label="Nombre">{item[name] || item[code]}</td><td data-label="Total">{item.total}</td><td data-label="Activos">{item.activos}</td></tr>)}
    </tbody></table></div>{items.length === 0 && <EmptyState message="No hay asignaciones para mostrar en este reporte." />}</section>;
}

export default function Index({ name, basePath, aplicativos, clientes }) {
    return <PanelLayout name={name} basePath={basePath} current="reportes">
        <Head title="Reportes" />
        <section className="hero"><span className="eyebrow">RESUMEN</span><h1>Reportes</h1><p>Los diez aplicativos y clientes con más asignaciones.</p></section>
        <Ranking title="Aplicativos más asignados" items={aplicativos} code="AplicativoId" name="Nombre" />
        <Ranking title="Clientes con más aplicativos" items={clientes} code="ClienteId" name="Nombre" />
    </PanelLayout>;
}
