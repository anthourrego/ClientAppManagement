import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import Icon from '../../components/Icon';
import ThemeToggle from '../../components/ThemeToggle';

export default function Login({ basePath }) {
    const form = useForm({ usuario: '', clave: '' });
    const [visible, setVisible] = useState(false);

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
                <form onSubmit={submit}>
                    <label htmlFor="usuario">Nombre de usuario</label>
                    <div className="login-field">
                        <Icon name="user" className="login-field-icon" />
                        <input id="usuario" autoComplete="username" autoCapitalize="none" value={form.data.usuario} onChange={(e) => form.setData('usuario', e.target.value)} required maxLength={15} />
                    </div>
                    {form.errors.usuario && <p className="error" role="alert">{form.errors.usuario}</p>}
                    <label htmlFor="clave">Contraseña</label>
                    <div className="login-field password-input">
                        <Icon name="lock" className="login-field-icon" />
                        <input id="clave" type={visible ? 'text' : 'password'} autoComplete="current-password" value={form.data.clave} onChange={(e) => form.setData('clave', e.target.value)} required />
                        <button type="button" aria-label={visible ? 'Ocultar contraseña' : 'Mostrar contraseña'} title={visible ? 'Ocultar contraseña' : 'Mostrar contraseña'} onClick={() => setVisible(!visible)}><Icon name={visible ? 'eyeOff' : 'eye'} /></button>
                    </div>
                    {form.errors.clave && <p className="error" role="alert">{form.errors.clave}</p>}
                    <button disabled={form.processing} type="submit"><Icon name="login" />{form.processing ? 'Ingresando…' : 'Iniciar sesión'}</button>
                </form>
            </section>
        </main>
    );
}
