import React, { useMemo, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { BadgeDollarSign, CheckCircle2, List, Receipt } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import PillButton from '@/Components/Dashboard/PillButton';
import GlassModal from '@/Components/GlassModal';
import { FormField, TextInput, FormActions } from '@/Components/Forms/FormPrimitives';
import { notify } from '@/Components/Toast';
import { dateRange } from '@/Components/Events/eventFormat';
import './Index.css';

const LABEL = { requested: 'To price', quoted: 'Quoted', paid: 'Paid' };
const COLORS = { 'to price': 'brand', quoted: 'warning', paid: 'success' };
const kes = (n) => (n ? `KES ${Number(n).toLocaleString()}` : '—');

/** Pay per event: organisers' quote requests, the price set for each, and payments. */
export default function EventQuotes({ events, enabled }) {
    const count = (s) => events.filter((e) => e.status === s).length;
    const [view, setView] = useState(count('requested') ? 'requested' : 'all');
    const [pricing, setPricing] = useState(null);
    const shown = useMemo(() => (view === 'all' ? events : events.filter((e) => e.status === view)), [events, view]);
    const form = useForm({ quote_amount: '', quote_note: '' });

    const openPricing = (e) => {
        form.setData({ quote_amount: e.amount || '', quote_note: e.quote_note || '' });
        form.clearErrors();
        setPricing(e);
    };
    const submit = (ev) => {
        ev.preventDefault();
        form.put(route('admin.event-quotes.update', pricing.id), {
            preserveScroll: true,
            onSuccess: () => { notify.success('Quote sent to the organiser'); setPricing(null); },
        });
    };

    const columns = [
        {
            id: 'name',
            header: 'Event',
            accessorFn: (e) => e.name,
            cell: ({ row: { original: e } }) => (
                <Stack title={e.name} sub={`${e.venue} · ${dateRange(e.starts_on, e.ends_on)}`} />
            ),
        },
        {
            id: 'organiser',
            header: 'Organiser',
            accessorFn: (e) => e.organiser,
            cell: ({ row: { original: e } }) => <Stack title={e.organiser} sub={e.contact} />,
        },
        { id: 'attendees', header: 'Expected', accessorFn: (e) => e.expected_attendees, cell: ({ row: { original: e } }) => (e.expected_attendees || 0).toLocaleString() },
        { id: 'note', header: 'Their note', accessorFn: (e) => e.request_note || '—', meta: { detailOnly: true } },
        { id: 'amount', header: 'Price', accessorFn: (e) => e.amount || 0, cell: ({ row: { original: e } }) => kes(e.amount) },
        { id: 'status', header: 'Status', accessorFn: (e) => e.status, cell: ({ row: { original: e } }) => <StatusBadge status={LABEL[e.status]} colors={COLORS} /> },
    ];

    return (
        <PageShell
                title="Event quotes"
                subtitle={enabled ? 'Organisers without a plan ask for a price per event. Set it here; they pay by M-Pesa or card from the event page.' : 'Pay per event is switched off (Admin → Settings). Existing quotes are listed here.'}
                breadcrumbs={[{ label: 'Event quotes' }]}
                rootRoute="admin.dashboard"
                stats={[
                    { label: 'To price', value: count('requested') },
                    { label: 'Awaiting payment', value: count('quoted') },
                    { label: 'Paid', value: count('paid') },
                ]}
        >

            <ViewSwitcher
                label="Quote status"
                views={[
                    { id: 'requested', label: 'To price', count: count('requested'), icon: BadgeDollarSign },
                    { id: 'quoted', label: 'Quoted', count: count('quoted'), icon: Receipt },
                    { id: 'paid', label: 'Paid', count: count('paid'), icon: CheckCircle2 },
                    { id: 'all', label: 'All', count: events.length, icon: List },
                ]}
                value={view}
                onChange={setView}
            />

            <DataTable
                data={shown}
                columns={columns}
                searchPlaceholder="Search events or organisers..."
                rowActions={[{
                    key: 'price',
                    label: (e) => (e.status === 'requested' ? 'Set price' : 'Change price'),
                    icon: BadgeDollarSign,
                    variant: 'main',
                    hidden: (e) => e.status === 'paid',
                    onClick: openPricing,
                }]}
                emptyIcon={Receipt}
                emptyMessage={events.length ? 'Nothing here' : 'No quote requests yet'}
            />

            <GlassModal isOpen={!!pricing} onClose={() => setPricing(null)} title={pricing ? `Price ${pricing.name}` : 'Price'} maxWidth="md">
                {pricing && (
                    <form onSubmit={submit} className="event-quotes__form">
                        <p className="event-quotes__summary">
                            {pricing.venue} · {dateRange(pricing.starts_on, pricing.ends_on)} · about {(pricing.expected_attendees || 0).toLocaleString()} attendees
                            {pricing.request_note && <><br />“{pricing.request_note}”</>}
                        </p>
                        <FormField label="Price (KES)" required error={form.errors.quote_amount}>
                            <TextInput id="quote-amount" type="number" value={form.data.quote_amount} onChange={(e) => form.setData('quote_amount', e.target.value)} placeholder="e.g. 15000" required />
                        </FormField>
                        <FormField label="Note to the organiser (optional)" hint="Shown with the price, e.g. what it covers." error={form.errors.quote_note}>
                            <TextInput id="quote-note" value={form.data.quote_note} onChange={(e) => form.setData('quote_note', e.target.value)} />
                        </FormField>
                        <FormActions>
                            <PillButton variant="ghost" onClick={() => setPricing(null)}>Cancel</PillButton>
                            <PillButton variant="primary" type="submit" disabled={form.processing} icon={<BadgeDollarSign size={16} />}>Send quote</PillButton>
                        </FormActions>
                    </form>
                )}
            </GlassModal>
        </PageShell>
    );
}
