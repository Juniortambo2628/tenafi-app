import React from 'react';
import { AlertTriangle } from 'lucide-react';
import GlassModal from '@/Components/GlassModal';
import PillButton from './PillButton';

/** A question before something happens, in the same dialog as the rest. */
export default function ConfirmDialog({
    isOpen,
    onClose,
    onConfirm,
    title = 'Confirm Action',
    message = 'Are you sure you want to proceed?',
    confirmLabel = 'Confirm',
    cancelLabel = 'Cancel',
    variant = 'danger',
    loading = false,
}) {
    const handleConfirm = () => {
        if (!loading) onConfirm();
    };

    return (
        <GlassModal
            isOpen={isOpen}
            onClose={onClose}
            title={title}
            maxWidth="md"
            footer={(
                <>
                    <PillButton variant="ghost" onClick={onClose} disabled={loading}>{cancelLabel}</PillButton>
                    <PillButton variant={variant === 'danger' ? 'danger' : 'primary'} icon={variant === 'danger' ? <AlertTriangle size={16} /> : null} onClick={handleConfirm} processing={loading}>
                        {confirmLabel}
                    </PillButton>
                </>
            )}
        >
            {message && <p className="text-sm leading-relaxed">{message}</p>}
        </GlassModal>
    );
}
