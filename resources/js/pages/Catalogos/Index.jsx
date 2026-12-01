import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import DeleteButton from '../../components/DeleteButton';
import EmptyState from '../../components/EmptyState';
import Icon from '../../components/Icon';
import Modal from '../../components/Modal';
import StatusBadge from '../../components/StatusBadge';
import ValidatedForm, { ValidatedControl, ValidationError } from '../../components/ValidatedForm';
import { formControlClassName, formHintClassName, formLabelClassName } from '../../components/formStyles';

export default function Index({ name, basePath, catalogo, items, aplicativos, aplicativoFiltrado, desdeAplicativos, search }) {
    const isModule = catalogo === 'modulos';
    const label = isModule ? 'Módulo' : 'Aplicativo';
    const code = isModule ? 'ModuloId' : 'AplicativoId';
    const [editing, setEditing] = useState(null);
    const [visible, setVisible] = useState(false);
    const [query, setQuery] = useState(search);
    const form = useForm({ ModuloId: '', AplicativoId: '', Nombre: '', Estado: 'A' });
    const filter = aplicativoFiltrado ? { aplicativo: aplicativoFiltrado.AplicativoId, ...(desdeAplicativos ? { origen: 'aplicativos' } : {}) } : {};
    const filterQuery = aplicativoFiltrado ? `?${new URLSearchParams(filter)}` : '';

    useEffect(() => setQuery(search), [catalogo, search]);

    function open(item = null) {
        setEditing(item);
        form.clearErrors();
        form.setData({
            ModuloId: item?.ModuloId ?? '',
            AplicativoId: item?.SelectedAplicativoId ?? item?.AplicativoId ?? (aplicativoFiltrado?.Estado === 'A' ? aplicativoFiltrado.AplicativoId : ''),
            Nombre: item?.Nombre ?? '',
            Estado: item ? (item.Estado ?? '') : 'A',
        });
        setVisible(true);
    }

    function submit(event) {
        event.preventDefault();
        const options = { onSuccess: () => setVisible(false) };
        if (editing) form.patch(`${basePath}/${catalogo}/${editing.Id}${filterQuery}`, options);
        else form.post(`${basePath}/${catalogo}${filterQuery}`, options);
    }

    return (
        <PanelLayout name={name} basePath={basePath} current={catalogo}>
            <Head title={isModule ? 'Módulos' : 'Aplicativos'} />
            <section className="hero"><h1>{isModule ? 'Módulos' : 'Aplicativos'}</h1><p>{aplicativoFiltrado ? `Módulos de ${aplicativoFiltrado.Nombre || aplicativoFiltrado.AplicativoId}${aplicativoFiltrado.Nombre ? ` (${aplicativoFiltrado.AplicativoId})` : ''}${aplicativoFiltrado.Estado !== 'A' ? ' · Aplicativo inactivo' : ''}.` : isModule ? 'Cada módulo pertenece a un aplicativo.' : 'Administra los aplicativos disponibles.'}</p></section>
            <div className="toolbar">
                {aplicativoFiltrado && desdeAplicativos && <div className="flex flex-wrap gap-2"><Link className="secondary-button" href={`${basePath}/aplicativos`}>Volver a aplicativos</Link><Link className="secondary-button" href={`${basePath}/modulos`}>Ver todos los módulos</Link></div>}
                <form className="flex min-w-0 flex-[1_1_25rem] flex-wrap items-center gap-2.5" onSubmit={(event) => { event.preventDefault(); router.get(`${basePath}/${catalogo}`, { ...filter, q: query }, { preserveState: true }); }}>
                    <label className="sr-only" htmlFor="buscar-catalogo">Buscar por nombre o código</label>
                    <input id="buscar-catalogo" type="search" className={`${formControlClassName} max-w-[300px] min-w-0 flex-[1_1_12rem]`} maxLength={100} value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Buscar por nombre o código" />
                    <button className="secondary-button" type="submit">Buscar</button>
                    {search && <button className="secondary-button" type="button" onClick={() => { setQuery(''); router.get(`${basePath}/${catalogo}`, filter, { preserveState: true }); }}>Limpiar</button>}
                </form>
                {isModule && !desdeAplicativos && <div className="w-full sm:w-64">
                    <label className={formLabelClassName} htmlFor="filtro-aplicativo">Filtrar por aplicativo</label>
                    <select id="filtro-aplicativo" className={formControlClassName} value={aplicativoFiltrado?.AplicativoId ?? ''} onChange={(event) => router.get(`${basePath}/modulos`, { ...(event.target.value ? { aplicativo: event.target.value } : {}), q: search }, { preserveState: true, preserveScroll: true })}>
                        <option value="">Todos los aplicativos</option>
                        {aplicativos.map((app) => <option key={app.AplicativoId} value={app.AplicativoId}>{app.Nombre || app.AplicativoId}{app.Estado !== 'A' ? ' (inactivo)' : ''}</option>)}
                    </select>
                </div>}
                <button className="primary-button" type="button" onClick={() => open()}><Icon name="plus" className="size-4 shrink-0" />Nuevo {label.toLowerCase()}</button>
            </div>
            {visible && <Modal title={editing ? `Editar ${label.toLowerCase()}` : `Nuevo ${label.toLowerCase()}`} onClose={() => { if (!form.processing) setVisible(false); }}>
                <ValidatedForm form={form} className="grid gap-4" onSubmit={submit}>
                    <p className={formHintClassName}>Los campos marcados con * son obligatorios.</p>
                    <fieldset className="form-section"><legend>Datos del {label.toLowerCase()}</legend>
                    <div>
                        <label className={formLabelClassName} htmlFor="codigo">Código</label>
                        <ValidatedControl name={code} id="codigo" className={`${formControlClassName}${editing ? ' read-only:cursor-not-allowed read-only:bg-[var(--control-hover)]' : ''}`} aria-describedby={editing ? 'codigo-no-editable' : undefined} required minLength={3} maxLength={15} readOnly={!!editing} value={form.data[code]} onChange={(e) => form.setData(code, e.target.value)} />
                        {editing && <small id="codigo-no-editable" className={formHintClassName}>El código no se puede modificar después de crear el {label.toLowerCase()}.</small>}
                        <ValidationError name={code} />
                    </div>
                    {isModule && <div><label className={formLabelClassName} htmlFor="aplicativo">Aplicativo</label><ValidatedControl as="select" name="AplicativoId" id="aplicativo" required value={form.data.AplicativoId} onChange={(e) => form.setData('AplicativoId', e.target.value)}>
                        <option value="">Seleccionar aplicativo</option>
                        {aplicativos.filter((app) => app.Estado === 'A' || app.AplicativoId === (editing?.SelectedAplicativoId ?? editing?.AplicativoId)).map((app) => <option key={app.AplicativoId} value={app.AplicativoId}>{app.Nombre || app.AplicativoId}{app.Estado !== 'A' ? ' (inactivo)' : ''}</option>)}
                    </ValidatedControl>{!editing && aplicativoFiltrado && aplicativoFiltrado.Estado !== 'A' && <small className={formHintClassName}>Para crear un módulo, selecciona un aplicativo activo.</small>}<ValidationError name="AplicativoId" /></div>}
                    <div><label className={formLabelClassName} htmlFor="nombre">Nombre</label><ValidatedControl name="Nombre" id="nombre" required minLength={2} maxLength={100} value={form.data.Nombre} onChange={(e) => form.setData('Nombre', e.target.value)} /><ValidationError name="Nombre" /></div>
                    <div><label className={formLabelClassName} htmlFor="estado">Estado</label><ValidatedControl as="select" name="Estado" id="estado" required value={form.data.Estado} onChange={(e) => form.setData('Estado', e.target.value)}><option value="">Seleccionar estado</option><option value="A">Activo</option><option value="I">Inactivo</option></ValidatedControl><ValidationError name="Estado" /></div>
                    </fieldset>
                    <div className="mt-1 flex flex-wrap justify-end gap-2.5"><button className="secondary-button gap-2" disabled={form.processing} type="button" onClick={() => setVisible(false)}><Icon name="close" className="size-4 shrink-0" />Cancelar</button><button className="primary-button gap-2" disabled={form.processing} type="submit"><Icon name="save" className="size-4 shrink-0" />Guardar</button></div>
                </ValidatedForm>
            </Modal>}
            <section className="table-card"><div className="table-scroll"><table className="responsive-table"><thead><tr><th>Código</th><th>Nombre</th>{isModule ? <th>Aplicativo</th> : <th>Módulos</th>}<th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>{items.data.map((item) => <tr key={item.Id}><td data-label="Código">{item[code]}</td><td data-label="Nombre">{item.Nombre || '—'}</td>{isModule ? <td data-label="Aplicativo">{item.AplicativoNombre || item.AplicativoId}</td> : <td data-label="Módulos"><Link className="secondary-button" href={`${basePath}/modulos?${new URLSearchParams({ aplicativo: item.AplicativoId, origen: 'aplicativos' })}`} aria-label={`Ver ${item.ModulosCount} ${item.ModulosCount === 1 ? 'módulo' : 'módulos'} de ${item.Nombre || item.AplicativoId}`}>Ver {item.ModulosCount} {item.ModulosCount === 1 ? 'módulo' : 'módulos'}</Link></td>}<td data-label="Estado"><StatusBadge status={item.Estado} /></td><td data-label="Acciones"><div className="table-actions"><button aria-label={`Editar ${label.toLowerCase()}`} title="Editar" className="secondary-button table-action" type="button" onClick={() => open(item)}><Icon name="edit" className="size-4" /></button><DeleteButton url={`${basePath}/${catalogo}/${item.Id}${filterQuery}`} label={`este ${label.toLowerCase()}`} /></div></td></tr>)}</tbody>
            </table></div>{items.data.length === 0 && (items.total > 0 ? <EmptyState message="No hay registros en esta página." /> : search ? <EmptyState message="No se encontraron registros para esta búsqueda." /> : <EmptyState message={aplicativoFiltrado ? 'Este aplicativo aún no tiene módulos registrados.' : `Aún no hay ${isModule ? 'módulos' : 'aplicativos'} registrados.`} actionLabel={`Crear primer ${label.toLowerCase()}`} onAction={() => open()} />)}
                <div className="pagination"><span>{items.total} registros · Página {items.current_page} de {items.last_page}</span><div>
                    <button className="secondary-button" disabled={items.current_page <= 1} onClick={() => router.get(`${basePath}/${catalogo}`, { ...filter, q: search, page: items.current_page - 1 })}>Anterior</button>
                    <button className="secondary-button" disabled={items.current_page >= items.last_page} onClick={() => router.get(`${basePath}/${catalogo}`, { ...filter, q: search, page: items.current_page + 1 })}>Siguiente</button>
                </div></div>
            </section>
        </PanelLayout>
    );
}
