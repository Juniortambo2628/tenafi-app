import { fullName } from '@/lib/words';
import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { CheckCircle2, CircleX, CreditCard, Hourglass, List, Users } from 'lucide-react';
import { formatDay } from '@/lib/dates';

const STATUSES = ['all', 'completed', 'pending', 'failed'];

export default function PaymentIndex({ transactions, stats, filters }) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');

    const handleSearch = (value) => {
        setSearch(value);
        router.get(route('admin.payments.index'), { search: value, status: statusFilter }, { preserveState: true, replace: true });
    };

    const handleStatusFilter = (status) => {
        setStatusFilter(status);
        router.get(route('admin.payments.index'), { search, status }, { preserveState: true, replace: true });
    };

    const columns = [
        {
            id: 'user',
            accessorFn: (item) => fullName(item.user),
            header: 'User',
            cell: ({ row: { original: item } }) => <Stack title={fullName(item.user) || 'Unknown'} sub={item.user?.email} />,
        },
        { id: 'receipt', accessorFn: (item) => item.MpesaReceiptNumber, header: 'Receipt', cell: ({ getValue }) => getValue() || '-' },
        { id: 'amount', accessorFn: (item) => Number(item.Amount), header: 'Amount', cell: ({ getValue }) => `KES ${getValue().toLocaleString()}`, meta: { align: 'right' } },
        { id: 'phone', accessorFn: (item) => item.PhoneNumber, header: 'Phone', meta: { detailOnly: true } },
        { id: 'status', accessorFn: (item) => item.Status, header: 'Status', cell: ({ getValue }) => <StatusBadge status={getValue()} /> },
        { id: 'date', accessorFn: (item) => item.created_at, header: 'Date', cell: ({ getValue }) => formatDay(getValue()) },
    ];

    const tableActions = [
        {
            key: 'view',
            label: 'Open',
            icon: CreditCard,
            variant: 'main',
            onClick: (item) => router.visit(route('admin.payments.show', item.id)),
        },
    ];

    return (
        <PageShell
            title="Payments"
            breadcrumbs={[{ label: 'Payments' }]}
            rootRoute="admin.dashboard"
            stats={[
                { label: 'Total Revenue', value: `KES ${stats.total_revenue.toLocaleString()}` },
                { label: 'Completed', value: stats.completed },
                { label: 'Pending', value: stats.pending },
                { label: 'Failed', value: stats.failed },
            ]}
            actions={[
                { label: 'Hosts', href: route('admin.payments.hosts'), variant: 'secondary', icon: <Users size={16} /> },
            ]}
        >
            <ViewSwitcher
                label="Status"
                views={STATUSES.map((status) => ({ id: status, label: status, icon: { completed: CheckCircle2, pending: Hourglass, failed: CircleX }[status.toLowerCase()] ?? List }))}
                value={statusFilter}
                onChange={handleStatusFilter}
            />

            <DataTable
                data={transactions.data}
                columns={columns}
                rowActions={tableActions}
                emptyMessage="No transactions found"
                serverPagination={transactions}
                onSearch={handleSearch}
                searchValue={search}
                searchPlaceholder="Search by receipt, phone, or user..."
            />
        </PageShell>
    );
}
