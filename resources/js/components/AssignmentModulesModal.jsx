import { Link, useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Icon from './Icon';
import Modal from './Modal';
import ModuleAccessTable from './ModuleAccessTable';
import { formControlClassName, formErrorClassName, formLabelClassName } from './formStyles';

export default function AssignmentModulesModal({ assignment, basePath, onClose, onModulesChanged, querySuffix }) {
    const [modules, setModules] = useState(null);
    const [search, setSearch] = useState('');
    const [error, setError] = useState('');
    const [message, setMessage] = useState('');
    const mounted = useRef(false);
    const load = useHttp({});
    const update = useHttp({});
    const url = `${basePath}/asignaciones/${assignment.AplicativoClienteId}/modulos`;

    function loadModules() {
        let cancelled = false;
        setError('');
        load.get(url, {
            onSuccess: (data) => {
                if (!mounted.current) return;
                setModules(data.modules);
                onModulesChanged(data.modules);
            },
            onError: () => {
                if (mounted.current) setError('No se pudieron cargar los módulos.');
            },
            onCancel: () => { cancelled = true; },
        }).catch(() => {
            if (mounted.current && !cancelled) setError('No se pudieron cargar los módulos. Verifica tu conexión o vuelve a iniciar sesión.');
        });
    }

    useEffect(() => {
        mounted.current = true;
        loadModules();
        return () => {
            mounted.current = false;
            load.cancel();
        };
    }, []);

    function change(module, active) {
        setError('');
        setMessage('');
        update.transform(() => ({ activo: active }));
        update.post(`${url}/${module.Id}`, {
            onSuccess: (data) => {
                if (!mounted.current) return;
                setModules(data.modules);
                onModulesChanged(data.modules);
                setMessage(`Acceso ${active ? 'habilitado' : 'deshabilitado'} correctamente.`);
            },
            onError: (errors) => {
                if (mounted.current) setError(errors.modulo || errors.activo || 'No se pudo actualizar el acceso.');
            },
        }).catch(() => {
            if (mounted.current) setError('No se pudo actualizar el acceso. Verifica tu conexión o vuelve a iniciar sesión.');
        });
    }

    const matchingModules = modules?.filter((module) => `${module.Nombre || ''} ${module.ModuloId}`.toLocaleLowerCase().includes(search.trim().toLocaleLowerCase()));

    return <Modal title="Administrar módulos" wide onClose={() => { if (!update.processing) onClose(); }}>
        <div className="grid gap-4">
            <p className="text-sm">{assignment.ClienteNombre || assignment.ClienteId} · {assignment.AplicativoNombre || assignment.AplicativoId}</p>
            <div><label className={formLabelClassName} htmlFor="buscar-modulo-asignado">Buscar módulo</label><input id="buscar-modulo-asignado" className={formControlClassName} value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Nombre o código" /></div>
            {error && <p className={formErrorClassName} role="alert">{error}</p>}
            {message && <p className="text-sm" role="status">{message}</p>}
            {load.processing && modules === null && <p role="status">Cargando módulos…</p>}
            {modules === null && !load.processing && error && <button className="secondary-button justify-self-start gap-2" type="button" onClick={loadModules}><Icon name="refresh" className="size-4 shrink-0" />Reintentar</button>}
            {matchingModules && <ModuleAccessTable modules={matchingModules} busy={update.processing} onChange={change} emptyMessage={modules.length ? 'No se encontraron módulos para esta búsqueda.' : 'Este aplicativo no tiene módulos disponibles.'} />}
            <div className="flex flex-wrap justify-end gap-2">{!update.processing && <Link className="secondary-button gap-2" href={`${url}${querySuffix}`}><Icon name="modules" className="size-4 shrink-0" />Abrir página de módulos</Link>}<button className="secondary-button gap-2" type="button" disabled={update.processing} onClick={onClose}><Icon name="close" className="size-4 shrink-0" />Cerrar</button></div>
        </div>
    </Modal>;
}
