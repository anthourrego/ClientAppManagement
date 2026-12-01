import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import DeleteButton from '../../components/DeleteButton';
import EmptyState from '../../components/EmptyState';
import Icon from '../../components/Icon';
import Modal from '../../components/Modal';
import StatusBadge from '../../components/StatusBadge';
import ValidatedForm, { ValidatedControl, ValidationError } from '../../components/ValidatedForm';
import { formControlClassName, formErrorClassName, formHintClassName, formLabelClassName } from '../../components/formStyles';

const initial = { usuario: '', name: '', email: '', estado: 'A', clave: '', clave_confirmation: '' };

export default function Index({ name, basePath, users, currentId, search }) {
    const [query, setQuery] = useState(search);
    const [editing, setEditing] = useState(null);
    const [visible, setVisible] = useState(false);
    const [deactivating, setDeactivating] = useState(null);
    const [deactivationErrors, setDeactivationErrors] = useState([]);
    const [deactivationProcessing, setDeactivationProcessing] = useState(false);
    const form = useForm(initial);

    useEffect(() => setQuery(search), [search]);

    function open(user = null) {
        setEditing(user);
        form.clearErrors();
        form.setData({ usuario: user?.usuario ?? '', name: user?.name ?? '', email: user?.email ?? '', estado: user?.estado ?? 'A', clave: '', clave_confirmation: '' });
        setVisible(true);
    }

    function submit(event) {
        event.preventDefault();
        const options = { onSuccess: () => setVisible(false), onFinish: () => form.reset('clave', 'clave_confirmation') };
        if (editing) form.patch(`${basePath}/usuarios/${editing.id}`, options);
        else form.post(`${basePath}/usuarios`, options);
    }

    function deactivate() {
        setDeactivationProcessing(true);
        setDeactivationErrors([]);
        router.patch(`${basePath}/usuarios/${deactivating.id}`, { estado: 'I' }, {
            preserveScroll: true,
            onSuccess: () => setDeactivating(null),
            onError: (errors) => setDeactivationErrors(Object.values(errors)),
            onFinish: () => setDeactivationProcessing(false),
        });
    }

    return <PanelLayout name={name} basePath={basePath} current="usuarios">
        <Head title="Usuarios del panel" />
        <section className="hero"><h1>Usuarios del panel</h1><p>Todos los usuarios activos tienen acceso de administración.</p></section>
        <div className="toolbar">
            <form className="flex min-w-0 flex-[1_1_25rem] flex-wrap items-center gap-2.5" onSubmit={(event) => { event.preventDefault(); router.get(`${basePath}/usuarios`, { q: query }, { preserveState: true }); }}>
                <label className="sr-only" htmlFor="buscar-usuario">Buscar por usuario o nombre</label>
                <input id="buscar-usuario" type="search" className={`${formControlClassName} max-w-[300px] min-w-0 flex-[1_1_12rem]`} maxLength={100} value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Buscar por usuario o nombre" />
                <button className="secondary-button" type="submit">Buscar</button>
                {search && <button className="secondary-button" type="button" onClick={() => { setQuery(''); router.get(`${basePath}/usuarios`, {}, { preserveState: true }); }}>Limpiar</button>}
            </form>
            <button className="primary-button" type="button" onClick={() => open()}><Icon name="plus" className="size-4 shrink-0" />Nuevo usuario</button>
        </div>
        {visible && <Modal title={editing ? 'Editar usuario' : 'Nuevo usuario'} onClose={() => { if (!form.processing) { form.reset('clave', 'clave_confirmation'); setVisible(false); } }}><ValidatedForm form={form} className="grid gap-4" onSubmit={submit}>
            <p className={formHintClassName}>Los campos marcados con * son obligatorios.</p>
            <fieldset className="form-section"><legend>Datos del usuario</legend>
            <div><label className={formLabelClassName} htmlFor="usuario">Usuario</label><ValidatedControl name="usuario" id="usuario" required minLength={3} maxLength={15} readOnly={!!editing} value={form.data.usuario} onChange={(e) => form.setData('usuario', e.target.value)} /><ValidationError name="usuario" /></div>
            <div><label className={formLabelClassName} htmlFor="name">Nombre</label><ValidatedControl name="name" id="name" required minLength={2} maxLength={255} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /><ValidationError name="name" /></div>
            <div><label className={formLabelClassName} htmlFor="user-email">Correo electrónico (opcional)</label><ValidatedControl name="email" id="user-email" type="email" autoComplete="email" maxLength={255} value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /><ValidationError name="email" /></div>
            <div><label className={formLabelClassName} htmlFor="estado">Estado</label><ValidatedControl as="select" name="estado" id="estado" value={form.data.estado} onChange={(e) => form.setData('estado', e.target.value)} required><option value="A">Activo</option><option value="I">Inactivo</option></ValidatedControl><ValidationError name="estado" /></div>
            </fieldset>
            <fieldset className="form-section"><legend>Contraseña</legend>
            <div><label className={formLabelClassName} htmlFor="clave">{editing ? 'Nueva contraseña (opcional)' : 'Contraseña'}</label><ValidatedControl name="clave" id="clave" type="password" autoComplete="new-password" required={!editing} minLength={12} value={form.data.clave} onChange={(e) => form.setData('clave', e.target.value)} /><small className={formHintClassName}>Entre 12 caracteres y 72 bytes.</small><ValidationError name="clave" /></div>
            <div><label className={formLabelClassName} htmlFor="clave_confirmation">Confirmar contraseña</label><ValidatedControl name="clave_confirmation" id="clave_confirmation" type="password" autoComplete="new-password" required={!editing || !!form.data.clave} value={form.data.clave_confirmation} onChange={(e) => form.setData('clave_confirmation', e.target.value)} /><ValidationError name="clave_confirmation" /></div>
            </fieldset>
            {editing?.id === currentId && <p className="text-sm">Si desactivas tu usuario o cambias su contraseña, se cerrará tu sesión.</p>}
            <div className="mt-1 flex flex-wrap justify-end gap-2.5"><button className="secondary-button gap-2" type="button" disabled={form.processing} onClick={() => { form.reset('clave', 'clave_confirmation'); setVisible(false); }}><Icon name="close" className="size-4 shrink-0" />Cancelar</button><button className="primary-button gap-2" type="submit" disabled={form.processing}><Icon name="save" className="size-4 shrink-0" />Guardar</button></div>
        </ValidatedForm></Modal>}
        {deactivating && <Modal title="Inactivar usuario" onClose={() => { if (!deactivationProcessing) setDeactivating(null); }}>
            <p className="confirm-message">¿Deseas inactivar a {deactivating.usuario}?{deactivating.id === currentId && ' Se cerrará tu sesión.'}</p>
            {deactivationErrors.map((error, index) => <p className={formErrorClassName} role="alert" key={index}>{error}</p>)}
            <div className="confirm-actions">
                <button className="secondary-button" type="button" disabled={deactivationProcessing} onClick={() => setDeactivating(null)}>Cancelar</button>
                <button className="danger-button" type="button" disabled={deactivationProcessing} onClick={deactivate}>{deactivationProcessing ? 'Inactivando…' : 'Sí, inactivar'}</button>
            </div>
        </Modal>}
        <section className="table-card"><div className="table-scroll"><table className="responsive-table"><thead><tr><th>Usuario</th><th>Nombre</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
            {users.data.map((user) => <tr key={user.id}><td data-label="Usuario">{user.usuario}</td><td data-label="Nombre">{user.name}</td><td data-label="Estado"><StatusBadge status={user.estado} /></td><td data-label="Acciones"><div className="table-actions"><button aria-label="Editar usuario" title="Editar" className="secondary-button table-action" type="button" onClick={() => open(user)}><Icon name="edit" className="size-4" /></button>{user.estado === 'A' && <button aria-label={`Inactivar usuario ${user.usuario}`} title="Inactivar" className="secondary-button table-action" type="button" onClick={() => { setDeactivationErrors([]); setDeactivating(user); }}><Icon name="power" className="size-4" /></button>}{user.id !== currentId && <DeleteButton url={`${basePath}/usuarios/${user.id}`} label="este usuario" />}</div></td></tr>)}
        </tbody></table></div>{users.data.length === 0 && (users.total > 0 ? <EmptyState message="No hay usuarios en esta página." /> : search ? <EmptyState message="No se encontraron usuarios para esta búsqueda." /> : <EmptyState message="Aún no hay usuarios registrados." actionLabel="Crear primer usuario" onAction={() => open()} />)}
            <div className="pagination"><span>{users.total} usuarios · Página {users.current_page} de {users.last_page}</span><div>
                <button className="secondary-button" disabled={users.current_page <= 1} onClick={() => router.get(`${basePath}/usuarios`, { q: search, page: users.current_page - 1 })}>Anterior</button>
                <button className="secondary-button" disabled={users.current_page >= users.last_page} onClick={() => router.get(`${basePath}/usuarios`, { q: search, page: users.current_page + 1 })}>Siguiente</button>
            </div></div>
        </section>
    </PanelLayout>;
}
