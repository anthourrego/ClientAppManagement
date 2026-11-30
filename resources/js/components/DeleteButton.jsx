import { router } from '@inertiajs/react';
import { useState } from 'react';
import { notifyError } from '../lib/notify';
import Icon from './Icon';
import Modal from './Modal';

export default function DeleteButton({ url, label }) {
    const [busy, setBusy] = useState(false);
    const [confirming, setConfirming] = useState(false);

    function remove() {
        setBusy(true);
        router.delete(url, {
            preserveScroll: true,
            onError: (errors) => {
                notifyError(errors.eliminar || 'No se pudo eliminar el registro. Verifica los datos e inténtalo nuevamente.');
            },
            onFinish: () => { setBusy(false); setConfirming(false); },
        });
    }

    return <>
        <button aria-label={`Eliminar ${label}`} title="Eliminar" className="table-action table-action-danger" type="button" disabled={busy} onClick={() => setConfirming(true)}><Icon name="trash" className="size-4" /></button>
        {confirming && <Modal title={`¿Eliminar ${label}?`} onClose={() => { if (!busy) setConfirming(false); }}>
            <p className="confirm-message">Esta acción no se puede deshacer.</p>
            <div className="confirm-actions">
                <button className="secondary-button" type="button" disabled={busy} onClick={() => setConfirming(false)}>Volver</button>
                <button className="danger-button" type="button" disabled={busy} onClick={remove}>{busy ? 'Eliminando…' : 'Sí, eliminar'}</button>
            </div>
        </Modal>}
    </>;
}
