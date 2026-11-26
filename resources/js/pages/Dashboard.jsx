import { Head } from '@inertiajs/react';
import PanelLayout from '../components/PanelLayout';
import Icon from '../components/Icon';

export default function Dashboard({ name, counts, basePath }) {
    const cards = [
        ['Clientes', counts.clientes, 'users', 'lime'],
        ['Aplicativos', counts.aplicativos, 'folder', 'blue'],
        ['Módulos', counts.modulos, 'modules', 'amber'],
        ['Asignaciones', counts.asignaciones, 'link', 'green'],
    ];

    return (
        <PanelLayout name={name} basePath={basePath} current="inicio">
            <Head title="Inicio" />
                <section className="hero">
                    <span className="eyebrow">PANEL DE GESTIÓN</span>
                    <h2>Bienvenido, {name}</h2>
                    <p>Resumen general de clientes y aplicativos.</p>
                </section>
                <section className="cards" aria-label="Resumen">
                    {cards.map(([label, count, icon, tone]) => <article className="stat" key={label}><span className={`stat-icon ${tone}`}><Icon name={icon} className="size-6" /></span><div><strong>{count}</strong><h2>{label}</h2></div></article>)}
                </section>
        </PanelLayout>
    );
}
