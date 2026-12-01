import { Head, Link, router, useForm, useHttp } from '@inertiajs/react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import PanelLayout from '../../components/PanelLayout';
import AssignmentModulesModal from '../../components/AssignmentModulesModal';
import DeleteButton from '../../components/DeleteButton';
import EmptyState from '../../components/EmptyState';
import Icon from '../../components/Icon';
import Modal from '../../components/Modal';
import StatusBadge from '../../components/StatusBadge';
import ValidatedForm, { ValidatedControl, ValidationError } from '../../components/ValidatedForm';
import { formControlClassName, formErrorClassName, formHintClassName, formLabelClassName } from '../../components/formStyles';

const initial = { ClienteId: '', AplicativoId: [], Proveedor: 'Prosof', Usuario: '', Clave: '', ClaveOrigenId: '', BaseDatos: '', DriverDB: 'sqlsrv', HostDB: '', Estado: 'A', NumUsuLic: '', ClaveAPI: '', IcodeWubook: '' };
const connectionFields = ['Proveedor', 'Usuario', 'Clave', 'ClaveOrigenId', 'BaseDatos', 'DriverDB', 'HostDB', 'ClaveAPI', 'IcodeWubook'];
const proveedores = ['Prosof', 'Qualas'];
const controladores = [{ value: 'sqlsrv', label: 'SQL Server' }, { value: 'mysql', label: 'MySQL' }];
const fieldGroups = [
    ['Conexión de base de datos', [
        ['DriverDB', 'Controlador de base de datos', 30],
        ['Proveedor', 'Proveedor', 80],
        ['Usuario', 'Usuario de base de datos', 50],
        ['Clave', 'Contraseña de base de datos', 50, 'password'],
        ['BaseDatos', 'Base de datos', 80],
        ['HostDB', 'Servidor de base de datos', 30],
    ]],
    ['Licencias e integración', [
        ['NumUsuLic', 'Número de licencias', null, 'number'],
        ['ClaveAPI', 'Clave API', 200, 'password'],
        ['IcodeWubook', 'Código Wubook', null, 'number'],
    ]],
];

function ModuleActionButton({ onClick }) {
    const button = useRef(null);
    const tooltip = useRef(null);
    const [hovered, setHovered] = useState(false);
    const [focused, setFocused] = useState(false);
    const [dismissed, setDismissed] = useState(false);
    const [position, setPosition] = useState(null);
    const showTooltip = (hovered || focused) && !dismissed;

    useLayoutEffect(() => {
        if (!showTooltip) return;

        function positionTooltip() {
            const anchor = button.current.getBoundingClientRect();
            const tip = tooltip.current.getBoundingClientRect();
            const left = Math.max(8, Math.min(anchor.left + anchor.width / 2 - tip.width / 2, window.innerWidth - tip.width - 8));
            const top = anchor.top >= tip.height + 8 ? anchor.top - tip.height : anchor.bottom;
            setPosition({ left, top });
        }

        function dismissOnEscape(event) {
            if (event.key === 'Escape') setDismissed(true);
        }

        positionTooltip();
        window.addEventListener('resize', positionTooltip);
        document.addEventListener('scroll', positionTooltip, true);
        document.addEventListener('keydown', dismissOnEscape);
        return () => {
            window.removeEventListener('resize', positionTooltip);
            document.removeEventListener('scroll', positionTooltip, true);
            document.removeEventListener('keydown', dismissOnEscape);
        };
    }, [showTooltip]);

    return <>
        <button ref={button} aria-label="Administrar módulos" className="secondary-button table-action" type="button"
            onMouseEnter={() => { setHovered(true); setDismissed(false); }}
            onMouseLeave={(event) => { if (!tooltip.current?.contains(event.relatedTarget)) setHovered(false); }}
            onFocus={() => { setFocused(true); setDismissed(false); }}
            onBlur={() => setFocused(false)}
            onClick={() => { setDismissed(true); onClick(); }}>
            <Icon name="modules" className="size-4" />
        </button>
        {showTooltip && createPortal(<span ref={tooltip} aria-hidden="true" className="fixed z-50 rounded-md bg-slate-800 px-3 py-1.5 text-xs font-semibold whitespace-nowrap text-white shadow-lg" style={{ left: position?.left ?? 0, top: position?.top ?? 0, visibility: position ? 'visible' : 'hidden' }}
            onMouseLeave={(event) => { if (!button.current?.contains(event.relatedTarget)) setHovered(false); }}>
            Administrar módulos
        </span>, document.body)}
    </>;
}

