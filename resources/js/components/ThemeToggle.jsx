import { useState } from 'react';
import Icon from './Icon';

export default function ThemeToggle() {
    const [dark, setDark] = useState(() => document.documentElement.dataset.theme === 'dark');
    const label = dark ? 'Activar modo claro' : 'Activar modo oscuro';

    function toggle() {
        const theme = dark ? 'light' : 'dark';
        document.documentElement.dataset.theme = theme;
        setDark(!dark);

        try {
            localStorage.setItem('panel.theme', theme);
        } catch (error) {
            if (error.name !== 'SecurityError' && error.name !== 'QuotaExceededError') throw error;
            console.warn('El navegador no permite guardar la preferencia del tema.', error);
        }
    }

    return <button aria-label={label} title={label} className="theme-toggle" onClick={toggle} type="button"><Icon name={dark ? 'sun' : 'moon'} /></button>;
}
