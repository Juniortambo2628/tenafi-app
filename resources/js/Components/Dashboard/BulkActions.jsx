import { useOnPageBar } from './PageBar';

/**
 * What can be done to the ticked rows, on the floating bar while any are
 * ticked. actions: [{ label, icon, variant: 'danger', onClick }].
 */
export default function BulkActions({ selectedCount = 0, onClearSelection, actions = [] }) {
    useOnPageBar(
        'bulk',
        selectedCount > 0 && actions.length > 0 ? {
            label: `${selectedCount} selected`,
            onClear: onClearSelection,
            actions: actions.map((a, i) => ({ ...a, id: `bulk-${i}`, variant: a.variant === 'danger' ? 'danger' : 'primary' })),
        } : null,
        JSON.stringify([selectedCount, actions.map((a) => a.label)]),
    );

    return null;
}
