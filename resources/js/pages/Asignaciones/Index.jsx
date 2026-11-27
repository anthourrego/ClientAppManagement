import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import DeleteButton from '../../components/DeleteButton';
import EmptyState from '../../components/EmptyState';
import Icon from '../../components/Icon';
import Modal from '../../components/Modal';
import StatusBadge from '../../components/StatusBadge';
import { formControlClassName, formErrorClassName, formHintClassName, formLabelClassName } from '../../components/formStyles';

const initial = { ClienteId: '', AplicativoId: '', Proveedor: '', Usuario: '', Clave: '', BaseDatos: '', DriverDB: '', HostDB: '', Estado: 'A', NumUsuLic: '', ClaveAPI: '', IcodeWubook: '' };
const fieldGroups = [
    ['Conexión de base de datos', [
        ['Proveedor', 'Proveedor', 80],
        ['Usuario', 'Usuario de base de datos', 50],
        ['Clave', 'Contraseña de base de datos', 50, 'password'],
        ['BaseDatos', 'Base de datos', 80],
        ['DriverDB', 'Controlador de base de datos', 30],
        ['HostDB', 'Servidor de base de datos', 30],
    ]],
    ['Licencias e integración', [
        ['NumUsuLic', 'Número de licencias', null, 'number'],
        ['ClaveAPI', 'Clave API', 200, 'password'],
        ['IcodeWubook', 'Código Wubook', null, 'number'],
    ]],
];

