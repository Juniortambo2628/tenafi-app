import React, { useState } from 'react';
import PageShell from '@/Layouts/PageShell';
import { router, useForm } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import BulkActions from '@/Components/Dashboard/BulkActions';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import PillButton from '@/Components/Dashboard/PillButton';
import GlassModal from '@/Components/GlassModal';
import { FormField, TextInput, FormActions, Select } from '@/Components/Forms/FormPrimitives';
import { useConfirm } from '@/hooks/useConfirm';
import { Archive, Hourglass, List, PencilLine, RotateCcw, Trash2, UserCheck, UserPlus, UserRound } from 'lucide-react';
import './Index.css';
import { formatDay, formatDayTime } from '@/lib/dates';

// Where a sign-up stands (the server works it out from the account itself).
const STAGES = {
    waiting: { label: 'Waiting', tone: 'warning', icon: Hourglass },
    account: { label: 'Joined', tone: 'success', icon: UserCheck },
    closed: { label: 'Closed', tone: 'neutral', icon: Archive },
};

// "customersPerDay" / "primary_platform" -> "Customers Per Day" / "Primary Platform"
const humanize = (key) => key.replace(/([a-z])([A-Z])/g, '$1 $2').replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

const NOT_GIVEN = 'Not given';

// The name they gave, never what kind of place it is: hosts are not asked for a name.
const placeName = (item) => item.business_name || item.answers?.eventName || null;

// "Café", "Entire Place", "Wedding": the kind of place or event, when the form asked.
const placeKind = (item) => item.answers?.businessType || item.answers?.eventType
    || (item.property_type && item.property_type !== 'other' ? humanize(item.property_type) : null);

const cameFrom = (item) => {
    if (item.source_page === 'callback') return 'asked for a call back';
    return item.source_page ? `on the /${item.source_page} page` : 'on the old waitlist form';
};

