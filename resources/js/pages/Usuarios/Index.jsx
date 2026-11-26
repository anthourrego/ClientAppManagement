import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import DeleteButton from '../../components/DeleteButton';
import Icon from '../../components/Icon';
import Modal from '../../components/Modal';
import StatusBadge from '../../components/StatusBadge';

const initial = { usuario: '', name: '', estado: 'A', clave: '', clave_confirmation: '' };

export default function Index({ name, basePath, users, currentId, flash }) {
    const [editing, setEditing] = useState(null);
    const [visible, setVisible] = useState(false);
    const [deactivating, setDeactivating] = useState(null);
    const [deactivationErrors, setDeactivationErrors] = useState([]);
    const [deactivationProcessing, setDeactivationProcessing] = useState(false);
    const form = useForm(initial);

    function open(user = null) {
        setEditing(user);
        form.clearErrors();
        form.setData({ usuario: user?.usuario ?? '', name: user?.name ?? '', estado: user?.estado ?? 'A', clave: '', clave_confirmation: '' });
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
        <section className="hero"><span className="eyebrow">ADMINISTRACIÓN</span><h1>Usuarios del panel</h1><p>Todos los usuarios activos tienen acceso de administración.</p></section>
        {flash?.success && <p className="success-message" role="status">{flash.success}</p>}
        <div className="toolbar"><button className="primary-button" type="button" onClick={() => open()}><Icon name="plus" className="size-4 shrink-0" />Nuevo usuario</button></div>
        {visible && <Modal title={editing ? 'Editar usuario' : 'Nuevo usuario'} onClose={() => { if (!form.processing) { form.reset('clave', 'clave_confirmation'); setVisible(false); } }}><form className="client-form" onSubmit={submit}>
            <div><label htmlFor="usuario">Usuario</label><input id="usuario" required minLength={3} maxLength={15} readOnly={!!editing} value={form.data.usuario} onChange={(e) => form.setData('usuario', e.target.value)} />{form.errors.usuario && <p className="error" role="alert">{form.errors.usuario}</p>}</div>
            <div><label htmlFor="name">Nombre</label><input id="name" required minLength={2} maxLength={255} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />{form.errors.name && <p className="error" role="alert">{form.errors.name}</p>}</div>
            <div><label htmlFor="estado">Estado</label><select id="estado" value={form.data.estado} onChange={(e) => form.setData('estado', e.target.value)} required><option value="A">Activo</option><option value="I">Inactivo</option></select>{form.errors.estado && <p className="error" role="alert">{form.errors.estado}</p>}</div>
            <div><label htmlFor="clave">{editing ? 'Nueva contraseña (opcional)' : 'Contraseña'}</label><input id="clave" type="password" autoComplete="new-password" required={!editing} minLength={12} value={form.data.clave} onChange={(e) => form.setData('clave', e.target.value)} /><small>Entre 12 caracteres y 72 bytes.</small>{form.errors.clave && <p className="error" role="alert">{form.errors.clave}</p>}</div>
            <div><label htmlFor="clave_confirmation">Confirmar contraseña</label><input id="clave_confirmation" type="password" autoComplete="new-password" required={!editing || !!form.data.clave} value={form.data.clave_confirmation} onChange={(e) => form.setData('clave_confirmation', e.target.value)} /></div>
            {editing?.id === currentId && <p>Si desactivas tu usuario o cambias su contraseña, se cerrará tu sesión.</p>}
            <div className="form-actions"><button className="secondary-button" type="button" disabled={form.processing} onClick={() => { form.reset('clave', 'clave_confirmation'); setVisible(false); }}><Icon name="close" className="size-4 shrink-0" />Cancelar</button><button className="primary-button" type="submit" disabled={form.processing}><Icon name="save" className="size-4 shrink-0" />Guardar</button></div>
        </form></Modal>}
        {deactivating && <Modal title="Inactivar usuario" onClose={() => { if (!deactivationProcessing) setDeactivating(null); }}>
            <p className="confirm-message">¿Deseas inactivar a {deactivating.usuario}?{deactivating.id === currentId && ' Se cerrará tu sesión.'}</p>
            {deactivationErrors.map((error, index) => <p className="error" role="alert" key={index}>{error}</p>)}
            <div className="confirm-actions">
                <button className="secondary-button" type="button" disabled={deactivationProcessing} onClick={() => setDeactivating(null)}>Cancelar</button>
                <button className="danger-button" type="button" disabled={deactivationProcessing} onClick={deactivate}>{deactivationProcessing ? 'Inactivando…' : 'Sí, inactivar'}</button>
            </div>
        </Modal>}
        <section className="table-card"><div className="table-scroll"><table><thead><tr><th>Usuario</th><th>Nombre</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
            {users.data.map((user) => <tr key={user.id}><td>{user.usuario}</td><td>{user.name}</td><td><StatusBadge status={user.estado} /></td><td><div className="table-actions"><button aria-label="Editar usuario" title="Editar" className="secondary-button table-action" type="button" onClick={() => open(user)}><Icon name="edit" className="size-4" /></button>{user.estado === 'A' && <button aria-label={`Inactivar usuario ${user.usuario}`} title="Inactivar" className="secondary-button table-action" type="button" onClick={() => { setDeactivationErrors([]); setDeactivating(user); }}><Icon name="power" className="size-4" /></button>}{user.id !== currentId && <DeleteButton url={`${basePath}/usuarios/${user.id}`} label="este usuario" />}</div></td></tr>)}
        </tbody></table></div>{users.data.length === 0 && <p className="empty-state">No hay usuarios.</p>}
            <div className="pagination"><span>{users.total} usuarios · Página {users.current_page} de {users.last_page}</span><div>
                <button className="secondary-button" disabled={users.current_page <= 1} onClick={() => router.get(`${basePath}/usuarios`, { page: users.current_page - 1 })}>Anterior</button>
                <button className="secondary-button" disabled={users.current_page >= users.last_page} onClick={() => router.get(`${basePath}/usuarios`, { page: users.current_page + 1 })}>Siguiente</button>
            </div></div>
        </section>
    </PanelLayout>;
}
