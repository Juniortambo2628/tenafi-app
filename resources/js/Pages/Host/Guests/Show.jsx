import React, { useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import Facts, { Rows, TitledCard } from '@/Components/Dashboard/Facts';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import GlassModal from '@/Components/GlassModal';
import { FormActions, FormField, TextArea, TextInput } from '@/Components/Forms/FormPrimitives';
import PillButton from '@/Components/Dashboard/PillButton';
import { Activity, Mail, MessageCircle, Pencil, Save, StickyNote, User } from 'lucide-react';
import StayDates, { stayText } from '@/Components/Guests/StayDates';
import { notify } from '@/Components/Toast';

const formatDate = (iso) => new Date(iso).toLocaleDateString('en-KE', { day: 'numeric', month: 'short', year: 'numeric' });

export default function GuestShow({ guest, activity = [] }) {
    const [editing, setEditing] = useState(false);
    const [view, setView] = useState('contact');
    const { account } = usePage().props.auth || {};
    const isRentals = !account || account.type === 'host';
    const name = [guest.first_name, guest.last_name].filter(Boolean).join(' ');

    const details = useForm({
        first_name: guest.first_name || '',
        last_name: guest.last_name || '',
        email: guest.email || '',
        phone: guest.phone || '',
        check_in: guest.check_in?.slice(0, 10) || '',
        check_out: guest.check_out?.slice(0, 10) || '',
    });
    const notes = useForm({ notes: guest.notes || '' });

    const saveDetails = (e) => {
        e.preventDefault();
        details.put(route('host.guests.update', guest.id), {
            preserveScroll: true,
            onSuccess: () => { setEditing(false); notify.success('Guest updated'); },
        });
    };

    const saveNotes = (e) => {
        e.preventDefault();
        notes.put(route('host.guests.update', guest.id), {
            preserveScroll: true,
            onSuccess: () => notify.success('Notes saved'),
        });
    };

    const whatsapp = guest.phone ? `https://wa.me/${guest.phone.replace(/\D/g, '')}` : null;

    const actions = [
        { label: 'Edit Guest', icon: <Pencil size={16} />, onClick: () => setEditing(true) },
        whatsapp && { label: 'WhatsApp', variant: 'primary', icon: <MessageCircle size={16} />, onClick: () => window.open(whatsapp, '_blank', 'noopener') },
        !whatsapp && guest.email && { label: 'Email', variant: 'primary', icon: <Mail size={16} />, onClick: () => { window.location.href = `mailto:${guest.email}`; } },
    ].filter(Boolean);

    const stats = [
        { label: 'Total Visits', value: guest.total_visits || 0 },
        { label: 'Last Connection', value: guest.last_connected ? formatDate(guest.last_connected) : 'Never' },
    ];

    return (
        <PageShell
            headTitle={`Guest: ${name}`}
                title={name}
                breadcrumbs={[{ label: 'Guests', href: route('host.guests.index') }, { label: name }]}
                actions={actions}
                stats={stats}
        >
            <ViewSwitcher
                label="Guest"
                views={[
                    { id: 'contact', label: 'Contact', icon: <User size={14} /> },
                    { id: 'activity', label: 'Activity', icon: <Activity size={14} />, count: activity.length || undefined },
                    { id: 'notes', label: 'Internal notes', icon: <StickyNote size={14} /> },
                ]}
                value={view}
                onChange={setView}
            />

            {view === 'contact' && (
                <TitledCard
                    title="Contact information"
                    text={guest.marketing_opt_in || !guest.consented_at
                        ? `This guest can receive your campaigns${guest.total_visits > 1 ? ` and has visited ${guest.total_visits} times` : ''}.`
                        : 'This guest agreed to visit messages only, so campaigns skip them.'}
                >
                    <Facts items={[
                        ['Email address', guest.email || 'Not provided'],
                        ['Phone number', guest.phone || 'Not provided'],
                        isRentals && ['Stay', stayText(guest) || 'No dates yet. Add them with Edit Guest.'],
                        ['Consent', `${guest.consented_at ? `Agreed ${formatDate(guest.consented_at)}` : 'Not recorded'}${guest.marketing_opt_in ? ' · Opted in to offers' : ''}`],
                        ['Associated property', [guest.property?.name, guest.property?.address].filter(Boolean).join(', ')],
                        guest.consent_text && ['What they agreed to', `“${guest.consent_text}”`],
                    ]} />
                </TitledCard>
            )}

            {view === 'activity' && (
                <TitledCard title="Activity" text={`${guest.total_visits || 0} ${(guest.total_visits || 0) === 1 ? 'visit' : 'visits'}`}>
                    <Rows empty="No activity yet." rows={activity.map((event, i) => ({ id: i, title: event.label, sub: event.detail, end: formatDate(event.at) }))} />
                </TitledCard>
            )}

            {view === 'notes' && (
                <TitledCard title="Internal notes" text="Only you and your team see these.">
                    <form onSubmit={saveNotes}>
                        <TextArea aria-label="Internal notes" rows={8} placeholder="Add private notes about this guest..." value={notes.data.notes} onChange={(e) => notes.setData('notes', e.target.value)} />
                        <FormActions><PillButton icon={<Save size={16} />} disabled={notes.processing || !notes.isDirty}>Save Notes</PillButton></FormActions>
                    </form>
                </TitledCard>
            )}

            <GlassModal isOpen={editing} onClose={() => setEditing(false)} title="Edit guest" maxWidth="md">
                <form onSubmit={saveDetails} className="space-y-4">
                    {[
                        ['first_name', 'First name', 'text'],
                        ['last_name', 'Last name', 'text'],
                        ['phone', 'Phone (WhatsApp)', 'tel'],
                        ['email', 'Email', 'email'],
                    ].map(([key, label, type]) => (
                        <FormField key={key} label={label} error={details.errors[key]}>
                            <TextInput type={type} value={details.data[key]} onChange={(e) => details.setData(key, e.target.value)} />
                        </FormField>
                    ))}
                    {isRentals && <StayDates data={details.data} setData={details.setData} errors={details.errors} />}
                    <FormActions>
                        <PillButton variant="ghost" onClick={() => setEditing(false)}>Cancel</PillButton>
                        <PillButton disabled={details.processing}>Save</PillButton>
                    </FormActions>
                </form>
            </GlassModal>
        </PageShell>
    );
}
