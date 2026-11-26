import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import DeleteButton from '../../components/DeleteButton';
import Icon from '../../components/Icon';
import Modal from '../../components/Modal';
import StatusBadge from '../../components/StatusBadge';

export default function Index({ name, basePath, catalogo, items, aplicativos, flash }) {
    const isModule = catalogo === 'modulos';
    const label = isModule ? 'Módulo' : 'Aplicativo';
    const code = isModule ? 'ModuloId' : 'AplicativoId';
    const [editing, setEditing] = useState(null);
    const [visible, setVisible] = useState(false);
    const form = useForm({ ModuloId: '', AplicativoId: '', Nombre: '', Estado: 'A' });

    function open(item = null) {
        setEditing(item);
        form.clearErrors();
        form.setData({
            ModuloId: item?.ModuloId ?? '',
            AplicativoId: item?.SelectedAplicativoId ?? item?.AplicativoId ?? '',
            Nombre: item?.Nombre ?? '',
            Estado: item ? (item.Estado ?? '') : 'A',
        });
        setVisible(true);
    }

    function submit(event) {
        event.preventDefault();
        const options = { onSuccess: () => setVisible(false) };
        if (editing) form.patch(`${basePath}/${catalogo}/${editing.Id}`, options);
        else form.post(`${basePath}/${catalogo}`, options);
    }

    return (
        <PanelLayout name={name} basePath={basePath} current={catalogo}>
            <Head title={isModule ? 'Módulos' : 'Aplicativos'} />
            <section className="hero"><span className="eyebrow">ADMINISTRACIÓN</span><h1>{isModule ? 'Módulos' : 'Aplicativos'}</h1><p>{isModule ? 'Cada módulo pertenece a un aplicativo.' : 'Administra los aplicativos disponibles.'}</p></section>
            {flash?.success && <p className="success-message" role="status">{flash.success}</p>}
            <div className="toolbar"><button className="primary-button" type="button" onClick={() => open()}><Icon name="plus" className="size-4 shrink-0" />Nuevo {label.toLowerCase()}</button></div>
            {visible && <Modal title={editing ? `Editar ${label.toLowerCase()}` : `Nuevo ${label.toLowerCase()}`} onClose={() => { if (!form.processing) setVisible(false); }}>
                <form className="client-form" onSubmit={submit}>
                    <div><label htmlFor="codigo">Código</label><input id="codigo" required minLength={3} maxLength={15} readOnly={!!editing} value={form.data[code]} onChange={(e) => form.setData(code, e.target.value)} />{form.errors[code] && <p className="error" role="alert">{form.errors[code]}</p>}</div>
                    {isModule && <div><label htmlFor="aplicativo">Aplicativo</label><select id="aplicativo" required value={form.data.AplicativoId} onChange={(e) => form.setData('AplicativoId', e.target.value)}>
                        <option value="">Seleccionar aplicativo</option>
                        {aplicativos.filter((app) => app.Estado === 'A' || app.AplicativoId === (editing?.SelectedAplicativoId ?? editing?.AplicativoId)).map((app) => <option key={app.AplicativoId} value={app.AplicativoId}>{app.Nombre || app.AplicativoId}{app.Estado !== 'A' ? ' (inactivo)' : ''}</option>)}
                    </select>{form.errors.AplicativoId && <p className="error" role="alert">{form.errors.AplicativoId}</p>}</div>}
                    <div><label htmlFor="nombre">Nombre</label><input id="nombre" required minLength={2} maxLength={100} value={form.data.Nombre} onChange={(e) => form.setData('Nombre', e.target.value)} />{form.errors.Nombre && <p className="error" role="alert">{form.errors.Nombre}</p>}</div>
                    <div><label htmlFor="estado">Estado</label><select id="estado" required value={form.data.Estado} onChange={(e) => form.setData('Estado', e.target.value)}><option value="">Seleccionar estado</option><option value="A">Activo</option><option value="I">Inactivo</option></select>{form.errors.Estado && <p className="error" role="alert">{form.errors.Estado}</p>}</div>
                    <div className="form-actions"><button className="secondary-button" disabled={form.processing} type="button" onClick={() => setVisible(false)}><Icon name="close" className="size-4 shrink-0" />Cancelar</button><button className="primary-button" disabled={form.processing} type="submit"><Icon name="save" className="size-4 shrink-0" />Guardar</button></div>
                </form>
            </Modal>}
            <section className="table-card"><div className="table-scroll"><table><thead><tr><th>Código</th><th>Nombre</th>{isModule && <th>Aplicativo</th>}<th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>{items.data.map((item) => <tr key={item.Id}><td>{item[code]}</td><td>{item.Nombre || '—'}</td>{isModule && <td>{item.AplicativoNombre || item.AplicativoId}</td>}<td><StatusBadge status={item.Estado} /></td><td><div className="table-actions"><button aria-label={`Editar ${label.toLowerCase()}`} title="Editar" className="secondary-button table-action" type="button" onClick={() => open(item)}><Icon name="edit" className="size-4" /></button><DeleteButton url={`${basePath}/${catalogo}/${item.Id}`} label={`este ${label.toLowerCase()}`} /></div></td></tr>)}</tbody>
            </table></div>{items.data.length === 0 && <p className="empty-state">No hay registros.</p>}
                <div className="pagination"><span>{items.total} registros · Página {items.current_page} de {items.last_page}</span><div>
                    <button className="secondary-button" disabled={items.current_page <= 1} onClick={() => router.get(`${basePath}/${catalogo}`, { page: items.current_page - 1 })}>Anterior</button>
                    <button className="secondary-button" disabled={items.current_page >= items.last_page} onClick={() => router.get(`${basePath}/${catalogo}`, { page: items.current_page + 1 })}>Siguiente</button>
                </div></div>
            </section>
        </PanelLayout>
    );
}
