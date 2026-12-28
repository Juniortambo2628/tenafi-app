import { whatGoes } from '@/lib/closing';
import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';
import PillButton from '@/Components/Dashboard/PillButton';
import PageShell from '@/Layouts/PageShell';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { ArrowLeft, Building2, Save, Trash2, User } from 'lucide-react';
import { useConfirm } from '@/hooks/useConfirm';
import { notify } from '@/Components/Toast';
import { FormActions, FormField, Select } from '@/Components/Forms/FormPrimitives';
import { formatDay } from '@/lib/dates';

// App\Support\AccountType: what the account is called and which pages it gets.
const TYPES = [['host', 'Rentals'], ['business', 'Business'], ['event', 'Events']];
const PROFILES = [['venue', 'Venue'], ['organiser', 'Organiser'], ['both', 'Venue and organiser']];

export default function HostShow({ host, closing }) {
    const { confirm, ConfirmDialogEl } = useConfirm();
    const [view, setView] = useState('profile');
    const { delete: destroy, processing } = useForm();
    const type = useForm({ account_type: host.account_type || 'host', account_profile: host.account_profile || '' });
    const saveType = (e) => {
        e.preventDefault();
        type.transform((d) => ({ ...d, account_profile: d.account_type === 'event' ? (d.account_profile || null) : null }));
        type.put(route('admin.hosts.update', host.id), { preserveScroll: true, onSuccess: () => notify.success('Account type saved') });
    };

    const breadcrumbs = [
        { label: 'Accounts', href: route('admin.hosts.index') },
        { label: `${host.first_name} ${host.last_name}` },
    ];

    const handleDelete = async () => {
        if (closing.blockers.length) return notify.error(`It can’t be closed yet. ${closing.blockers.join(' ')}`);
        const goes = whatGoes(closing);
        const ok = await confirm({
            title: 'Close this account?',
            message: `${goes ? `This deletes ${goes} of ${host.first_name} ${host.last_name ?? ''} for good.` : `This deletes ${host.first_name} ${host.last_name ?? ''}’s account for good.`}${closing.keeps ? ' Records of what was paid stay, with their name.' : ''}`,
            confirmLabel: 'Close Account',
            variant: 'danger',
        });
        if (ok) destroy(route('admin.hosts.destroy', host.id));
    };

    return (
        <PageShell
                title={`${host.first_name} ${host.last_name}`}
                breadcrumbs={breadcrumbs}
                rootRoute="admin.dashboard"
                actions={[
                    { label: 'Back', icon: <ArrowLeft size={16} />, href: route('admin.hosts.index') },
                    { label: 'Close account', variant: 'danger', icon: <Trash2 size={16} />, disabled: processing, onClick: handleDelete },
                ]}
        >
            <ViewSwitcher
                label="Account"
                views={[
                    { id: 'profile', label: 'Profile', icon: <User size={14} /> },
                    { id: 'type', label: 'Account type', icon: <Building2 size={14} /> },
                ]}
                value={view}
                onChange={setView}
            />

            {view === 'profile' && (
                <TitledCard title="Profile" text={`Joined ${formatDay(host.created_at)}`}>
                    <Facts items={[
                        ['Email', host.email],
                        ['Phone', host.phone_number],
                        ['Places', host.properties_count],
                    ]} />
                </TitledCard>
            )}

            {view === 'type' && (
                <TitledCard title="Account type" text="What the account is called and which pages it gets.">
                <form onSubmit={saveType} className="space-y-4">
                    <FormField label="Type" error={type.errors.account_type}>
                        <Select id="account-type" value={type.data.account_type} onChange={(e) => type.setData('account_type', e.target.value)}>
                            {TYPES.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                        </Select>
                    </FormField>
                    {type.data.account_type === 'event' && (
                        <FormField label="Runs events as" hint="Changes defaults and wording only." error={type.errors.account_profile}>
                            <Select id="account-profile" value={type.data.account_profile} onChange={(e) => type.setData('account_profile', e.target.value)}>
                                <option value="">Not set</option>
                                {PROFILES.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                            </Select>
                        </FormField>
                    )}
                    <FormActions><PillButton icon={<Save size={16} />} disabled={type.processing || !type.isDirty}>Save account type</PillButton></FormActions>
                </form>
                </TitledCard>
            )}
            {ConfirmDialogEl}
        </PageShell>
    );
}