export default function Index({ name, basePath, assignments, clientes, aplicativos, flash }) {
    const [editing, setEditing] = useState(null);
    const [visible, setVisible] = useState(false);
    const form = useForm(initial);

    function open(item = null) {
        setEditing(item);
        form.clearErrors();
        form.setData(Object.fromEntries(Object.keys(initial).map((key) => [
            key,
            key === 'Clave' || key === 'ClaveAPI' ? '' : (key === 'Estado' && item ? (item.Estado ?? '') : (item?.[key] ?? initial[key])),
        ])));
        setVisible(true);
    }

    function submit(event) {
        event.preventDefault();
        const options = { onSuccess: () => setVisible(false), onFinish: () => form.reset('Clave', 'ClaveAPI') };
        if (editing) form.patch(`${basePath}/asignaciones/${editing.AplicativoClienteId}`, options);
        else form.post(`${basePath}/asignaciones`, options);
    }

    return (
        <PanelLayout name={name} basePath={basePath} current="asignaciones">
            <Head title="Asignaciones" />
            <section className="hero"><span className="eyebrow">ADMINISTRACIÓN</span><h1>Asignaciones</h1><p>Relaciona clientes con sus aplicativos y habilita sus módulos.</p></section>
            {flash?.success && <p className="success-message" role="status">{flash.success}</p>}
            <div className="toolbar"><button className="primary-button" type="button" onClick={() => open()}><Icon name="plus" className="size-4 shrink-0" />Nueva asignación</button></div>
            {visible && <Modal title={editing ? 'Editar asignación' : 'Nueva asignación'} onClose={() => { if (!form.processing) { form.reset('Clave', 'ClaveAPI'); setVisible(false); } }}>
                {form.errors.asignacion && <p className={`${formErrorClassName} mb-4`} role="alert">{form.errors.asignacion}</p>}
                <form className="grid gap-4" onSubmit={submit}>
                    <p className={formHintClassName}>Los campos marcados con * son obligatorios.</p>
                    <fieldset className="form-section"><legend>Datos de la asignación</legend>
                    {editing ? <><div><span className={formLabelClassName}>Cliente</span><p className="text-sm">{editing.ClienteNombre || editing.ClienteId}</p></div><div><span className={formLabelClassName}>Aplicativo</span><p className="text-sm">{editing.AplicativoNombre || editing.AplicativoId}</p></div></> : <>
                        <div><label className={formLabelClassName} htmlFor="cliente">Cliente</label><select className={formControlClassName} id="cliente" required value={form.data.ClienteId} onChange={(e) => form.setData('ClienteId', e.target.value)}><option value="">Seleccionar cliente</option>{clientes.map((c) => <option key={c.ClienteId} value={c.ClienteId}>{c.Nombre || c.Nit || c.ClienteId} {c.Nit ? `(${c.Nit})` : ''}</option>)}</select>{form.errors.ClienteId && <p className={formErrorClassName} role="alert">{form.errors.ClienteId}</p>}</div>
                        <div><label className={formLabelClassName} htmlFor="aplicativo">Aplicativo</label><select className={formControlClassName} id="aplicativo" required value={form.data.AplicativoId} onChange={(e) => form.setData('AplicativoId', e.target.value)}><option value="">Seleccionar aplicativo</option>{aplicativos.map((a) => <option key={a.AplicativoId} value={a.AplicativoId}>{a.Nombre || a.AplicativoId}</option>)}</select>{form.errors.AplicativoId && <p className={formErrorClassName} role="alert">{form.errors.AplicativoId}</p>}</div>
                    </>}
                    <div><label className={formLabelClassName} htmlFor="estado">Estado</label><select className={formControlClassName} id="estado" required value={form.data.Estado} onChange={(e) => form.setData('Estado', e.target.value)}><option value="">Seleccionar estado</option><option value="A">Activo</option><option value="I">Inactivo</option></select>{form.errors.Estado && <p className={formErrorClassName} role="alert">{form.errors.Estado}</p>}</div>
                    </fieldset>
                    {fieldGroups.map(([group, fields]) => <fieldset className="form-section" key={group}><legend>{group}</legend>
                        {fields.map(([key, title, maxLength, type]) => <div key={key}><label className={formLabelClassName} htmlFor={key}>{title}</label>
                            <input className={formControlClassName} id={key} type={type || 'text'} autoComplete={type === 'password' ? 'new-password' : undefined} maxLength={maxLength || undefined} min={type === 'number' ? (key === 'NumUsuLic' ? 1 : -2147483648) : undefined} max={type === 'number' ? 2147483647 : undefined} step={type === 'number' ? 1 : undefined} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
                            {editing && type === 'password' && <small className={formHintClassName}>Dejar vacío para conservar el valor actual.</small>}
                            {form.errors[key] && <p className={formErrorClassName} role="alert">{form.errors[key]}</p>}
                        </div>)}
                    </fieldset>)}
                    <div className="mt-1 flex flex-wrap justify-end gap-2.5"><button className="secondary-button gap-2" type="button" disabled={form.processing} onClick={() => { form.reset('Clave', 'ClaveAPI'); setVisible(false); }}><Icon name="close" className="size-4 shrink-0" />Cancelar</button><button className="primary-button gap-2" type="submit" disabled={form.processing}><Icon name="save" className="size-4 shrink-0" />Guardar</button></div>
                </form>
            </Modal>}
            <section className="table-card"><div className="table-scroll"><table className="responsive-table"><thead><tr><th>Cliente</th><th>Aplicativo</th><th>Base de datos</th><th>Licencias</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
                {assignments.data.map((item) => <tr key={item.AplicativoClienteId}><td data-label="Cliente">{item.ClienteNombre || item.ClienteId}</td><td data-label="Aplicativo">{item.AplicativoNombre || item.AplicativoId}</td><td data-label="Base de datos">{item.BaseDatos || '—'}</td><td data-label="Licencias">{item.NumUsuLic ?? '—'}</td><td data-label="Estado"><StatusBadge status={item.Estado} /></td><td data-label="Acciones"><div className="table-actions"><button aria-label="Editar asignación" title="Editar" className="secondary-button table-action" type="button" onClick={() => open(item)}><Icon name="edit" className="size-4" /></button><Link aria-label="Administrar módulos" title="Módulos" className="secondary-button table-action" href={`${basePath}/asignaciones/${item.AplicativoClienteId}/modulos`}><Icon name="modules" className="size-4" /></Link><DeleteButton url={`${basePath}/asignaciones/${item.AplicativoClienteId}`} label="esta asignación" /></div></td></tr>)}
            </tbody></table></div>{assignments.data.length === 0 && (assignments.total > 0 ? <EmptyState message="No hay asignaciones en esta página." /> : <EmptyState message="Aún no hay asignaciones." actionLabel="Crear primera asignación" onAction={() => open()} />)}
                <div className="pagination"><span>{assignments.total} registros · Página {assignments.current_page} de {assignments.last_page}</span><div>
                    <button className="secondary-button" disabled={assignments.current_page <= 1} onClick={() => router.get(`${basePath}/asignaciones`, { page: assignments.current_page - 1 })}>Anterior</button>
                    <button className="secondary-button" disabled={assignments.current_page >= assignments.last_page} onClick={() => router.get(`${basePath}/asignaciones`, { page: assignments.current_page + 1 })}>Siguiente</button>
                </div></div>
            </section>
        </PanelLayout>
    );
}
