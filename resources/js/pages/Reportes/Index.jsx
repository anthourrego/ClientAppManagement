import { Head } from '@inertiajs/react';
import PanelLayout from '../../components/PanelLayout';

function Ranking({ title, items, code, name }) {
    return <section className="table-card"><h2>{title}</h2><div className="table-scroll"><table><thead><tr><th>Nombre</th><th>Total</th><th>Activos</th></tr></thead><tbody>
        {items.map((item) => <tr key={item[code]}><td>{item[name] || item[code]}</td><td>{item.total}</td><td>{item.activos}</td></tr>)}
    </tbody></table></div>{items.length === 0 && <p className="empty-state">No hay asignaciones.</p>}</section>;
}

export default function Index({ name, basePath, aplicativos, clientes }) {
    return <PanelLayout name={name} basePath={basePath} current="reportes">
        <Head title="Reportes" />
        <section className="hero"><span className="eyebrow">RESUMEN</span><h1>Reportes</h1><p>Los diez aplicativos y clientes con más asignaciones.</p></section>
        <Ranking title="Aplicativos más asignados" items={aplicativos} code="AplicativoId" name="Nombre" />
        <Ranking title="Clientes con más aplicativos" items={clientes} code="ClienteId" name="Nombre" />
    </PanelLayout>;
}
