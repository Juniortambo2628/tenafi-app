import React from 'react';
import { router } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import { Building2 } from 'lucide-react';

export default function PaymentHosts({ hosts }) {
    const columns = [
        {
            id: 'name',
            accessorFn: (item) => `${item.name} ${item.email}`,
            header: 'Host',
            cell: ({ row: { original: item } }) => <Stack title={item.name} sub={item.email} />,
        },
        { id: 'status', accessorFn: (item) => (item.subscribed ? 'Active' : 'Inactive'), header: 'Subscription', cell: ({ getValue }) => <StatusBadge status={getValue()} colors={{ inactive: 'neutral' }} /> },
        { id: 'total_paid', accessorFn: (item) => item.total_paid, header: 'Total paid', cell: ({ getValue }) => `KES ${getValue().toLocaleString()}`, meta: { align: 'right' } },
        { id: 'transactions', accessorFn: (item) => item.transaction_count, header: 'Transactions', meta: { align: 'right' } },
        { id: 'last_payment', accessorFn: (item) => item.last_payment, header: 'Last payment', cell: ({ getValue }) => (getValue() ? new Date(getValue()).toLocaleDateString() : 'Never') },
    ];

    const tableActions = [
        {
            key: 'view',
            label: 'Open account',
            icon: Building2,
            variant: 'main',
            onClick: (item) => router.visit(route('admin.hosts.show', item.id)),
        },
    ];

    return (
        <PageShell
            title="Host Payments"
            breadcrumbs={[
                { label: 'Payments', href: route('admin.payments.index') },
                { label: 'Hosts' },
            ]}
            rootRoute="admin.dashboard"
            stats={[
                { label: 'Total Hosts', value: hosts.length },
                { label: 'Subscribed', value: hosts.filter(h => h.subscribed).length },
                { label: 'Total Revenue', value: `KES ${hosts.reduce((sum, h) => sum + h.total_paid, 0).toLocaleString()}` },
            ]}
        >
            <DataTable
                data={hosts}
                columns={columns}
                rowActions={tableActions}
                emptyMessage="No hosts found"
                searchPlaceholder="Search hosts..."
            />
        </PageShell>
    );
}
