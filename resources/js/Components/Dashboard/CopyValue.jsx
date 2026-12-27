import React from 'react';
import { Copy } from 'lucide-react';
import { notify } from '@/Components/Toast';
import './CopyValue.css';

/** A value to copy somewhere else (an address, a host name), with its button. */
export default function CopyValue({ value }) {
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(value);
            notify.success('Copied');
        } catch {
            notify.error('Couldn’t copy. Select it and copy by hand.');
        }
    };
    return (
        <span className="copy-value">
            <code>{value}</code>
            <button type="button" onClick={copy} aria-label={`Copy ${value}`}><Copy size={14} /></button>
        </span>
    );
}