export default function Index({ name, basePath, assignments, clientes, aplicativos, aplicativosFiltro, filters, clienteFiltrado }) {
    const [editing, setEditing] = useState(null);
    const [visible, setVisible] = useState(false);
    const [passwordVisible, setPasswordVisible] = useState(false);
    const [moduleAssignment, setModuleAssignment] = useState(null);
    const [moduleCounts, setModuleCounts] = useState({});
    const [search, setSearch] = useState(filters.q ?? '');
    const [loadingConnection, setLoadingConnection] = useState(false);
    const [connectionError, setConnectionError] = useState('');
    const [connectionOrigin, setConnectionOrigin] = useState(null);
    const [testResult, setTestResult] = useState(null);
    const testVersion = useRef(0);
    const form = useForm(initial);
    const connectionTest = useHttp({});
    const query = new URLSearchParams(filters).toString();
    const querySuffix = query ? `?${query}` : '';
    const ingresosQuery = new URLSearchParams({ ...filters, ...(assignments.current_page > 1 ? { pagina_asignaciones: assignments.current_page } : {}) }).toString();

    useEffect(() => {
        setModuleCounts({});
    }, [assignments]);

    useEffect(() => {
        testVersion.current += 1;
        connectionTest.cancel();
        setTestResult(null);
    }, [visible, editing, form.data.ClienteId, form.data.ClaveOrigenId, form.data.DriverDB, form.data.HostDB, form.data.BaseDatos, form.data.Usuario, form.data.Clave]);

    useEffect(() => () => {
        testVersion.current += 1;
        connectionTest.cancel();
    }, []);

    useEffect(() => {
        if (!visible || editing) return;

        const controller = new AbortController();
        setConnectionOrigin(null);
        setConnectionError('');
        form.setData((data) => ({ ...data, ...Object.fromEntries(connectionFields.map((key) => [key, initial[key]])) }));
        form.clearErrors(...connectionFields);
        if (!form.data.ClienteId) {
            setLoadingConnection(false);
            return () => controller.abort();
        }

        setLoadingConnection(true);
        fetch(`${basePath}/clientes/${encodeURIComponent(form.data.ClienteId)}/ultima-conexion`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        }).then((response) => {
            if (!response.ok) throw new Error('No se pudo cargar la conexión.');
            return response.json();
        }).then(({ connection }) => {
            if (controller.signal.aborted || !connection) return;
            setConnectionOrigin(connection);
            form.setData((data) => ({
                ...data,
                ...Object.fromEntries(['Proveedor', 'Usuario', 'BaseDatos', 'DriverDB', 'HostDB'].map((key) => [key, connection[key] ?? ''])),
                ClaveOrigenId: connection.TieneClave ? connection.AplicativoClienteId : '',
            }));
        }).catch(() => {
            if (!controller.signal.aborted) setConnectionError('No se pudo cargar la última conexión. Puedes ingresarla manualmente.');
        }).finally(() => {
            if (!controller.signal.aborted) setLoadingConnection(false);
        });

        return () => controller.abort();
    }, [visible, editing, form.data.ClienteId, basePath]);

    function open(item = null) {
        setEditing(item);
        setPasswordVisible(false);
        setLoadingConnection(false);
        setConnectionError('');
        setConnectionOrigin(null);
        form.clearErrors();
        form.setData(Object.fromEntries(Object.keys(initial).map((key) => [
            key,
            key === 'AplicativoId' ? [] : key === 'Clave' || key === 'ClaveAPI' ? '' : (item && (key === 'Estado' || key === 'DriverDB' || key === 'Proveedor') ? (item[key] ?? '') : (item?.[key] ?? (key === 'ClienteId' && clienteFiltrado?.Estado === 'A' ? String(clienteFiltrado.ClienteId) : initial[key]))),
        ])));
        setVisible(true);
    }

    function submit(event) {
        event.preventDefault();
        const options = { onSuccess: () => setVisible(false), onFinish: () => { form.reset('Clave', 'ClaveAPI'); setPasswordVisible(false); } };
        if (editing) form.patch(`${basePath}/asignaciones/${editing.AplicativoClienteId}${querySuffix}`, options);
        else form.post(`${basePath}/asignaciones${querySuffix}`, options);
    }

    function testConnection() {
        const version = ++testVersion.current;
        let cancelled = false;
        let handled = false;
        setTestResult(null);
        connectionTest.transform(() => ({
            ClienteId: editing?.ClienteId || form.data.ClienteId,
            OrigenId: editing?.AplicativoClienteId || form.data.ClaveOrigenId,
            DriverDB: form.data.DriverDB,
            HostDB: form.data.HostDB,
            BaseDatos: form.data.BaseDatos,
            Usuario: form.data.Usuario,
            Clave: form.data.Clave,
        }));
        connectionTest.post(`${basePath}/asignaciones/probar-conexion`, {
            onSuccess: ({ message }) => {
                if (version === testVersion.current) setTestResult({ success: true, message });
            },
            onError: (errors) => {
                if (version === testVersion.current) setTestResult({ success: false, message: errors.conexion || errors.Clave || errors.HostDB || errors.BaseDatos || errors.DriverDB || errors.Usuario || 'Verifica los datos de conexión ingresados.' });
            },
            onCancel: () => { cancelled = true; },
            onHttpException: (response) => {
                handled = true;
                if (version === testVersion.current) setTestResult({ success: false, message: response.status === 429 ? 'Demasiados intentos. Espera un momento y vuelve a probar.' : 'No se pudo realizar la prueba. Verifica tu sesión e inténtalo nuevamente.' });
            },
        }).catch(() => {
            if (!cancelled && !handled && version === testVersion.current) setTestResult({ success: false, message: 'No se pudo realizar la prueba. Verifica tu conexión e inténtalo nuevamente.' });
        });
    }

    function applyFilters(event) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const next = Object.fromEntries([...data.entries()].filter(([, value]) => value.trim() !== ''));
        if (filters.cliente) next.cliente = filters.cliente;
        router.get(`${basePath}/asignaciones`, next);
    }

    return (
        <PanelLayout name={name} basePath={basePath} current="asignaciones" wide>
            <Head title="Asignaciones" />
            <section className="hero"><span className="eyebrow">ADMINISTRACIÓN</span><h1>Asignaciones</h1><p>{clienteFiltrado ? `Asignaciones de ${clienteFiltrado.Nombre || clienteFiltrado.Nit || clienteFiltrado.ClienteId}.` : 'Relaciona clientes con sus aplicativos y habilita sus módulos.'}</p></section>
            <div className="toolbar"><button className="primary-button" type="button" onClick={() => open()}><Icon name="plus" className="size-4 shrink-0" />Nueva asignación</button></div>
            {clienteFiltrado && <div className="flex flex-wrap gap-2"><Link className="secondary-button" href={`${basePath}/clientes`}>Volver a clientes</Link><Link className="secondary-button" href={`${basePath}/asignaciones`}>Ver todas las asignaciones</Link></div>}
            <form className="flex flex-wrap items-end gap-3" onSubmit={applyFilters}>
                <div className="min-w-0 flex-[1_1_12rem]"><label className={formLabelClassName} htmlFor="buscar-asignacion">Cliente o NIT</label><input id="buscar-asignacion" name="q" className={formControlClassName} maxLength={100} value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Buscar cliente o NIT" /></div>
                <div className="min-w-0 flex-[1_1_12rem]"><label className={formLabelClassName} htmlFor="filtro-aplicativo">Aplicativo</label><select id="filtro-aplicativo" name="aplicativo" className={formControlClassName} defaultValue={filters.aplicativo ?? ''}><option value="">Todos los aplicativos</option>{aplicativosFiltro.map((app) => <option key={app.AplicativoId} value={app.AplicativoId}>{app.Nombre || app.AplicativoId}{app.Estado !== 'A' ? ' (inactivo)' : ''}</option>)}</select></div>
                <div className="min-w-0 flex-[1_1_9rem]"><label className={formLabelClassName} htmlFor="filtro-estado">Estado</label><select id="filtro-estado" name="estado" className={formControlClassName} defaultValue={filters.estado ?? ''}><option value="">Todos</option><option value="A">Activo</option><option value="I">Inactivo</option></select></div>
                <div className="flex max-w-full shrink-0 flex-wrap gap-3">
                    <button aria-label="Filtrar" title="Filtrar" className="secondary-button table-action" type="submit"><Icon name="filter" className="size-5" /></button>
                    <Link aria-label="Limpiar filtros" title="Limpiar filtros" className="secondary-button table-action" href={`${basePath}/asignaciones${clienteFiltrado ? `?cliente=${encodeURIComponent(clienteFiltrado.ClienteId)}` : ''}`} onClick={() => setSearch('')}><Icon name="refresh" className="size-5" /></Link>
                </div>
            </form>
            {visible && <Modal title={editing ? 'Editar asignación' : 'Nueva asignación'} onClose={() => { if (!form.processing) { form.reset('Clave', 'ClaveAPI'); setVisible(false); } }}>
                {form.errors.asignacion && <p className={`${formErrorClassName} mb-4`} role="alert">{form.errors.asignacion}</p>}
                <ValidatedForm form={form} className="grid gap-4" onSubmit={submit}>
                    <p className={formHintClassName}>Los campos marcados con * son obligatorios.</p>
                    <fieldset className="form-section"><legend>Datos de la asignación</legend>
                    {editing ? <><div><span className={formLabelClassName}>Cliente</span><p className="text-sm">{editing.ClienteNombre || editing.ClienteId}</p></div><div><span className={formLabelClassName}>Aplicativo</span><p className="text-sm">{editing.AplicativoNombre || editing.AplicativoId}</p></div></> : <>
                        <div><label className={formLabelClassName} htmlFor="cliente">Cliente</label><ValidatedControl as="select" name="ClienteId" id="cliente" required value={form.data.ClienteId} onChange={(e) => form.setData('ClienteId', e.target.value)}><option value="">Seleccionar cliente</option>{clientes.map((c) => <option key={c.ClienteId} value={c.ClienteId}>{c.Nombre || c.Nit || c.ClienteId} {c.Nit ? `(${c.Nit})` : ''}</option>)}</ValidatedControl><ValidationError name="ClienteId" /></div>
                        <fieldset>
                            <legend className={formLabelClassName}>Aplicativos <span aria-hidden="true" className="text-[var(--form-error)]">*</span></legend>
                            <p className={formHintClassName}>Selecciona uno o más aplicativos. Todos usarán la misma configuración.</p>
                            <div className="mt-2 grid max-h-48 gap-1 overflow-y-auto rounded-md border border-[var(--input-border)] p-3">
                                {aplicativos.length === 0 && <p className={formHintClassName}>No hay aplicativos activos disponibles.</p>}
                                {aplicativos.map((app, index) => <label className="flex items-center gap-2 text-sm" key={app.AplicativoId}>
                                    <ValidatedControl type="checkbox" name="AplicativoId" value={app.AplicativoId} className="size-4 accent-prosof-olive" checked={form.data.AplicativoId.includes(app.AplicativoId)} required={index === 0 && form.data.AplicativoId.length === 0} onChange={(event) => {
                                        form.setData('AplicativoId', event.target.checked ? [...form.data.AplicativoId, app.AplicativoId] : form.data.AplicativoId.filter((id) => id !== app.AplicativoId));
                                        const errors = Object.keys(form.errors).filter((key) => key === 'AplicativoId' || key.startsWith('AplicativoId.'));
                                        if (errors.length) form.clearErrors(...errors);
                                    }} />
                                    {app.Nombre || app.AplicativoId}
                                </label>)}
                            </div>
                            <ValidationError name="AplicativoId" />
                            {Object.keys(form.errors).filter((key) => key.startsWith('AplicativoId.')).map((key) => <ValidationError key={key} name={key} />)}
                        </fieldset>
                    </>}
                    <div><label className={formLabelClassName} htmlFor="estado">Estado</label><ValidatedControl as="select" name="Estado" id="estado" required value={form.data.Estado} onChange={(e) => form.setData('Estado', e.target.value)}><option value="">Seleccionar estado</option><option value="A">Activo</option><option value="I">Inactivo</option></ValidatedControl><ValidationError name="Estado" /></div>
                    </fieldset>
                    {loadingConnection && <p role="status">Cargando la última conexión del cliente…</p>}
                    {connectionError && <p className={formErrorClassName} role="alert">{connectionError}</p>}
                    {connectionOrigin && <p className={formHintClassName} role="status">Datos de conexión precargados de {connectionOrigin.AplicativoNombre || connectionOrigin.AplicativoId}. Revísalos antes de guardar.</p>}
                    <div className="grid gap-4">{fieldGroups.map(([group, fields]) => <fieldset className="form-section" key={group} disabled={loadingConnection && group === 'Conexión de base de datos'}><legend>{group}</legend>
                        {fields.map(([key, title, maxLength, type]) => <div key={key}><label className={formLabelClassName} htmlFor={key}>{title}{key === 'Clave' && !editing?.TieneClave && !form.data.ClaveOrigenId && <span aria-hidden="true" className="text-[var(--form-error)]"> *</span>}</label>
                            {key === 'Proveedor' ? <ValidatedControl as="select" name={key} id={key} required value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)}>
                                <option value="">Seleccionar proveedor</option>
                                {form.data.Proveedor && !proveedores.includes(form.data.Proveedor) && <option value={form.data.Proveedor}>{form.data.Proveedor} (valor actual)</option>}
                                {proveedores.map((proveedor) => <option key={proveedor} value={proveedor}>{proveedor}</option>)}
                            </ValidatedControl> : key === 'DriverDB' ? <ValidatedControl as="select" name={key} id={key} required value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)}>
                                <option value="">Seleccionar controlador</option>
                                {form.data.DriverDB && !controladores.some((controlador) => controlador.value === form.data.DriverDB) && <option value={form.data.DriverDB}>{form.data.DriverDB} (valor actual)</option>}
                                {controladores.map((controlador) => <option key={controlador.value} value={controlador.value}>{controlador.label}</option>)}
                            </ValidatedControl> : key === 'Clave' ? <div className="relative flex items-center">
                                <ValidatedControl name={key} id={key} type={passwordVisible ? 'text' : 'password'} required={!editing?.TieneClave && !form.data.ClaveOrigenId} autoComplete="new-password" maxLength={maxLength} className={`${formControlClassName} pr-12`} value={form.data[key]} onChange={(e) => {
                                    const value = e.target.value;
                                    form.setData((data) => ({ ...data, Clave: value, ClaveOrigenId: value ? '' : data.ClaveOrigenId }));
                                    if (value) form.clearErrors('ClaveOrigenId');
                                }} />
                                <button className="absolute right-1 grid size-10 place-items-center rounded-lg text-[var(--muted)] hover:bg-[var(--control-hover)]" type="button" aria-label={passwordVisible ? 'Ocultar contraseña' : 'Mostrar contraseña'} title={passwordVisible ? 'Ocultar contraseña' : 'Mostrar contraseña'} onClick={() => setPasswordVisible(!passwordVisible)}><Icon name={passwordVisible ? 'eyeOff' : 'eye'} /></button>
                            </div> : <ValidatedControl name={key} id={key} type={type || 'text'} required={key !== 'ClaveAPI' && key !== 'IcodeWubook'} autoComplete={type === 'password' ? 'new-password' : undefined} maxLength={maxLength || undefined} min={type === 'number' ? (key === 'NumUsuLic' ? 1 : -2147483648) : undefined} max={type === 'number' ? 2147483647 : undefined} step={type === 'number' ? 1 : undefined} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />}
                            {editing && (key === 'ClaveAPI' || (key === 'Clave' && editing.TieneClave)) && <small className={formHintClassName}>Dejar vacío para conservar el valor actual.</small>}
                            {!editing && key === 'Clave' && form.data.ClaveOrigenId && <small className={formHintClassName}>Se reutilizará la contraseña anterior. Ingresa otra para reemplazarla.</small>}
                            <ValidationError name={key} />
                            {key === 'Clave' && <ValidationError name="ClaveOrigenId" />}
                        </div>)}
                        {group === 'Conexión de base de datos' && <>
                            <button className="secondary-button justify-self-start gap-2" type="button" disabled={connectionTest.processing || form.processing || loadingConnection} onClick={testConnection}>
                                <Icon name="refresh" className="size-4 shrink-0" />{connectionTest.processing ? 'Probando conexión…' : 'Probar conexión'}
                            </button>
                            {testResult && <p className={`rounded-lg border-t-4 px-4 py-3 text-sm text-[var(--text)] shadow-sm ring-1 ring-[var(--border)] ${testResult.success ? 'border-t-prosof-olive bg-prosof-lime/20' : 'border-t-[var(--form-error)] bg-red-500/15'}`} role={testResult.success ? 'status' : 'alert'}>{testResult.message}</p>}
                        </>}
                    </fieldset>)}</div>
                    <div className="mt-1 flex flex-wrap justify-end gap-2.5"><button className="secondary-button gap-2" type="button" disabled={form.processing} onClick={() => { form.reset('Clave', 'ClaveAPI'); setVisible(false); }}><Icon name="close" className="size-4 shrink-0" />Cancelar</button><button className="primary-button gap-2" type="submit" disabled={form.processing || loadingConnection}><Icon name="save" className="size-4 shrink-0" />Guardar</button></div>
                </ValidatedForm>
            </Modal>}
            {moduleAssignment && <AssignmentModulesModal assignment={moduleAssignment} basePath={basePath} querySuffix={querySuffix} onClose={() => setModuleAssignment(null)} onModulesChanged={(modules) => setModuleCounts((counts) => ({ ...counts, [moduleAssignment.AplicativoClienteId]: { total: modules.length, enabled: modules.filter((module) => module.ModuloAccesoId).length } }))} />}
            <section className="table-card"><div className="table-scroll"><table className="responsive-table assignments-table"><thead><tr><th>Cliente</th><th>Aplicativo</th><th>Base de datos</th><th>Licencias</th><th>Módulos</th><th className="text-center">Sesiones activas</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
                {assignments.data.map((item) => <tr key={item.AplicativoClienteId}><td data-label="Cliente">{item.ClienteNombre || item.ClienteId}{item.ClienteNit && <small className={formHintClassName}>NIT: {item.ClienteNit}</small>}</td><td data-label="Aplicativo">{item.AplicativoNombre || item.AplicativoId}</td><td data-label="Base de datos">{item.BaseDatos || '—'}</td><td data-label="Licencias">{item.NumUsuLic ?? '—'}</td><td data-label="Módulos">{moduleCounts[item.AplicativoClienteId]?.enabled ?? item.ModulosHabilitados} de {moduleCounts[item.AplicativoClienteId]?.total ?? item.ModulosTotal} con acceso</td><td data-label="Sesiones activas" className="sm:text-center"><span className="text-center">{item.SesionesActivas}</span></td><td data-label="Estado"><StatusBadge status={item.Estado} /></td><td data-label="Acciones" className="max-[375px]:grid-cols-1!"><div className="inline-flex w-max items-center gap-2"><ModuleActionButton onClick={() => setModuleAssignment(item)} /><Link aria-label="Ver ingresos" title="Ver ingresos" className="secondary-button table-action" href={`${basePath}/asignaciones/${item.AplicativoClienteId}/ingresos${ingresosQuery ? `?${ingresosQuery}` : ''}`}><Icon name="login" className="size-4" /></Link><button aria-label="Editar asignación" title="Editar" className="secondary-button table-action" type="button" onClick={() => open(item)}><Icon name="edit" className="size-4" /></button><DeleteButton url={`${basePath}/asignaciones/${item.AplicativoClienteId}${querySuffix}`} label="esta asignación" /></div></td></tr>)}
            </tbody></table></div>{assignments.data.length === 0 && (assignments.total > 0 ? <EmptyState message="No hay asignaciones en esta página." /> : Object.keys(filters).length > 0 ? <EmptyState message="No se encontraron asignaciones con estos filtros." /> : <EmptyState message="Aún no hay asignaciones." actionLabel="Crear primera asignación" onAction={() => open()} />)}
                <div className="pagination"><span>{assignments.total} registros · Página {assignments.current_page} de {assignments.last_page}</span><div>
                    <button className="secondary-button" disabled={assignments.current_page <= 1} onClick={() => router.get(`${basePath}/asignaciones`, { ...filters, page: assignments.current_page - 1 })}>Anterior</button>
                    <button className="secondary-button" disabled={assignments.current_page >= assignments.last_page} onClick={() => router.get(`${basePath}/asignaciones`, { ...filters, page: assignments.current_page + 1 })}>Siguiente</button>
                </div></div>
            </section>
        </PanelLayout>
    );
}
