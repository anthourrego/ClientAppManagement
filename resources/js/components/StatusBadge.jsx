export default function StatusBadge({ status }) {
    const tone = status === 'A' ? 'active' : status === 'I' ? 'inactive' : 'undefined';
    const label = status === 'A' ? 'Activo' : status === 'I' ? 'Inactivo' : 'Sin definir';

    return <span className={`status-badge status-${tone}`}>{label}</span>;
}
