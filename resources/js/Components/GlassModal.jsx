import React from 'react';
import { DialogTitle } from '@headlessui/react';
import { DIALOG } from '@okjt/ui';
import { X } from 'lucide-react';
import Modal from '@/Components/Modal';
import './GlassModal.css';

// A titled dialog with a close button and a scrolling body, built on the shared
// Modal (focus trap, Escape to close, labelled by its title), as every dialog
// in the kit looks. `footer` (its buttons) stays put under the body.
export default function GlassModal({ isOpen, onClose, title, description = null, children, footer = null, maxWidth = '2xl' }) {
    return (
        <Modal show={isOpen} onClose={onClose} maxWidth={maxWidth}>
            <div className={DIALOG.header}>
                <div className="min-w-0">
                    <DialogTitle as="h2" className={DIALOG.title}>{title}</DialogTitle>
                    {description && <p className={DIALOG.description}>{description}</p>}
                </div>
                <button type="button" onClick={onClose} className={DIALOG.round} aria-label="Close">
                    <X size={16} aria-hidden="true" />
                </button>
            </div>
            {children && <div className={`glass-modal__body ${DIALOG.body}`}>{children}</div>}
            {footer && <div className={DIALOG.footer}>{footer}</div>}
        </Modal>
    );
}
