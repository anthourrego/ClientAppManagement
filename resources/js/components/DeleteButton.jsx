import { router } from '@inertiajs/react';
import { useState } from 'react';
import Modal from './Modal';

export default function DeleteButton({ url, label }) {
    const [busy, setBusy] = useState(false);
    const [confirming, setConfirming] = useState(false);

    function remove() {
        setBusy(true);
        router.delete(url, {
            preserveScroll: true,
            onFinish: () => { setBusy(false); setConfirming(false); },
        });
    }

    return <>
        <button className="text-button delete-button" type="button" disabled={busy} onClick={() => setConfirming(true)}>Eliminar</button>
        {confirming && <Modal title={`¿Eliminar ${label}?`} onClose={() => { if (!busy) setConfirming(false); }}>
            <p className="confirm-message">Esta acción no se puede deshacer.</p>
            <div className="confirm-actions">
                <button className="secondary-button" type="button" disabled={busy} onClick={() => setConfirming(false)}>Volver</button>
                <button className="danger-button" type="button" disabled={busy} onClick={remove}>{busy ? 'Eliminando…' : 'Sí, eliminar'}</button>
            </div>
        </Modal>}
    </>;
}
