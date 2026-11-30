import { Head, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Icon from '../../components/Icon';
import ThemeToggle from '../../components/ThemeToggle';
import { formControlClassName, formErrorClassName, formLabelClassName } from '../../components/formStyles';

export default function Login({ appVersion, basePath }) {
    const form = useForm({ usuario: '', clave: '' });
    const [visible, setVisible] = useState(false);
    const username = useRef(null);

    useEffect(() => {
        if (window.matchMedia('(min-width: 1024px) and (hover: hover) and (pointer: fine)').matches && document.activeElement === document.body) {
            username.current?.focus();
        }
    }, []);

    function submit(event) {
        event.preventDefault();
        form.post(`${basePath}/login`, {
            onFinish: () => { form.reset('clave'); setVisible(false); },
        });
    }

    return (
        <main className="login-page">
            <Head title="Iniciar sesión" />
            <section className="login-card">
                <div className="login-theme"><ThemeToggle /></div>
                <div className="login-heading">
                    <img alt="Prosof" src={`${basePath}/img/prosof-logo.webp`} />
                    <h1>Gestión de clientes</h1>
                    <p>Ingresa con tu cuenta para continuar.</p>
                </div>
                <form className="mt-8 grid gap-2" onSubmit={submit}>
                    <label className={formLabelClassName} htmlFor="usuario">Nombre de usuario <span aria-hidden="true" className="text-[var(--form-error)]">*</span></label>
                    <div className="relative flex items-center">
                        <Icon name="user" className="pointer-events-none absolute left-4 size-5 text-[var(--muted)]" />
                        <input ref={username} className={`${formControlClassName} pl-12`} id="usuario" autoComplete="username" autoCapitalize="none" value={form.data.usuario} onChange={(e) => form.setData('usuario', e.target.value)} required maxLength={15} />
                    </div>
                    {form.errors.usuario && <p className={formErrorClassName} role="alert">{form.errors.usuario}</p>}
                    <label className={`${formLabelClassName} mt-3`} htmlFor="clave">Contraseña <span aria-hidden="true" className="text-[var(--form-error)]">*</span></label>
                    <div className="relative flex items-center">
                        <Icon name="lock" className="pointer-events-none absolute left-4 size-5 text-[var(--muted)]" />
                        <input className={`${formControlClassName} pl-12 pr-12`} id="clave" type={visible ? 'text' : 'password'} autoComplete="current-password" value={form.data.clave} onChange={(e) => form.setData('clave', e.target.value)} required />
                        <button className="absolute right-1 grid size-10 place-items-center rounded-lg text-[var(--muted)] hover:bg-[var(--control-hover)]" type="button" aria-label={visible ? 'Ocultar contraseña' : 'Mostrar contraseña'} title={visible ? 'Ocultar contraseña' : 'Mostrar contraseña'} onClick={() => setVisible(!visible)}><Icon name={visible ? 'eyeOff' : 'eye'} /></button>
                    </div>
                    {form.errors.clave && <p className={formErrorClassName} role="alert">{form.errors.clave}</p>}
                    <button className="mt-3 flex w-full items-center justify-center gap-2 rounded-lg bg-prosof-button px-4 py-3 font-bold text-white enabled:hover:bg-prosof-button-hover" disabled={form.processing} type="submit"><Icon name="login" />{form.processing ? 'Ingresando…' : 'Iniciar sesión'}</button>
                </form>
                <p className="app-version login-version">Versión {appVersion}</p>
            </section>
        </main>
    );
}
