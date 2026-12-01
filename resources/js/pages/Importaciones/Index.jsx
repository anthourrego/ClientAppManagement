import { Head, useHttp } from '@inertiajs/react';
import { useState } from 'react';
import PanelLayout from '../../components/PanelLayout';
import Modal from '../../components/Modal';
import Icon from '../../components/Icon';
import ValidatedForm, { ValidatedControl, ValidationError } from '../../components/ValidatedForm';
import { formControlClassName, formErrorClassName, formHintClassName, formLabelClassName } from '../../components/formStyles';

const fields = [
    ['HostDB', 'Servidor o instancia de SQL Server', 'text', 255, 'servidor\\INSTANCIA,1433'],
    ['BaseDatos', 'Base de datos de origen', 'text', 128, 'GESTION_CONF_PROSOF'],
    ['Usuario', 'Usuario de base de datos', 'text', 128, ''],
    ['password', 'Contraseña de base de datos', 'password', 255, ''],
];

export default function Index({ name, basePath }) {
    const form = useHttp({ HostDB: '', BaseDatos: 'GESTION_CONF_PROSOF', Usuario: '', password: '' });
    const [preview, setPreview] = useState(null);
    const [result, setResult] = useState(null);
    const [confirming, setConfirming] = useState(false);
    const [requestError, setRequestError] = useState('');
    const [passwordVisible, setPasswordVisible] = useState(false);

    function update(name, value) {
        form.setData(name, value);
        form.clearErrors(name, 'conexion');
        setPreview(null);
        setResult(null);
        setRequestError('');
    }

    function send(path, onSuccess) {
        let handled = false;
        setRequestError('');
        form.clearErrors();
        form.post(`${basePath}${path}`, {
            onSuccess,
            onError: () => { handled = true; },
            onHttpException: (response) => {
                handled = true;
                setRequestError(response.status === 429 ? 'Demasiados intentos. Espera un momento y vuelve a intentarlo.' : 'No se pudo completar la operación. Verifica tu sesión e inténtalo nuevamente.');
            },
        }).catch(() => {
            if (!handled) setRequestError('Se perdió la conexión. Verifica el resultado en el destino antes de volver a importar.');
        });
    }

    function inspect(event) {
        event.preventDefault();
        setPreview(null);
        setResult(null);
        send('/importaciones/probar', (data) => setPreview(data));
    }

    function importData() {
        send('/importaciones', ({ tablas }) => {
            setResult(tablas);
            setPreview(null);
            form.reset('password');
            setPasswordVisible(false);
        });
        setConfirming(false);
    }

    return <PanelLayout name={name} basePath={basePath} current="importaciones">
        <Head title="Importar datos" />
        <section className="hero"><span className="eyebrow">ADMINISTRACIÓN</span><h1>Importar datos</h1><p>Importa manualmente las tablas de negocio desde otra base SQL Server.</p></section>
        <section className="table-card">
            <h2>Conexión de origen</h2>
            <p className={formHintClassName}>Usa una cuenta de solo lectura y un certificado confiable. La contraseña no se guarda.</p>
            <p className={formHintClassName}>La importación conserva aplicativos y módulos existentes, reasigna los ID ocupados, detiene otros conflictos y bloquea temporalmente las tablas de origen y destino. Realiza un respaldo antes de continuar.</p>
            <ValidatedForm form={form} onSubmit={inspect} className="mt-4 grid max-w-2xl gap-4">
                {fields.map(([key, label, type, maxLength, placeholder]) => <div key={key}>
                    <label className={formLabelClassName} htmlFor={`import-${key}`}>{label}{key === 'password' && <span aria-hidden="true" className="text-[var(--form-error)]"> *</span>}</label>
                    {key === 'password' ? <div className="relative flex items-center">
                        <ValidatedControl id={`import-${key}`} name={key} type={passwordVisible ? 'text' : 'password'} maxLength={maxLength} autoComplete="new-password" className={`${formControlClassName} pr-12`} required disabled={form.processing} value={form.data[key]} onChange={(event) => update(key, event.target.value)} />
                        <button className="absolute right-1 grid size-10 place-items-center rounded-lg text-[var(--muted)] hover:bg-[var(--control-hover)]" type="button" aria-label={passwordVisible ? 'Ocultar contraseña' : 'Mostrar contraseña'} title={passwordVisible ? 'Ocultar contraseña' : 'Mostrar contraseña'} disabled={form.processing} onClick={() => setPasswordVisible(!passwordVisible)}><Icon name={passwordVisible ? 'eyeOff' : 'eye'} /></button>
                    </div> : <ValidatedControl id={`import-${key}`} name={key} type={type} maxLength={maxLength} placeholder={placeholder} autoComplete="off" autoFocus={key === 'HostDB'} required disabled={form.processing} value={form.data[key]} onChange={(event) => update(key, event.target.value)} />}
                    <ValidationError name={key} />
                </div>)}
                <ValidationError name="conexion" />
                {requestError && <p className={formErrorClassName} role="alert">{requestError}</p>}
                <div className="flex flex-wrap gap-3">
                    <button className="secondary-button" type="submit" disabled={form.processing}>{form.processing ? 'Procesando…' : 'Validar conexión y estructura'}</button>
                    <button className="primary-button" type="button" disabled={!preview || preview.duplicados_origen.total > 0 || preview.duplicados_clientes.nits > 0 || form.processing} onClick={() => setConfirming(true)}>Importar datos</button>
                </div>
            </ValidatedForm>
        </section>
        {preview && <>
            <section className="table-card"><h2>Registros en el origen</h2><p className={formHintClassName}>Los datos pueden cambiar después de esta revisión. Se comprobarán nuevamente durante la importación.</p><div className="table-scroll"><table className="responsive-table"><thead><tr><th>Tabla</th><th>Registros</th></tr></thead><tbody>
                {Object.entries(preview.tablas).map(([table, count]) => <tr key={table}><td data-label="Tabla">{table}</td><td data-label="Registros">{count}</td></tr>)}
            </tbody></table></div></section>
            <section className="table-card"><h2>NIT duplicados en el origen</h2>
                {preview.duplicados_origen.total === 0 ? <p role="status">No se encontraron NIT repetidos en la tabla Cliente del origen.</p> : <>
                    <p className={formErrorClassName} role="alert">Se encontraron {preview.duplicados_origen.total} clientes con {preview.duplicados_origen.grupos} NIT repetidos en el origen. Resuélvelos y valida nuevamente antes de importar.</p>
                    {preview.duplicados_origen.total > preview.duplicados_origen.registros.length && <p className={formHintClassName}>Se muestran los primeros {preview.duplicados_origen.registros.length} clientes.</p>}
                    <div className="table-scroll"><table className="responsive-table"><thead><tr><th>ID</th><th>NIT</th><th>Nombre</th><th>Clientes con el mismo NIT</th></tr></thead><tbody>
                        {preview.duplicados_origen.registros.map((row) => <tr key={row.ClienteId}><td data-label="ID">{row.ClienteId}</td><td data-label="NIT">{row.Nit ?? 'Sin NIT (NULL)'}</td><td data-label="Nombre">{row.Nombre || 'Sin nombre'}</td><td data-label="Clientes con el mismo NIT">{row.cantidad}</td></tr>)}
                    </tbody></table></div>
                </>}
                <p className={formHintClassName}>Los NIT nulos repetidos también impiden la importación.</p>
            </section>
            <section className="table-card"><h2>Coincidencias con el destino</h2>
                {preview.duplicados_clientes.total === 0 ? <p role="status">No se encontraron coincidencias de identificador o NIT entre origen y destino.</p> : <>
                    <p className={preview.duplicados_clientes.nits > 0 ? formErrorClassName : formHintClassName} role={preview.duplicados_clientes.nits > 0 ? 'alert' : 'status'}>Se encontraron {preview.duplicados_clientes.total} coincidencias entre clientes de origen y destino. Los ID ocupados se reasignarán; {preview.duplicados_clientes.nits > 0 ? `resuelve las ${preview.duplicados_clientes.nits} coincidencias de NIT y valida nuevamente antes de importar.` : 'no hay coincidencias de NIT que bloqueen la importación.'}</p>
                    {preview.duplicados_clientes.total > preview.duplicados_clientes.registros.length && <p className={formHintClassName}>Se muestran las primeras {preview.duplicados_clientes.registros.length} coincidencias.</p>}
                    <div className="table-scroll"><table className="responsive-table"><thead><tr><th>Cliente de origen</th><th>Cliente de destino</th><th>Coincidencia</th></tr></thead><tbody>
                        {preview.duplicados_clientes.registros.map((row) => <tr key={`${row.origen_id}-${row.destino_id}`}><td data-label="Origen">ID {row.origen_id} · {row.origen_nombre || 'Sin nombre'} · NIT {row.origen_nit ?? 'sin NIT'}</td><td data-label="Destino">ID {row.destino_id} · {row.destino_nombre || 'Sin nombre'} · NIT {row.destino_nit ?? 'sin NIT'}</td><td data-label="Coincidencia">{[Number(row.coincide_id) === 1 && 'ID', Number(row.coincide_nit) === 1 && 'NIT'].filter(Boolean).join(' y ')}</td></tr>)}
                    </tbody></table></div>
                </>}
                <p className={formHintClassName}>Esta revisión no cubre conflictos en las demás tablas.</p>
            </section>
        </>}
        {result && <section className="table-card"><h2>Importación completada</h2><div className="table-scroll"><table className="responsive-table"><thead><tr><th>Tabla</th><th>Importados</th><th>Conservados</th></tr></thead><tbody>
            {Object.entries(result).map(([table, counts]) => <tr key={table}><td data-label="Tabla">{table}</td><td data-label="Importados">{counts.importados}</td><td data-label="Conservados">{counts.conservados}</td></tr>)}
        </tbody></table></div></section>}
        {confirming && <Modal title="¿Importar los datos?" onClose={() => setConfirming(false)}>
            <p className="confirm-message">Confirma que existe un respaldo y que puedes detener las escrituras mientras se importan los datos. Los catálogos existentes se conservarán.</p>
            <div className="confirm-actions"><button className="secondary-button" type="button" onClick={() => setConfirming(false)}>Volver</button><button className="primary-button" type="button" onClick={importData}>Sí, importar</button></div>
        </Modal>}
    </PanelLayout>;
}
