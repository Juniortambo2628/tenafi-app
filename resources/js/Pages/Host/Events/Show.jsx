import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { BadgeCheck, CalendarDays, PencilLine, Receipt, Trash2, Users, Send, Link2, ExternalLink } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import PillButton from '@/Components/Dashboard/PillButton';
import GlassModal from '@/Components/GlassModal';
import EventForm from '@/Components/Events/EventForm';
import EventPayment from '@/Components/Events/EventPayment';
import { notify } from '@/Components/Toast';
import { useConfirm } from '@/hooks/useConfirm';
import { STATUS_LABEL, STATUS_COLORS, dateRange } from '@/Components/Events/eventFormat';

/** One event: when and where, its question and sponsor, and who came. */
export default function EventShow({ event, attendees, stats, venues, sponsorReport = null, messageUrl = null, payment = null }) {
    const [editing, setEditing] = useState(false);
    // An event still to be paid for opens on that.
    const [view, setView] = useState(payment && payment.status !== 'paid' ? 'payment' : 'attendees');
    const { confirm, ConfirmDialogEl } = useConfirm();

    const copyReport = async () => {
        try {
            await navigator.clipboard.writeText(sponsorReport.url);
            notify.success('Link copied. Anyone with it can see this sponsor report.');
        } catch {
            notify.error('Couldn’t copy. Use “Open report” and copy the address instead.');
        }
    };

    const remove = async () => {
        const ok = await confirm({
            title: 'Delete event',
            message: `Delete "${event.name}"? Its attendee list goes too; the people stay on your list.`,
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (ok) router.delete(route('host.events.destroy', event.id), { onSuccess: () => notify.success('Event deleted') });
    };

    const columns = [
        {
            id: 'name',
            header: 'Attendee',
            accessorFn: (a) => a.name,
            cell: ({ row: { original: a } }) => <Stack title={a.name || 'No name'} sub={a.contact} />,
        },
        { id: 'type', header: 'New or returning', accessorFn: (a) => (a.returning ? 'Returning' : 'New') },
        { id: 'days', header: 'Days', accessorFn: (a) => a.days },
        ...(event.question ? [{ id: 'answer', header: event.question, accessorFn: (a) => a.answer || '—' }] : []),
        { id: 'opted', header: 'Offers', accessorFn: (a) => (a.opted_in ? 'Opted in' : '—') },
    ];

    return (
        <PageShell
                title={event.name}
                subtitle={`${dateRange(event.starts_on, event.ends_on)} · ${event.venue}`}
                breadcrumbs={[{ label: 'Events', href: route('host.events.index') }, { label: event.name }]}
                rootRoute="host.dashboard"
                actions={[
                    ...(messageUrl ? [{ label: 'Message attendees', icon: <Send size={16} />, href: messageUrl, variant: 'primary' }] : []),
                    { label: 'Edit', icon: <PencilLine size={16} />, onClick: () => setEditing(true) },
                    { label: 'Delete', variant: 'danger', icon: <Trash2 size={16} />, onClick: remove },
                ]}
                stats={[
                    { label: 'Attendees', value: stats.attendees },
                    { label: 'Returning', value: stats.returning },
                    { label: 'Opted in to offers', value: stats.optedIn },
                    ...(event.question ? [{ label: 'Answered the question', value: stats.answered }] : []),
                ]}
        >

            <ViewSwitcher
                label="Event"
                views={[
                    payment && { id: 'payment', label: payment.status === 'paid' ? 'Payment' : 'Pay for this event', icon: <Receipt size={14} /> },
                    { id: 'attendees', label: 'Who came', count: stats.attendees || undefined, icon: <Users size={14} /> },
                    sponsorReport && { id: 'sponsor', label: 'Sponsor report', icon: <BadgeCheck size={14} /> },
                    { id: 'details', label: 'Details', icon: <CalendarDays size={14} /> },
                ].filter(Boolean)}
                value={view}
                onChange={setView}
            />

            {view === 'payment' && payment && <EventPayment event={event} payment={payment} />}

            {view === 'details' && (
                <TitledCard title="Details" text="While the event runs, everyone who signs in to the venue’s WiFi is added to its list.">
                    <Facts items={[
                        ['Status', <StatusBadge status={STATUS_LABEL[event.status]} colors={STATUS_COLORS} />],
                        ['Extra question', event.question || 'None'],
                        ['Sponsor', event.sponsor?.name || 'None'],
                        ['Sponsor message', event.sponsor?.message || '—'],
                    ]} />
                </TitledCard>
            )}

            {view === 'sponsor' && sponsorReport && (
                <TitledCard
                    title={`Sponsor report · ${event.sponsor?.name}`}
                    text="Share the link with the sponsor. It shows these numbers and the top answers, no login needed."
                    end={(
                        <div className="flex flex-wrap gap-2">
                            <PillButton variant="ghost" icon={<Link2 size={14} />} onClick={copyReport}>Copy link</PillButton>
                            <PillButton variant="ghost" icon={<ExternalLink size={14} />} href={sponsorReport.url} external>Open report</PillButton>
                        </div>
                    )}
                >
                    <Facts items={[
                        ['Saw the sponsor screen', sponsorReport.views.toLocaleString()],
                        ['Attendees', sponsorReport.attendees.toLocaleString()],
                        ['Answered the question', sponsorReport.answered.toLocaleString()],
                        ['Tapped the offer', sponsorReport.clicks.toLocaleString()],
                    ]} />
                </TitledCard>
            )}

            {view === 'attendees' && (
                <DataTable
                    title="Who came"
                    data={attendees.data}
                    columns={columns}
                    serverPagination={attendees}
                    emptyIcon={Users}
                    emptyMessage={event.status === 'upcoming' ? 'Attendees appear here once the event starts' : 'No attendees yet'}
                />
            )}

            <GlassModal isOpen={editing} onClose={() => setEditing(false)} title="Edit event" maxWidth="lg">
                <EventForm event={event} venues={venues} onDone={() => { setEditing(false); notify.success('Event saved'); }} onCancel={() => setEditing(false)} />
            </GlassModal>

            {ConfirmDialogEl}
        </PageShell>
    );
}
