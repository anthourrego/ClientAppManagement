import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import Icon from './Icon';

export default function Modal({ children, onClose, title }) {
    const dialog = useRef(null);
    const close = useRef(onClose);
    close.current = onClose;

    useEffect(() => {
        const previousFocus = document.activeElement;
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        (dialog.current?.querySelector('input:not([readonly]), select, textarea') ?? dialog.current?.querySelector('button'))?.focus();

        function onKey(event) {
            if (event.key === 'Escape') close.current();
            if (event.key !== 'Tab') return;
            const focusable = [...dialog.current.querySelectorAll('button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), a[href]')];
            if (!focusable.length) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }

        document.addEventListener('keydown', onKey);
        return () => {
            document.removeEventListener('keydown', onKey);
            document.body.style.overflow = previousOverflow;
            previousFocus?.focus();
        };
    }, []);

    return createPortal(<div className="modal-backdrop" role="presentation">
        <section ref={dialog} className="modal" role="dialog" aria-modal="true" aria-labelledby="modal-title">
            <header className="modal-header"><h2 id="modal-title">{title}</h2><button aria-label="Cerrar" type="button" className="icon-button" onClick={onClose}><Icon name="close" /></button></header>
            <div className="modal-body">{children}</div>
        </section>
    </div>, document.body);
}
