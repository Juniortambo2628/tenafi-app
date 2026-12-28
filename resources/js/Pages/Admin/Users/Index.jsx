import { refusal } from '@/lib/closing';
import React, { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import { useConfirm } from '@/hooks/useConfirm';
import PageShell from '@/Layouts/PageShell';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import DataTable from '@/Components/Dashboard/DataTable';
import BulkActions from '@/Components/Dashboard/BulkActions';
import { ContactRound, Eye, House, Inbox, Plus, ShieldCheck, Trash2, UserRound, Users } from 'lucide-react';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import './Index.css';
import { formatDay } from '@/lib/dates';

export default function Index({ users, stats, filters }) {
    const data = useMemo(() => users.data || users, [users]);
    const [selectedRows, setSelectedRows] = useState([]);
    const { confirm, ConfirmDialogEl } = useConfirm();

    const summaryStats = useMemo(() => [
        { label: 'Total Users', value: stats.total },
        { label: 'Hosts', value: stats.hosts },
        { label: 'New This Month', value: stats.new_month },
    ], [stats]);

    // The list again, searched or narrowed to one role.
    const list = (changes) => router.get(route('admin.users.index'), { search: filters?.search, role: filters?.role, ...changes }, { preserveState: true, replace: true });

    const columns = useMemo(() => [
        {
            header: 'Name',
            id: 'name',
            accessorFn: (user) => `${user.first_name} ${user.last_name ?? ''}`,
            cell: ({ getValue }) => getValue(),
        },
        {
            header: 'Email',
            accessorKey: 'email',
        },
        {
            header: 'Role',
            accessorKey: 'role',
            cell: info => <StatusBadge status={info.getValue()} />
        },
        {
            header: 'Joined',
            accessorKey: 'created_at',
            cell: info => formatDay(info.getValue())
        }
    ], []);

    const remove = async (user) => {
        const result = await confirm({
            title: 'Delete user',
            message: `Delete user "${user.first_name} ${user.last_name ?? ''}" and everything in it? Records of what was paid stay.`,
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (!result) return;
        router.delete(route('admin.users.destroy', user.id), {
            preserveScroll: true,
            onError: () => notify.error('Failed to delete user'),
        });
    };

    const rowActions = [
        { key: 'open', label: 'Open', icon: Eye, variant: 'main', href: (user) => route('admin.users.show', user.id) },
        { key: 'delete', label: 'Delete', icon: Trash2, variant: 'danger', onClick: remove },
    ];

    const bulkActions = [
        {
            label: 'Delete',
            icon: <Trash2 size={16} />,
            variant: 'danger',
            onClick: async () => {
                const result = await confirm({
                    title: 'Delete Users',
                    message: `Delete ${selectedRows.length} user(s)?`,
                    confirmLabel: 'Delete',
                    variant: 'danger',
                });
                if (result) {
                    let refused = 0;
                    for (const id of selectedRows) {
                        await new Promise((resolve, reject) => {
                            router.delete(route('admin.users.destroy', id), {
                                preserveScroll: true,
                                onSuccess: (page) => { if (refusal(page)) refused += 1; resolve(); },
                                onError: reject,
                            });
                        });
                    }
                    notify.success(`${selectedRows.length - refused} user(s) deleted${refused ? `, ${refused} can’t be yet` : ''}`);
                    setSelectedRows([]);
                }
            },
        },
    ];

    return (
        <PageShell
            headTitle="Users"
                title="User Management"
                subtitle={stats.signups_waiting
                    ? `Everyone with an account. ${stats.signups_waiting} ${stats.signups_waiting === 1 ? 'sign-up is' : 'sign-ups are'} still waiting for one.`
                    : 'Everyone with an account.'}
                breadcrumbs={[{ label: 'Users', href: route('admin.users.index') }]}
                rootRoute="admin.dashboard"
                stats={summaryStats}
                actions={[
                    stats.signups_waiting > 0 && { label: 'Sign-ups Waiting', icon: <Inbox size={16} />, href: route('admin.registrations.index', { stage: 'waiting' }) },
                    { label: 'Add User', variant: 'primary', icon: <Plus size={16} />, href: route('admin.users.create') },
                ].filter(Boolean)}
        >

            <ViewSwitcher
                label="Users"
                views={[
                    { id: 'all', label: 'Everyone', icon: Users, count: stats.total },
                    { id: 'host', label: 'Hosts', icon: House, count: stats.hosts },
                    { id: 'staff', label: 'Staff', icon: UserRound, count: stats.staff },
                    { id: 'guest', label: 'Guests', icon: ContactRound, count: stats.guests },
                    { id: 'admin', label: 'Admins', icon: ShieldCheck, count: stats.admins },
                ]}
                value={filters?.role || 'all'}
                onChange={(id) => list({ role: id === 'all' ? undefined : id })}
            />

            <DataTable
                emptyMessage="No users found"
                data={data}
                columns={columns}
                rowActions={rowActions}
                searchPlaceholder="Search users..."
                searchValue={filters?.search || ''}
                onSearch={(search) => list({ search })}
                serverPagination={users}
                enableSelection
                selectedIds={selectedRows}
                onSelectionChange={setSelectedRows}
            />

            <BulkActions
                selectedCount={selectedRows.length}
                onSelectionChange={setSelectedRows}
                onClearSelection={() => setSelectedRows([])}
                actions={bulkActions}
            />
            {ConfirmDialogEl}
        </PageShell>
    );
}
