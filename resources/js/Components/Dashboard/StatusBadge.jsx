import React from 'react';
import { Badge } from '@okjt/ui';

// Every dashboard status: the kit's badge, with a small line in the status's colour.
const TONES = { success: 'ok', warning: 'wait', brand: 'wait', danger: 'risk', info: 'info', neutral: 'neutral' };

// The tone for common statuses, when the page doesn't pass one.
const STATUS_TONES = {
    active: 'success',
    completed: 'success',
    fulfilled: 'success',
    online: 'success',
    paid: 'success',
    connected: 'success',
    pending: 'warning',
    draft: 'warning',
    paused: 'warning',
    partial: 'warning',
    inactive: 'danger',
    failed: 'danger',
    cancelled: 'danger',
    offline: 'danger',
    disconnected: 'danger',
    error: 'danger',
    archived: 'neutral',
    converted: 'info',
};

/**
 * status: the text shown. tone: one of TONES; otherwise looked up in `colors`
 * (a page's own status → tone map), then the common statuses above.
 */
export default function StatusBadge({ status, tone, colors, className = '' }) {
    const key = String(status ?? '').toLowerCase();
    const picked = tone || colors?.[key] || STATUS_TONES[key];

    return <Badge tone={TONES[picked] ?? 'neutral'} className={className}>{String(status ?? '').replace(/_/g, ' ')}</Badge>;
}
