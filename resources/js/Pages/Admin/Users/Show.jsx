import React, { useState } from 'react';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import { router, useForm } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import PillButton from '@/Components/Dashboard/PillButton';
import PageShell from '@/Layouts/PageShell';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import GlassModal from '@/Components/GlassModal';
import { FormActions, FormField, Select } from '@/Components/Forms/FormPrimitives';
import { ArrowLeft, Send, Shield, ShieldCheck, Trash2, User } from 'lucide-react';
import PlaceSelect from '@/Components/Forms/PlaceSelect';
import { useConfirm } from '@/hooks/useConfirm';
import { formatDay, formatDayTime } from '@/lib/dates';

const ROLES = [
    { value: 'admin', label: 'Admin' },
    { value: 'host', label: 'Host' },
    { value: 'staff', label: 'Staff' },
    { value: 'guest', label: 'Guest' },
];

export default function UserShow({ user, worksAt, places }) {
    const { confirm, ConfirmDialogEl } = useConfirm();
    const { delete: destroy, processing } = useForm();
    const [view, setView] = useState('profile');
    const [editingRole, setEditingRole] = useState(false);
    const [newRole, setNewRole] = useState(user.role);
    const [place, setPlace] = useState('');
    const [placeError, setPlaceError] = useState(null);

    const breadcrumbs = [
        { label: 'Users', href: route('admin.users.index') },
        { label: `${user.first_name} ${user.last_name ?? ''}`.trim() },
    ];

    const handleDelete = async () => {
        const ok = await confirm({
            title: 'Delete User',
            message: `Are you sure you want to delete ${user.first_name} ${user.last_name}? This action cannot be undone.`,
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (ok) destroy(route('admin.users.destroy', user.id));
    };

    const sendLink = async () => {
        const ok = await confirm({
            title: 'Send a new link?',
            message: `${user.first_name} gets a link to choose a password, by ${[user.email && 'email', user.phone_number && 'WhatsApp or SMS'].filter(Boolean).join(' and ')}. It works for 7 days. Their password now keeps working until they choose a new one.`,
            confirmLabel: 'Send Link',
            variant: 'primary',
        });
        if (ok) router.post(route('admin.users.invite', user.id), {}, { preserveScroll: true });
    };

    const handleRoleChange = () => {
        const needsPlace = newRole === 'staff' && !worksAt.length;
        if (newRole === user.role && !place && !needsPlace) {
            setEditingRole(false);
            return;
        }
        router.put(route('admin.users.update', user.id), { role: newRole, ...(newRole === 'staff' && { property_id: place || null }) }, {
            preserveScroll: true,
            onSuccess: () => cancelRole(newRole),
            onError: (errors) => { setPlaceError(errors.property_id ?? null); if (!errors.property_id) notify.error('Failed to update role'); },
        });
    };

    const cancelRole = (role = user.role) => { setEditingRole(false); setNewRole(role); setPlace(''); setPlaceError(null); };

    const roleTones = { admin: 'brand', host: 'info', staff: 'warning', guest: 'success' };

    return (
        <PageShell
                title={`${user.first_name} ${user.last_name ?? ''}`.trim()}
                breadcrumbs={breadcrumbs}
                rootRoute="admin.dashboard"
                actions={[
                    { label: 'Back', icon: <ArrowLeft size={16} />, href: route('admin.users.index') },
                    { label: 'Change role', variant: 'primary', icon: <Shield size={16} />, onClick: () => setEditingRole(true) },
                    user.role !== 'guest' && { label: 'Send a new link', icon: <Send size={16} />, onClick: sendLink },
                    { label: 'Delete User', variant: 'danger', icon: <Trash2 size={16} />, disabled: processing, onClick: handleDelete },
                ].filter(Boolean)}
        >
            <ViewSwitcher
                label="User"
                views={[
                    { id: 'profile', label: 'Profile', icon: User },
                    { id: 'access', label: 'Role and access', icon: ShieldCheck },
                ]}
                value={view}
                onChange={setView}
            />
            <TitledCard title={view === 'profile' ? 'Profile' : 'Role and access'} text={`Joined ${formatDay(user.created_at)}`}>
                <Facts items={view === 'profile' ? [
                    ['Name', `${user.first_name} ${user.last_name ?? ''}`.trim()],
                    ['Email', user.email],
                    ['Phone', user.phone_number],
                ] : [
                    ['Role', <StatusBadge status={user.role} colors={roleTones} />],
                    user.role === 'staff' && ['Works at', worksAt.join(', ') || 'No property yet: they see nothing'],
                    ['Email check', user.email_verified_at ? 'Verified' : 'Not verified'],
                    ['Last signed in', formatDayTime(user.last_login, 'Not recorded')],
                ]} />
            </TitledCard>

            <GlassModal isOpen={editingRole} onClose={() => cancelRole()} title="Change role" maxWidth="sm">
                <form onSubmit={(e) => { e.preventDefault(); handleRoleChange(); }} className="space-y-4">
                    <FormField label="Role">
                        <Select value={newRole} onChange={(e) => setNewRole(e.target.value)}>
                            {ROLES.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
                        </Select>
                    </FormField>
                    {newRole === 'staff' && (
                        <PlaceSelect
                            places={places}
                            value={place}
                            onChange={setPlace}
                            error={placeError}
                            required={!worksAt.length}
                            empty={worksAt.length ? 'Where they work now' : undefined}
                        />
                    )}
                    <FormActions>
                        <PillButton variant="ghost" onClick={() => cancelRole()}>Cancel</PillButton>
                        <PillButton>Save</PillButton>
                    </FormActions>
                </form>
            </GlassModal>
            {ConfirmDialogEl}
        </PageShell>
    );
}
