import React, { useEffect, useState } from 'react';
import { TwoPaneDialog } from '@okjt/dashboard';
import GlassModal from '@/Components/GlassModal';
import PillButton from './PillButton';
import { InDialogContext } from './PageBar';

/**
 * A form in a dialog, a part at a time: the parts on the left (a row at the
 * top on a phone), the fields on the right. With one part it is a plain
 * dialog. tabs: [{ label, hint?, content }].
 */
export default function TabbedModal({
    show,
    onClose,
    title,
    description,
    tabs = [],
    onConfirm,
    confirmLabel = 'Save changes',
    processing = false,
    maxWidth = 'lg',
}) {
    const [active, setActive] = useState(0);
    useEffect(() => { if (show) setActive(0); }, [show]);

    const buttons = (
        <>
            <PillButton variant="ghost" onClick={onClose}>Cancel</PillButton>
            <PillButton variant="primary" onClick={onConfirm} disabled={processing} processing={processing}>
                {processing ? 'Saving…' : confirmLabel}
            </PillButton>
        </>
    );

    if (tabs.length < 2) {
        return (
            <GlassModal isOpen={show} onClose={onClose} title={title} description={description} maxWidth={maxWidth} footer={buttons}>
                {tabs[0]?.content}
            </GlassModal>
        );
    }

    return (
        <InDialogContext.Provider value={true}>
            <TwoPaneDialog
                open={show}
                title={title}
                subtitle={description}
                sections={tabs.map((tab, index) => ({ id: index, label: tab.label, hint: tab.hint }))}
                active={active}
                onSelect={setActive}
                onClose={onClose}
                footer={buttons}
            >
                {tabs[active]?.content}
            </TwoPaneDialog>
        </InDialogContext.Provider>
    );
}
