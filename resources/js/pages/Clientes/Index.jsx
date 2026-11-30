import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import DeleteButton from '../../components/DeleteButton';
import EmptyState from '../../components/EmptyState';
import Icon from '../../components/Icon';
import Modal from '../../components/Modal';
import StatusBadge from '../../components/StatusBadge';
import ValidatedForm, { ValidatedControl, ValidationError } from '../../components/ValidatedForm';
import { formControlClassName, formHintClassName, formLabelClassName } from '../../components/formStyles';

export default function Index({ name, basePath, clients, search }) {
    const [query, setQuery] = useState(search);
    const [editing, setEditing] = useState(null);
    const [formVisible, setFormVisible] = useState(false);
    const form = useForm({ Nit: '', Nombre: '', Estado: 'A', Imagen: '' });

    function openForm(client = null) {
        setEditing(client);
        form.clearErrors();
        form.setData({
            Nit: client?.Nit ?? '',
            Nombre: client?.Nombre ?? '',
            Estado: client ? (client.Estado ?? '') : 'A',
            Imagen: client?.Imagen ?? '',
        });
        setFormVisible(true);
    }

    function submit(event) {
        event.preventDefault();
        const options = { onSuccess: () => setFormVisible(false) };
        if (editing) form.patch(`${basePath}/clientes/${editing.ClienteId}`, options);
        else form.post(`${basePath}/clientes`, options);
    }

    function searchPage(event) {
        event.preventDefault();
        router.get(`${basePath}/clientes`, { q: query }, { preserveState: true });
    }

    function changePage(page) {
        router.get(`${basePath}/clientes`, { q: search, page }, { preserveState: true });
    }

    function clearSearch() {
        setQuery('');
        router.get(`${basePath}/clientes`, {}, { preserveState: true });
    }

    return (
        <PanelLayout name={name} basePath={basePath} current="clientes">
            <Head title="Clientes" />
            <section className="hero">
                <span className="eyebrow">ADMINISTRACIÓN</span>
                <h1>Clientes</h1>
                <p>Consulta y administra los clientes registrados.</p>
            </section>
            <div className="toolbar">
                <form className="flex min-w-0 flex-[1_1_25rem] flex-wrap items-center gap-2.5" onSubmit={searchPage}>
                    <label className="sr-only" htmlFor="buscar">Buscar por NIT o nombre</label>
                    <input className={`${formControlClassName} max-w-[300px] min-w-0 flex-[1_1_12rem]`} id="buscar" value={query} onChange={(event) => setQuery(event.target.value)} maxLength={100} placeholder="Buscar por NIT o nombre" />
                    <button className="secondary-button" type="submit">Buscar</button>
                </form>
                <button className="primary-button" type="button" onClick={() => openForm()}><Icon name="plus" className="size-4 shrink-0" />Nuevo cliente</button>
            </div>
            {formVisible && (
                <Modal title={editing ? 'Editar cliente' : 'Nuevo cliente'} onClose={() => { if (!form.processing) setFormVisible(false); }}>
                    <ValidatedForm form={form} onSubmit={submit} className="grid gap-4">
                        <p className={formHintClassName}>Los campos marcados con * son obligatorios.</p>
                        <fieldset className="form-section"><legend>Datos del cliente</legend>
                        <div>
                            <label className={formLabelClassName} htmlFor="nit">NIT</label>
                            <ValidatedControl name="Nit" id="nit" className={`${formControlClassName}${editing ? ' read-only:cursor-not-allowed read-only:bg-[var(--control-hover)]' : ''}`} aria-describedby={editing ? 'nit-no-editable' : undefined} required={!editing} minLength={editing ? undefined : 5} maxLength={15} readOnly={!!editing} value={form.data.Nit} onChange={(event) => form.setData('Nit', event.target.value)} />
                            {editing && <small id="nit-no-editable" className={formHintClassName}>El NIT no se puede modificar después de crear el cliente.</small>}
                            <ValidationError name="Nit" />
                        </div>
                        <div>
                            <label className={formLabelClassName} htmlFor="nombre">Nombre</label>
                            <ValidatedControl name="Nombre" id="nombre" required minLength={3} maxLength={100} value={form.data.Nombre} onChange={(event) => form.setData('Nombre', event.target.value)} />
                            <ValidationError name="Nombre" />
                        </div>
                        <div>
                            <label className={formLabelClassName} htmlFor="estado">Estado</label>
                            <ValidatedControl as="select" name="Estado" id="estado" required value={form.data.Estado} onChange={(event) => form.setData('Estado', event.target.value)}>
                                <option value="">Seleccionar estado</option>
                                <option value="A">Activo</option>
                                <option value="I">Inactivo</option>
                            </ValidatedControl>
                            <ValidationError name="Estado" />
                        </div>
                        <div>
                            <label className={formLabelClassName} htmlFor="imagen">Ruta de imagen (opcional)</label>
                            <ValidatedControl name="Imagen" id="imagen" maxLength={190} value={form.data.Imagen} onChange={(event) => form.setData('Imagen', event.target.value)} />
                            <ValidationError name="Imagen" />
                        </div>
                        </fieldset>
                        <div className="mt-1 flex flex-wrap justify-end gap-2.5">
                            <button className="secondary-button gap-2" type="button" disabled={form.processing} onClick={() => setFormVisible(false)}><Icon name="close" className="size-4 shrink-0" />Cancelar</button>
                            <button className="primary-button gap-2" type="submit" disabled={form.processing}><Icon name="save" className="size-4 shrink-0" />{form.processing ? 'Guardando…' : 'Guardar'}</button>
                        </div>
                    </ValidatedForm>
                </Modal>
            )}
            <section className="table-card" aria-label="Listado de clientes">
                <div className="table-scroll">
                    <table className="responsive-table clients-table">
                        <colgroup><col /><col /><col /><col /></colgroup>
                        <thead><tr><th>NIT</th><th>Nombre</th><th>Estado</th><th>Acciones</th></tr></thead>
                        <tbody>
                            {clients.data.map((client) => (
                                <tr key={client.ClienteId}>
                                    <td data-label="NIT">{client.Nit || '—'}</td>
                                    <td data-label="Nombre">{client.Nombre || '—'}</td>
                                    <td data-label="Estado"><StatusBadge status={client.Estado} /></td>
                                    <td data-label="Acciones"><div className="table-actions"><Link className="secondary-button" href={`${basePath}/asignaciones?${new URLSearchParams({ cliente: client.ClienteId })}`} aria-label={`Ver asignaciones de ${client.Nombre || client.Nit || client.ClienteId}`}>Ver asignaciones</Link><button aria-label="Editar cliente" title="Editar" className="secondary-button table-action" type="button" onClick={() => openForm(client)}><Icon name="edit" className="size-4" /></button><DeleteButton url={`${basePath}/clientes/${client.ClienteId}`} label="este cliente" /></div></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {clients.data.length === 0 && (clients.total > 0
                    ? <EmptyState message="No hay clientes en esta página." />
                    : search
                        ? <EmptyState message="No se encontraron clientes para esta búsqueda." actionLabel="Limpiar búsqueda" onAction={clearSearch} />
                        : <EmptyState message="Aún no hay clientes registrados." actionLabel="Crear primer cliente" onAction={() => openForm()} />)}
                <div className="pagination">
                    <span>{clients.total} clientes · Página {clients.current_page} de {clients.last_page}</span>
                    <div>
                        <button className="secondary-button" type="button" disabled={clients.current_page <= 1} onClick={() => changePage(clients.current_page - 1)}>Anterior</button>
                        <button className="secondary-button" type="button" disabled={clients.current_page >= clients.last_page} onClick={() => changePage(clients.current_page + 1)}>Siguiente</button>
                    </div>
                </div>
            </section>
        </PanelLayout>
    );
}
