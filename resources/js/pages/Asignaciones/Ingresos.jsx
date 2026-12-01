import { Head, Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import EmptyState from '../../components/EmptyState';
import Icon from '../../components/Icon';
import Modal from '../../components/Modal';
import PanelLayout from '../../components/PanelLayout';
import { formControlClassName, formErrorClassName, formHintClassName, formLabelClassName } from '../../components/formStyles';

const views = {
    activos: 'Sesiones activas',
    finalizadas: 'Cierre de sesión',
    incorrectas: 'Cierre incorrecto',
    historial: 'Historial completo',
};

function formatDate(value) {
    return value ? value.replace('T', ' ').slice(0, 19) : '—';
}

function ingresoStatus(ingreso) {
    const status = ingreso.Estado?.trim().toUpperCase();
    if (status === 'F') return 'Cierre de sesión';
    if (status === 'M') return 'Cierre incorrecto';
    if (status === 'A' && !ingreso.FechaFin) return 'Activa';
    return `No activa${ingreso.Estado ? ` (${ingreso.Estado})` : ''}`;
}

export default function Ingresos({ name, assignment, basePath, filters, paginaAsignaciones }) {
    const [view, setView] = useState('activos');
    const [page, setPage] = useState(1);
    const [retry, setRetry] = useState(0);
    const [ingresos, setIngresos] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [filtersVisible, setFiltersVisible] = useState(false);
    const [draftView, setDraftView] = useState('activos');
    const [dateType, setDateType] = useState('inicio');
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const [dateFilters, setDateFilters] = useState({ tipo_fecha: 'inicio', desde: '', hasta: '' });
    const [query, setQuery] = useState('');
    const [search, setSearch] = useState('');
    const searchInput = useRef(null);
    const backQuery = new URLSearchParams({ ...filters, ...(paginaAsignaciones ? { page: paginaAsignaciones } : {}) }).toString();

    useEffect(() => {
        searchInput.current?.focus();
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        const params = new URLSearchParams({ vista: view, page });
        if (search) params.set('q', search);
        for (const [key, value] of Object.entries(dateFilters)) {
            if (value) params.set(key, value);
        }
        setLoading(true);
        setError('');
        setIngresos(null);
        fetch(`${basePath}/asignaciones/${assignment.AplicativoClienteId}/ingresos?${params}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        }).then((response) => {
            if (response.status === 422) return response.json().then((data) => {
                if (!controller.signal.aborted) setError(Object.values(data.errors || {}).flat().join(' ') || 'El filtro de fechas no es válido.');
                return null;
            });
            if (!response.ok) throw new Error('No se pudieron cargar los ingresos.');
            return response.json();
        }).then((data) => {
            if (!controller.signal.aborted && data) setIngresos(data.ingresos);
        }).catch(() => {
            if (!controller.signal.aborted) setError('No se pudieron cargar los ingresos. Verifica tu conexión o vuelve a iniciar sesión.');
        }).finally(() => {
            if (!controller.signal.aborted) setLoading(false);
        });
        return () => controller.abort();
    }, [assignment.AplicativoClienteId, basePath, view, page, retry, dateFilters, search]);

    function searchIngresos(event) {
        event.preventDefault();
        setPage(1);
        setSearch(query.trim());
    }

    function clearSearch() {
        setQuery('');
        setSearch('');
        setPage(1);
    }

    function openFilters() {
        setDraftView(view);
        setDateType(dateFilters.tipo_fecha);
        setFrom(dateFilters.desde);
        setTo(dateFilters.hasta);
        setFiltersVisible(true);
    }

    function applyFilters(event) {
        event.preventDefault();
        setPage(1);
        setView(draftView);
        setDateFilters({ tipo_fecha: dateType, desde: from, hasta: to });
        setFiltersVisible(false);
    }

    function clearDateFilters() {
        setDateType('inicio');
        setFrom('');
        setTo('');
    }

    return <PanelLayout name={name} basePath={basePath} current="asignaciones" wide>
        <Head title="Ingresos del aplicativo" />
        <section className="hero"><span className="eyebrow">ASIGNACIÓN</span><h1>Ingresos del aplicativo</h1><p>{assignment.ClienteNombre || assignment.ClienteId} · {assignment.AplicativoNombre || assignment.AplicativoId}</p></section>
        <Link className="secondary-button" href={`${basePath}/asignaciones${backQuery ? `?${backQuery}` : ''}`}>← Volver a asignaciones</Link>
        {filtersVisible && <Modal title="Filtros de ingresos" onClose={() => setFiltersVisible(false)}>
            <form className="grid gap-4" onSubmit={applyFilters}>
                <div><label className={formLabelClassName} htmlFor="vista-ingresos">Mostrar</label><select id="vista-ingresos" className={formControlClassName} value={draftView} onChange={(event) => setDraftView(event.target.value)}>
                    {Object.entries(views).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select><p className={formHintClassName}>Una sesión activa tiene estado A y no tiene fecha de finalización.</p></div>
                <div><label className={formLabelClassName} htmlFor="tipo-fecha-ingresos">Filtrar por</label><select id="tipo-fecha-ingresos" className={formControlClassName} value={dateType} onChange={(event) => setDateType(event.target.value)}><option value="inicio">Fecha de inicio</option><option value="cierre">Fecha de cierre</option></select></div>
                <div><label className={formLabelClassName} htmlFor="desde-ingresos">Desde</label><input id="desde-ingresos" className={formControlClassName} type="date" value={from} max={to || undefined} onChange={(event) => setFrom(event.target.value)} /></div>
                <div><label className={formLabelClassName} htmlFor="hasta-ingresos">Hasta</label><input id="hasta-ingresos" className={formControlClassName} type="date" value={to} min={from || undefined} onChange={(event) => setTo(event.target.value)} /></div>
                {draftView === 'activos' && dateType === 'cierre' && <p className={formHintClassName}>Las sesiones activas no tienen fecha de cierre; un filtro de cierre no devolverá resultados.</p>}
                <div className="flex flex-wrap justify-end gap-2"><button className="secondary-button gap-2" type="button" onClick={clearDateFilters}><Icon name="refresh" className="size-4 shrink-0" />Limpiar fechas</button><button className="secondary-button gap-2" type="button" onClick={() => setFiltersVisible(false)}><Icon name="close" className="size-4 shrink-0" />Cancelar</button><button className="primary-button gap-2" type="submit"><Icon name="filter" className="size-4 shrink-0" />Aplicar filtros</button></div>
            </form>
        </Modal>}
        <section className="table-card grid gap-4">
            <div className="flex flex-wrap items-center gap-3"><button className="secondary-button gap-2" type="button" onClick={openFilters}><Icon name="filter" className="size-4 shrink-0" />Filtros</button>
                <p className={formHintClassName}>{views[view]}{(dateFilters.desde || dateFilters.hasta) && ` · Fecha de ${dateFilters.tipo_fecha}: ${dateFilters.desde || 'sin inicio'} a ${dateFilters.hasta || 'sin fin'}`}</p>
            </div>
            <form className="flex min-w-0 flex-wrap items-center gap-2.5" onSubmit={searchIngresos}>
                <label className="sr-only" htmlFor="buscar-ingresos">Buscar por usuario o IP</label>
                <input ref={searchInput} className={`${formControlClassName} max-w-[300px] min-w-0 flex-[1_1_12rem]`} id="buscar-ingresos" type="search" maxLength={100} value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Buscar por usuario o IP" />
                <button className="secondary-button" type="submit">Buscar</button>
                {(search || query) && <button className="secondary-button" type="button" onClick={clearSearch}>Limpiar búsqueda</button>}
            </form>
            {loading && <p role="status">Cargando ingresos…</p>}
            {error && <><p className={formErrorClassName} role="alert">{error}</p><button className="secondary-button justify-self-start gap-2" type="button" onClick={() => setRetry((value) => value + 1)}><Icon name="refresh" className="size-4 shrink-0" />Reintentar</button></>}
            {ingresos && <>
                <div className="table-scroll"><table className="responsive-table"><thead><tr><th>Usuario</th><th>Inicio</th><th>Fin</th><th>Estado</th><th>IP local</th><th>IP servidor</th></tr></thead><tbody>
                    {ingresos.data.map((ingreso) => <tr key={ingreso.IngresoId}>
                        <td data-label="Usuario">{ingreso.strUsuarioId || ingreso.intUsuarioId || '—'}</td>
                        <td data-label="Inicio">{formatDate(ingreso.FechaIni)}</td><td data-label="Fin">{formatDate(ingreso.FechaFin)}</td>
                        <td data-label="Estado">{ingresoStatus(ingreso)}</td>
                        <td data-label="IP local">{ingreso.IpLocal || '—'}</td><td data-label="IP servidor">{ingreso.IpServidor || '—'}</td>
                    </tr>)}
                </tbody></table></div>
                {ingresos.data.length === 0 && <EmptyState message={ingresos.total ? 'No hay ingresos en esta página.' : search ? 'No hay ingresos que coincidan con la búsqueda y los filtros seleccionados.' : dateFilters.desde || dateFilters.hasta ? 'No hay ingresos para las fechas seleccionadas.' : view === 'activos' ? 'No hay sesiones activas para esta asignación.' : view === 'historial' ? 'No hay ingresos registrados para esta asignación.' : 'No hay ingresos para el estado seleccionado.'} />}
                <div className="pagination"><span>{ingresos.total} registros · Página {ingresos.current_page} de {ingresos.last_page}</span><div>
                    <button className="secondary-button" type="button" disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</button>
                    <button className="secondary-button" type="button" disabled={page >= ingresos.last_page} onClick={() => setPage(page + 1)}>Siguiente</button>
                </div></div>
            </>}
        </section>
    </PanelLayout>;
}
