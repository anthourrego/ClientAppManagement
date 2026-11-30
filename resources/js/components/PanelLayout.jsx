import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Icon from './Icon';
import ProfileModal from './ProfileModal';
import ThemeToggle from './ThemeToggle';
import { notifySuccess } from '../lib/notify';

const sections = [
    { key: 'inicio', label: 'Resumen', path: '/', icon: 'home' },
    { key: 'asignaciones', label: 'Asignaciones', path: '/asignaciones', icon: 'link' },
    { key: 'clientes', label: 'Clientes', path: '/clientes', icon: 'users' },
    { key: 'aplicativos', label: 'Aplicativos', path: '/aplicativos', icon: 'folder' },
    { key: 'modulos', label: 'Módulos', path: '/modulos', icon: 'modules' },
    { key: 'usuarios', label: 'Usuarios', path: '/usuarios', icon: 'user' },
    { key: 'reportes', label: 'Reportes', path: '/reportes', icon: 'chart' },
];

export default function PanelLayout({ name, basePath, current, children }) {
    const { appVersion, auth, errors, flash } = usePage().props;
    const [menuOpen, setMenuOpen] = useState(false);
    const [userOpen, setUserOpen] = useState(false);
    const [profileOpen, setProfileOpen] = useState(false);
    const [collapsed, setCollapsed] = useState(() => {
        try {
            return localStorage.getItem('gestion.sidebar.collapsed') === '1';
        } catch (error) {
            if (error.name !== 'SecurityError') throw error;
            console.warn('El navegador no permite leer la preferencia del menú.', error);
            return false;
        }
    });
    const userMenu = useRef(null);

    useEffect(() => {
        function dismiss(event) {
            if (event.type === 'keydown' && event.key === 'Escape') {
                setMenuOpen(false);
                setUserOpen(false);
            } else if (event.type === 'pointerdown' && !userMenu.current?.contains(event.target)) {
                setUserOpen(false);
            }
        }
        document.addEventListener('keydown', dismiss);
        document.addEventListener('pointerdown', dismiss);
        return () => {
            document.removeEventListener('keydown', dismiss);
            document.removeEventListener('pointerdown', dismiss);
        };
    }, []);

    useEffect(() => {
        if (flash?.success) {
            notifySuccess(flash.success);
        }
    }, [flash]);

    function toggleSidebar() {
        const next = !collapsed;
        setCollapsed(next);
        try {
            localStorage.setItem('gestion.sidebar.collapsed', next ? '1' : '0');
        } catch (error) {
            if (error.name !== 'SecurityError' && error.name !== 'QuotaExceededError') throw error;
            console.warn('El navegador no permite guardar la preferencia del menú.', error);
        }
    }

    return <div className="panel-backdrop">
        <header className="panel-header">
            <button aria-controls="panel-navigation" aria-expanded={menuOpen} aria-label={menuOpen ? 'Cerrar menú' : 'Abrir menú'} className="header-menu mobile-menu" type="button" onClick={() => setMenuOpen(!menuOpen)}><Icon name={menuOpen ? 'close' : 'menu'} /></button>
            <button aria-controls="panel-navigation" aria-expanded={!collapsed} aria-label={collapsed ? 'Expandir menú' : 'Contraer menú'} className="header-menu desktop-menu" type="button" onClick={toggleSidebar}><Icon name={collapsed ? 'menu' : 'close'} /></button>
            <img className="panel-logo" src={`${basePath}/img/prosof-logo.webp`} alt="Prosof" />
            <p className="panel-subtitle">Gestión de clientes <strong>:: Prosof SAS</strong></p>
            <div className="header-actions">
                <ThemeToggle />
                <div className="user-menu" ref={userMenu}>
                    <button className="user-avatar" type="button" aria-label="Menú de usuario" aria-expanded={userOpen} aria-controls="user-menu" onClick={() => setUserOpen(!userOpen)}>{Array.from(name?.trim() || 'U')[0].toLocaleUpperCase()}</button>
                    {userOpen && <div className="user-dropdown" id="user-menu">
                        <div className="user-name">{name}</div>
                        <button className="profile-action" type="button" onClick={() => { setUserOpen(false); setProfileOpen(true); }}><Icon name="user" className="size-4" />Mi perfil</button>
                        <button type="button" onClick={() => router.post(`${basePath}/logout`)}><Icon name="logout" className="size-4" />Cerrar sesión</button>
                    </div>}
                </div>
            </div>
        </header>
        {menuOpen && <div className="navigation-overlay" aria-hidden="true" onClick={() => setMenuOpen(false)} />}
        <div className="panel-body">
            <aside id="panel-navigation" className={`sidebar ${menuOpen ? 'sidebar-open' : ''} ${collapsed ? 'sidebar-collapsed' : ''}`}>
                <div className="sidebar-mobile-heading"><span>Navegación</span><button className="icon-button" aria-label="Cerrar menú" type="button" onClick={() => setMenuOpen(false)}><Icon name="close" /></button></div>
                <nav aria-label="Navegación principal">
                    {sections.map((item) => <Link key={item.key} href={`${basePath}${item.path}`} aria-current={current === item.key ? 'page' : undefined} aria-label={item.label} title={collapsed ? item.label : undefined} onClick={() => setMenuOpen(false)}>
                        <Icon name={item.icon} /><span>{item.label}</span>
                    </Link>)}
                </nav>
                <p className="app-version sidebar-version" aria-label={`Versión ${appVersion}`} title={`Versión ${appVersion}`}>v{appVersion}</p>
            </aside>
            <div className="content-wrap">
                <main className="content">
                    {current === 'inicio' && <div className="section-heading"><h1>Resumen</h1><p>¡Soluciones que evolucionan!</p></div>}
                    {errors?.eliminar && <p className="error panel-error" role="alert">{errors.eliminar}</p>}
                    {children}
                </main>
            </div>
        </div>
        {profileOpen && <ProfileModal user={auth.user} basePath={basePath} onClose={() => setProfileOpen(false)} />}
    </div>;
}
