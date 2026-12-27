import React, { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import { useConfirm } from '@/hooks/useConfirm';
import PageShell from '@/Layouts/PageShell';
import DataTable from '@/Components/Dashboard/DataTable';
import BulkActions from '@/Components/Dashboard/BulkActions';
import { User, Eye, Trash2, Plus } from 'lucide-react';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import './Index.css';

export default function Index({ users, stats }) {
    const data = useMemo(() => users.data || users, [users]);
    const [selectedRows, setSelectedRows] = useState([]);
    const { confirm, ConfirmDialogEl } = useConfirm();

    const summaryStats = useMemo(() => [
        { label: 'Total Users', value: stats?.total ?? data.length },
        { label: 'Active', value: stats?.active ?? data.filter(u => u.role === 'host').length },
        { label: 'Admins', value: stats?.admins ?? data.filter(u => u.role === 'admin').length },
        { label: 'New This Month', value: stats?.new_month ?? 0 },
    ], [data, stats]);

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
            cell: info => new Date(info.getValue()).toLocaleDateString()
        }
    ], []);

    const remove = async (user) => {
        const result = await confirm({
            title: 'Delete user',
            message: `Delete user "${user.first_name} ${user.last_name ?? ''}"?`,
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (!result) return;
        router.delete(route('admin.users.destroy', user.id), {
            preserveScroll: true,
            onSuccess: () => notify.success('User deleted'),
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
                    for (const id of selectedRows) {
                        await new Promise((resolve, reject) => {
                            router.delete(route('admin.users.destroy', id), {
                                preserveScroll: true,
                                onSuccess: resolve,
                                onError: reject,
                            });
                        });
                    }
                    notify.success(`${selectedRows.length} user(s) deleted`);
                    setSelectedRows([]);
                }
            },
        },
    ];

    return (
        <PageShell
            headTitle="Users"
                title="User Management"
                subtitle="Manage users and assign roles"
                breadcrumbs={[{ label: 'Users', href: route('admin.users.index') }]}
                rootRoute="admin.dashboard"
                stats={summaryStats}
                actions={[
                    { label: 'Add User', variant: 'primary', icon: <Plus size={16} />, href: route('admin.users.create') },
                ]}
        >

            <DataTable
                emptyMessage="No users found"
                data={data}
                columns={columns}
                rowActions={rowActions}
                searchPlaceholder="Search users..."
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
