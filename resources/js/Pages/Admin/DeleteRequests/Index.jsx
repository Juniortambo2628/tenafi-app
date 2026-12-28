import React, { useMemo, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { CheckCircle2, Hourglass, List, Trash2, UserX, X } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import PillButton from '@/Components/Dashboard/PillButton';
import GlassModal from '@/Components/GlassModal';
import { FormField, TextArea, FormActions, CheckboxField } from '@/Components/Forms/FormPrimitives';
import { notify } from '@/Components/Toast';
import './Index.css';

const day = (iso) => (iso ? new Date(iso).toLocaleDateString('en-KE', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const contact = (r) => [r.email, r.phone].filter(Boolean).join(' · ');
const standing = (r) => {
    if (r.status === 'done') return ['Deleted', 'success'];
    if (r.status === 'declined') return ['Declined', 'neutral'];
    if (r.overdue) return ['Past its date', 'danger'];
    return r.unproven.length ? ['Check it’s them', 'warning'] : ['Ready to delete', 'brand'];
};

/**
 * Admin -> Delete Requests: people who asked for their details to be deleted
 * (/delete-my-details). Deleting first says what would go and what stays
 * (App\Privacy\PersonEraser), and waits until the email or phone is theirs.
 */
export default function DeleteRequests({ requests, days }) {
    const open = requests.filter((r) => r.status === 'received');
    const done = requests.filter((r) => r.status !== 'received');
    const [view, setView] = useState('open');
    const [acting, setActing] = useState(null); // { request, action: 'erase' | 'decline' }
    const [found, setFound] = useState(null); // what would go: { goes, stays, waits }
    const form = useForm({ checked: false, reason: '' });
    const shown = { open, done, all: requests }[view];

    const start = async (request, action) => {
        form.setData({ checked: false, reason: '' });
        form.clearErrors();
        setFound(null);
        setActing({ request, action });
        if (action !== 'erase') return;
        try {
            setFound((await window.axios.get(route('admin.delete-requests.preview', request.id))).data);
        } catch {
            setActing(null);
            notify.error('We couldn’t look up their details. Try again.');
        }
    };
    const submit = (e) => {
        e.preventDefault();
        form.post(route(`admin.delete-requests.${acting.action}`, acting.request.id), {
            preserveScroll: true,
            onSuccess: () => { notify.success(acting.action === 'erase' ? 'Their details are deleted' : 'Request declined'); setActing(null); },
        });
    };

    const columns = useMemo(() => [
        {
            id: 'name',
            header: 'Who',
            accessorFn: (r) => `${r.name} ${contact(r)}`,
            cell: ({ row: { original: r } }) => <Stack title={r.name} sub={contact(r)} />,
        },
        {
            id: 'status',
            header: 'Status',
            accessorFn: (r) => standing(r)[0],
            cell: ({ row: { original: r } }) => <StatusBadge status={standing(r)[0]} tone={standing(r)[1]} />,
        },
        {
            id: 'due',
            header: 'When',
            accessorFn: (r) => r.completed_at || r.due_at,
            cell: ({ row: { original: r } }) => (r.completed_at ? day(r.completed_at) : `By ${day(r.due_at)}`),
        },
        { id: 'asked', header: 'Asked', accessorFn: (r) => day(r.created_at), meta: { detailOnly: true } },
        { id: 'details', header: 'What they said', accessorFn: (r) => r.details || '—', meta: { detailOnly: true } },
        { id: 'outcome', header: 'What was done', accessorFn: (r) => r.outcome || '—', meta: { detailOnly: true } },
    ], []);

    const rowActions = [
        { key: 'erase', label: 'Delete details', icon: Trash2, variant: 'danger', hidden: (r) => r.status !== 'received', onClick: (r) => start(r, 'erase') },
        { key: 'decline', label: 'Decline', icon: X, hidden: (r) => r.status !== 'received', onClick: (r) => start(r, 'decline') },
    ];

    const erasing = acting?.action === 'erase';
    const unproven = acting?.request.unproven ?? [];

    return (
        <PageShell
            title="Delete Requests"
            subtitle={`People who asked for their details to be deleted. Deal with each within ${days} days.`}
            breadcrumbs={[{ label: 'Delete Requests' }]}
            rootRoute="admin.dashboard"
            stats={[
                { label: 'Waiting', value: open.length },
                { label: 'Past their date', value: open.filter((r) => r.overdue).length },
                { label: 'Finished', value: done.length },
            ]}
        >
            <ViewSwitcher
                label="Requests"
                views={[
                    { id: 'open', label: 'Waiting', count: open.length, icon: Hourglass },
                    { id: 'done', label: 'Finished', count: done.length, icon: CheckCircle2 },
                    { id: 'all', label: 'All', count: requests.length, icon: List },
                ]}
                value={view}
                onChange={setView}
            />

            <DataTable
                data={shown}
                columns={columns}
                searchPlaceholder="Search names, emails or phones..."
                rowActions={rowActions}
                emptyIcon={UserX}
                emptyMessage={requests.length ? 'Nothing here' : 'No requests yet'}
            />

            <GlassModal
                isOpen={!!acting}
                onClose={() => setActing(null)}
                title={erasing ? `Delete ${acting.request.name}’s details?` : 'Decline this request'}
                maxWidth="md"
            >
                {acting && (
                    <form onSubmit={submit} className="delete-requests__form">
                        {erasing && (found ? <WhatGoes {...found} /> : <p role="status">Looking for their details…</p>)}
                        {erasing && unproven.length > 0 && (
                            <CheckboxField
                                label={`I called or messaged ${unproven.join(' and ')}, and it’s theirs`}
                                checked={form.data.checked}
                                onChange={() => form.setData('checked', !form.data.checked)}
                            />
                        )}
                        {!erasing && (
                            <FormField label={acting.request.email ? 'Why (we email them this)' : 'Why (tell them this yourself: they gave no email)'} error={form.errors.reason} required>
                                <TextArea value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="e.g. We called and it wasn’t you who asked" />
                            </FormField>
                        )}
                        {(form.errors.request || form.errors.checked) && <p role="alert" className="delete-requests__error">{form.errors.request || form.errors.checked}</p>}
                        <FormActions>
                            <PillButton variant="ghost" onClick={() => setActing(null)}>Back</PillButton>
                            {erasing
                                ? <PillButton variant="danger" type="submit" icon={<Trash2 size={16} />} disabled={form.processing || !found || !!found.waits || (unproven.length > 0 && !form.data.checked)}>Delete Details</PillButton>
                                : <PillButton variant="primary" type="submit" disabled={form.processing}>Decline Request</PillButton>}
                        </FormActions>
                    </form>
                )}
            </GlassModal>
        </PageShell>
    );
}

function WhatGoes({ goes, stays, waits }) {
    return (
        <div className="delete-requests__found">
            {goes.length > 0
                ? <><p>This goes for good:</p><ul>{goes.map((line) => <li key={line}>{line}</li>)}</ul></>
                : <p>We hold nothing to delete for them. Finishing this tells them so.</p>}
            {stays.length > 0 && <><p>This stays:</p><ul>{stays.map((line) => <li key={line}>{line}</li>)}</ul></>}
            {waits && <p role="alert" className="delete-requests__error">{waits}</p>}
        </div>
    );
}