export default function RegistrationIndex({ registrations, filters = {}, counts = {} }) {
    const [selectedIds, setSelectedIds] = useState([]);
    const { confirm, ConfirmDialogEl } = useConfirm();

    // The list again, for another stage, kind or search.
    const list = (changes) => router.get(route('admin.registrations.index'),
        Object.fromEntries(Object.entries({ ...filters, ...changes }).filter(([, v]) => v)),
        { preserveState: true, replace: true });

    const handleStatusChange = (id, status) => {
        router.put(route('admin.registrations.update', id), { status }, {
            preserveScroll: true,
            onSuccess: () => notify.success(status === 'inactive' ? 'Sign-up closed' : 'Sign-up reopened'),
            onError: () => notify.error('Could not update the sign-up'),
        });
    };

    // Create the account and invite by every channel the sign-up gave us.
    // "Edit details": a call-back lead arrives with a number only; the team adds what they learn on the call.
    const [editing, setEditing] = useState(null);
    const details = useForm({ first_name: '', last_name: '', email: '', business_name: '', location: '' });
    const openDetails = (item) => {
        details.setData({ first_name: item.first_name || '', last_name: item.last_name || '', email: item.email || '', business_name: item.business_name || '', location: item.location || '' });
        details.clearErrors();
        setEditing(item);
    };
    const saveDetails = (e) => {
        e.preventDefault();
        details.put(route('admin.registrations.update', editing.id), {
            preserveScroll: true,
            onSuccess: () => { notify.success('Details saved'); setEditing(null); },
        });
    };

    const inviteChannels = (item) => [item.email && 'email', item.phone && 'whatsapp'].filter(Boolean);

    const convertOne = (item) => new Promise((resolve, reject) => {
        router.post(route('admin.registrations.convert', item.id), { channels: inviteChannels(item) }, {
            preserveScroll: true,
            onSuccess: (page) => {
                const { success, error } = page.props.flash || {};
                error ? notify.error(error) : notify.success(success || 'Account created');
                resolve();
            },
            onError: () => { notify.error('Could not create the account'); reject(); },
        });
    });

    const handleConvert = async (item) => {
        if (!item.first_name) {
            notify.error('Call them first: add their name, then create the account.');
            openDetails(item);
            return;
        }
        const via = inviteChannels(item).map((c) => (c === 'whatsapp' ? 'WhatsApp' : 'email')).join(' and ');
        const ok = await confirm({
            title: item.user_id ? 'Re-send invite' : 'Create account',
            message: item.user_id
                ? `Send ${item.first_name} a new sign-in link by ${via}?`
                : item.has_login
                    ? `${item.first_name} already has a login, so this place goes on it. If they’ve never signed in, they also get an invitation by ${via}.`
                    : `Create a TenaFi account for ${item.first_name} with their plan and a first property, and invite them by ${via}?`,
            confirmLabel: item.user_id ? 'Re-send' : 'Create & invite',
        });
        if (ok) await convertOne(item).catch(() => {});
    };

    const handleDelete = async (item) => {
        const ok = await confirm({
            title: 'Delete sign-up',
            message: `Delete the sign-up from ${item.first_name || item.phone || item.email}? This can’t be undone.`,
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (!ok) return;
        router.delete(route('admin.registrations.destroy', item.id), {
            preserveScroll: true,
            onSuccess: () => notify.success('Sign-up deleted'),
            onError: () => notify.error('Could not delete the sign-up'),
        });
    };

    const bulkUpdateStatus = async (ids, status) => {
        for (const id of ids) {
            await new Promise((resolve, reject) => {
                router.put(route('admin.registrations.update', id), { status }, {
                    preserveScroll: true,
                    onSuccess: resolve,
                    onError: reject,
                });
            });
        }
    };

    const bulkDelete = async (ids) => {
        for (const id of ids) {
            await new Promise((resolve, reject) => {
                router.delete(route('admin.registrations.destroy', id), {
                    preserveScroll: true,
                    onSuccess: resolve,
                    onError: reject,
                });
            });
        }
    };

    const columns = [
        {
            id: 'name',
            accessorFn: (item) => `${item.first_name ?? ''} ${item.last_name ?? ''}`,
            header: 'Name',
            cell: ({ row: { original: item } }) => (
                <Stack title={item.first_name ? `${item.first_name} ${item.last_name ?? ''}` : 'Call-back request'} sub={item.email || item.phone} />
            ),
        },
        {
            id: 'email',
            accessorFn: (item) => item.email,
            header: 'Email',
            meta: { detailOnly: true },
            cell: ({ row: { original: item } }) => item.email || item.phone || '-',
        },
        {
            id: 'type',
            accessorFn: (item) => item.type,
            header: 'Type',
            cell: ({ row: { original: item } }) => humanize(item.type ?? '-'),
        },
        {
            id: 'business',
            accessorFn: (item) => placeName(item),
            header: 'Business / Property',
            cell: ({ row: { original: item } }) => <Stack title={placeName(item) || NOT_GIVEN} sub={placeKind(item)} />,
        },
        {
            id: 'location',
            accessorFn: (item) => item.location,
            header: 'Location',
            cell: ({ row: { original: item } }) => item.location || NOT_GIVEN,
        },
        {
            id: 'signed-up',
            accessorFn: (item) => item.created_at,
            header: 'Signed up',
            meta: { detailOnly: true },
            cell: ({ row: { original: item } }) => `${formatDay(item.created_at)}, ${cameFrom(item)}`,
        },
        {
            id: 'units',
            accessorFn: (item) => item.units,
            header: 'Units',
            meta: { detailOnly: true },
            cell: ({ row: { original: item } }) => item.units || item.answers?.locations || '-',
        },
        {
            id: 'phone',
            accessorFn: (item) => item.phone,
            header: 'Phone',
            meta: { detailOnly: true },
            cell: ({ row: { original: item } }) => item.phone || '-',
        },
        {
            id: 'answers',
            accessorFn: (item) => null,
            header: 'Other answers',
            meta: { detailOnly: true },
            cell: ({ row: { original: item } }) => {
                const rows = Object.entries({
                    primary_platform: item.primary_platform,
                    biggest_challenge: item.biggest_challenge,
                    referral_source: item.referral_source,
                    ...(item.answers || {}),
                }).filter(([, v]) => v !== null && v !== undefined && v !== '');
                return rows.length ? (
                    <ul className="registrations-page__answers">
                        {rows.map(([k, v]) => <li key={k}><strong>{humanize(k)}:</strong> {Array.isArray(v) ? v.join(', ') : String(v)}</li>)}
                    </ul>
                ) : '-';
            },
        },
        {
            id: 'account',
            accessorFn: (item) => item.user?.email,
            header: 'Account',
            meta: { detailOnly: true },
            cell: ({ row: { original: item } }) => {
                if (item.user) return [`${item.user.first_name} ${item.user.last_name ?? ''}`.trim(), item.user.email].filter(Boolean).join(', ');
                return item.has_login ? 'They made a login themselves. Create the account to set it up.' : 'None yet';
            },
        },
        {
            id: 'consent',
            accessorFn: (item) => item.consented_at,
            header: 'Consent',
            meta: { detailOnly: true },
            cell: ({ row: { original: item } }) => item.consented_at
                ? <span className="registrations-page__consent">{formatDayTime(item.consented_at)} via /{item.source_page}: “{item.consent_text}”</span>
                : '-',
        },
        {
            id: 'status',
            accessorFn: (item) => STAGES[item.stage].label,
            header: 'Status',
            cell: ({ row: { original: item } }) => <StatusBadge status={STAGES[item.stage].label} tone={STAGES[item.stage].tone} />,
        },
    ];

    const tableActions = [
        {
            key: 'details',
            label: 'Edit details',
            icon: <PencilLine size={14} />,
            onClick: openDetails,
        },
        {
            key: 'convert',
            label: (item) => (item.user_id ? 'Re-send invite' : 'Create account'),
            icon: UserPlus,
            variant: 'main',
            onClick: handleConvert,
        },
        {
            key: 'account',
            label: 'Open account',
            icon: UserRound,
            hidden: (item) => !item.user,
            href: (item) => route(item.user.role === 'host' ? 'admin.hosts.show' : 'admin.users.show', item.user.id),
        },
        {
            key: 'close',
            label: 'Close',
            icon: <Archive size={14} />,
            hidden: (item) => item.stage !== 'waiting',
            onClick: (item) => handleStatusChange(item.id, 'inactive'),
        },
        {
            key: 'reopen',
            label: 'Reopen',
            icon: <RotateCcw size={14} />,
            hidden: (item) => item.stage !== 'closed',
            onClick: (item) => handleStatusChange(item.id, 'active'),
        },
        {
            key: 'delete',
            label: 'Delete',
            icon: <Trash2 size={14} />,
            variant: 'danger',
            onClick: (item) => handleDelete(item),
        },
    ];

    const bulkActions = [
        {
            label: 'Create accounts',
            icon: <UserPlus size={16} />,
            variant: 'success',
            onClick: async () => {
                const items = registrations.data.filter((r) => selectedIds.includes(r.id) && r.stage === 'waiting');
                if (!items.length) {
                    notify.error('The ones you picked are not waiting for an account.');
                    return;
                }
                const ok = await confirm({
                    title: 'Create accounts',
                    message: `Create accounts for ${items.length} sign-up(s) and invite each by email and/or WhatsApp?`,
                    confirmLabel: 'Create & invite',
                });
                if (!ok) return;
                for (const item of items) {
                    await convertOne(item).catch(() => {});
                }
                setSelectedIds([]);
            },
        },
        {
            label: 'Close',
            icon: <Archive size={16} />,
            variant: 'warning',
            onClick: async () => {
                const ids = registrations.data.filter((r) => selectedIds.includes(r.id) && r.stage === 'waiting').map((r) => r.id);
                await bulkUpdateStatus(ids, 'inactive');
                notify.success(`${ids.length} sign-up(s) closed`);
                setSelectedIds([]);
            },
        },
        {
            label: 'Delete',
            icon: <Trash2 size={16} />,
            variant: 'danger',
            onClick: async () => {
                const ok = await confirm({
                    title: 'Delete sign-ups',
                    message: `Are you sure you want to delete ${selectedIds.length} sign-up(s)? This action cannot be undone.`,
                    confirmLabel: 'Delete',
                    variant: 'danger',
                });
                if (ok) {
                    await bulkDelete(selectedIds);
                    notify.success(`${selectedIds.length} sign-up(s) deleted`);
                    setSelectedIds([]);
                }
            },
        },
    ];

    return (
        <PageShell
            title="Sign-ups"
            breadcrumbs={[{ label: 'Sign-ups' }]}
            rootRoute="admin.dashboard"
            stats={[
                { label: 'Waiting', value: counts.waiting },
                { label: 'Joined', value: counts.account },
                { label: 'Closed', value: counts.closed },
            ]}
            subtitle="People who filled in a form on the website. They become a user once you create their account."
        >
            <ViewSwitcher
                label="Sign-ups"
                views={[
                    ...Object.entries(STAGES).map(([id, { label, icon }]) => ({ id, label, icon, count: counts[id] })),
                    { id: 'all', label: 'All', icon: List, count: counts.all },
                ]}
                value={filters.stage ?? 'all'}
                onChange={(id) => list({ stage: id === 'all' ? null : id })}
            />

            <DataTable
                data={registrations.data}
                columns={columns}
                rowActions={tableActions}
                title="Sign-ups"
                toolbar={(
                    <Select id="sign-up-kind" aria-label="Kind of sign-up" className="registrations-page__kind" value={filters.type ?? ''} onChange={(e) => list({ type: e.target.value })}>
                        <option value="">Everyone</option>
                        <option value="host">Hosts</option>
                        <option value="business">Businesses</option>
                        <option value="event">Events</option>
                    </Select>
                )}
                emptyMessage="No sign-ups here"
                enableSelection
                selectedIds={selectedIds}
                onSelectionChange={setSelectedIds}
                serverPagination={registrations}
                searchPlaceholder="Search sign-ups..."
                searchValue={filters.search || ''}
                onSearch={(search) => list({ search })}
            />


            <BulkActions
                selectedCount={selectedIds.length}
                onClearSelection={() => setSelectedIds([])}
                actions={bulkActions}
            />

            <GlassModal isOpen={!!editing} onClose={() => setEditing(null)} title={editing?.first_name ? `Edit ${editing.first_name}` : 'Call-back request'} maxWidth="lg">
                {editing && (
                    <form onSubmit={saveDetails} className="registrations-page__details">
                        <p className="registrations-page__details-phone">{editing.phone || editing.email}</p>
                        <FormField label="First name" required error={details.errors.first_name}>
                            <TextInput id="lead-first-name" value={details.data.first_name} onChange={(e) => details.setData('first_name', e.target.value)} required autoComplete="off" />
                        </FormField>
                        <FormField label="Last name" error={details.errors.last_name}>
                            <TextInput id="lead-last-name" value={details.data.last_name} onChange={(e) => details.setData('last_name', e.target.value)} autoComplete="off" />
                        </FormField>
                        <FormField label="Email" hint="Optional. The invite goes by WhatsApp without it." error={details.errors.email}>
                            <TextInput id="lead-email" type="email" value={details.data.email} onChange={(e) => details.setData('email', e.target.value)} autoComplete="off" />
                        </FormField>
                        <FormField label={editing.type === 'event' ? 'Event or venue name' : 'Business or property name'} error={details.errors.business_name}>
                            <TextInput id="lead-business" value={details.data.business_name} onChange={(e) => details.setData('business_name', e.target.value)} autoComplete="off" />
                        </FormField>
                        <FormField label="Location" hint="Their first property starts with this name and location." error={details.errors.location}>
                            <TextInput id="lead-location" value={details.data.location} onChange={(e) => details.setData('location', e.target.value)} autoComplete="off" />
                        </FormField>
                        <FormActions>
                            <PillButton type="button" variant="ghost" onClick={() => setEditing(null)}>Cancel</PillButton>
                            <PillButton type="submit" disabled={details.processing}>Save details</PillButton>
                        </FormActions>
                    </form>
                )}
            </GlassModal>

            {ConfirmDialogEl}
        </PageShell>
    );
}
