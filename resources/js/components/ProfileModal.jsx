import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import Icon from './Icon';
import Modal from './Modal';
import { formControlClassName, formErrorClassName, formHintClassName, formLabelClassName } from './formStyles';

export default function ProfileModal({ user, basePath, flash, onClose }) {
    const [section, setSection] = useState('profile');
    const profileForm = useForm({ username: user.username, name: user.name, email: user.email ?? '' });
    const passwordForm = useForm({ current_password: '', clave: '', clave_confirmation: '' });

    function updateProfile(event) {
        event.preventDefault();
        profileForm.patch(`${basePath}/perfil`, { preserveScroll: true });
    }

    function updatePassword(event) {
        event.preventDefault();
        passwordForm.put(`${basePath}/perfil/password`, {
            preserveScroll: true,
            onFinish: () => passwordForm.reset(),
        });
    }

    function close() {
        if (!profileForm.processing && !passwordForm.processing) {
            onClose();
        }
    }

    return <Modal title="Mi perfil" onClose={close}>
        <div className="grid gap-6">
            {flash?.success && <p className="success-message" role="status">{flash.success}</p>}
            <div className="flex gap-2" role="group" aria-label="Secciones del perfil">
                <button className={`${section === 'profile' ? 'primary-button' : 'secondary-button'} flex-1 gap-2`} type="button" aria-pressed={section === 'profile'} onClick={() => setSection('profile')}><Icon name="user" className="size-4 shrink-0" />Datos de perfil</button>
                <button className={`${section === 'password' ? 'primary-button' : 'secondary-button'} flex-1 gap-2`} type="button" aria-pressed={section === 'password'} onClick={() => setSection('password')}><Icon name="lock" className="size-4 shrink-0" />Cambiar contraseña</button>
            </div>
            {section === 'profile' && <form className="grid gap-4" onSubmit={updateProfile}>
                <fieldset className="form-section">
                    <legend>Datos del perfil</legend>
                    <div>
                        <label className={formLabelClassName} htmlFor="username">Usuario</label>
                        <input className={formControlClassName} id="username" required minLength={3} maxLength={15} autoComplete="username" value={profileForm.data.username} onChange={(event) => profileForm.setData('username', event.target.value)} />
                        {profileForm.errors.username && <p className={formErrorClassName} role="alert">{profileForm.errors.username}</p>}
                    </div>
                    <div>
                        <label className={formLabelClassName} htmlFor="profile-name">Nombre</label>
                        <input className={formControlClassName} id="profile-name" required minLength={2} maxLength={255} autoComplete="name" value={profileForm.data.name} onChange={(event) => profileForm.setData('name', event.target.value)} />
                        {profileForm.errors.name && <p className={formErrorClassName} role="alert">{profileForm.errors.name}</p>}
                    </div>
                    <div>
                        <label className={formLabelClassName} htmlFor="profile-email">Correo electrónico (opcional)</label>
                        <input className={formControlClassName} id="profile-email" type="email" autoComplete="email" maxLength={255} value={profileForm.data.email} onChange={(event) => profileForm.setData('email', event.target.value)} />
                        {profileForm.errors.email && <p className={formErrorClassName} role="alert">{profileForm.errors.email}</p>}
                    </div>
                </fieldset>
                <div className="flex justify-end">
                    <button className="primary-button gap-2" type="submit" disabled={profileForm.processing}><Icon name="save" className="size-4 shrink-0" />Guardar cambios</button>
                </div>
            </form>}
            {section === 'password' && <form className="grid gap-4" onSubmit={updatePassword}>
                <fieldset className="form-section">
                    <legend>Cambiar contraseña</legend>
                    <div>
                        <label className={formLabelClassName} htmlFor="current_password">Contraseña actual</label>
                        <input className={formControlClassName} id="current_password" type="password" autoComplete="current-password" required value={passwordForm.data.current_password} onChange={(event) => passwordForm.setData('current_password', event.target.value)} />
                        {passwordForm.errors.current_password && <p className={formErrorClassName} role="alert">{passwordForm.errors.current_password}</p>}
                    </div>
                    <div>
                        <label className={formLabelClassName} htmlFor="clave">Nueva contraseña</label>
                        <input className={formControlClassName} id="clave" type="password" autoComplete="new-password" required minLength={12} value={passwordForm.data.clave} onChange={(event) => passwordForm.setData('clave', event.target.value)} />
                        <small className={formHintClassName}>Debe tener al menos 12 caracteres y no superar 72 bytes.</small>
                        {passwordForm.errors.clave && <p className={formErrorClassName} role="alert">{passwordForm.errors.clave}</p>}
                    </div>
                    <div>
                        <label className={formLabelClassName} htmlFor="clave_confirmation">Confirmar nueva contraseña</label>
                        <input className={formControlClassName} id="clave_confirmation" type="password" autoComplete="new-password" required minLength={12} value={passwordForm.data.clave_confirmation} onChange={(event) => passwordForm.setData('clave_confirmation', event.target.value)} />
                    </div>
                </fieldset>
                <div className="flex justify-end">
                    <button className="primary-button gap-2" type="submit" disabled={passwordForm.processing}><Icon name="lock" className="size-4 shrink-0" />Actualizar contraseña</button>
                </div>
            </form>}
        </div>
    </Modal>;
}
