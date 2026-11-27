import Icon from './Icon';

export default function EmptyState({ message, actionLabel, onAction }) {
    return <div className="empty-state">
        <Icon name="folder" className="empty-state-icon" />
        <p>{message}</p>
        {onAction && <button className="secondary-button" type="button" onClick={onAction}>{actionLabel}</button>}
    </div>;
}
