import React from 'react';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import { router } from '@inertiajs/react';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import PageShell from '@/Layouts/PageShell';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import { Check, CheckCircle2, CircleX, Eye, Hourglass, List, X } from 'lucide-react';

const PAYMENT = { paid: 'Paid (M-Pesa)', pending: 'Awaiting M-Pesa', failed: 'Payment failed', unpaid: 'Collect at property', not_required: 'Free' };

export default function OrderIndex({ orders, filters }) {

    const handleStatusFilter = (status) => {
        router.get(route('host.orders.index'), { status }, { preserveState: true });
    };

    const updateStatus = (order, status) => {
        router.patch(route('host.orders.update', order.id), { status }, { preserveScroll: true });
    };

    const columns = [
        {
            id: 'order',
            header: 'Order',
            accessorFn: (o) => o.amenity?.name,
            cell: ({ row: { original: o } }) => <Stack title={o.amenity?.name || 'Extra'} sub={`#${o.id} · ${o.guest?.first_name ?? ''} ${o.guest?.last_name ?? ''}`} />,
        },
        { header: 'Property', accessorKey: 'property.name' },
        { header: 'Total', accessorKey: 'total', cell: ({ getValue }) => `KES ${Number(getValue() || 0).toLocaleString('en-KE')}`, meta: { align: 'right' } },
        {
            id: 'payment',
            header: 'Payment',
            accessorFn: (o) => `${PAYMENT[o.payment_status] || o.payment_status}${o.payment_status === 'paid' ? (o.settled_at ? ', settled' : ', payout due') : ''}`,
        },
        { id: 'receipt', header: 'M-Pesa receipt', accessorFn: (o) => o.mpesa_receipt, meta: { detailOnly: true } },
        { header: 'Status', accessorKey: 'status', cell: ({ getValue }) => <StatusBadge status={getValue()} colors={{ pending: 'brand', fulfilled: 'success', cancelled: 'danger' }} /> },
    ];

    const pending = (o) => o.status === 'pending';
    const rowActions = [
        { key: 'open', label: 'Open', icon: Eye, href: (o) => route('host.orders.show', o.id) },
        { key: 'fulfil', label: 'Mark fulfilled', icon: Check, variant: 'main', hidden: (o) => !pending(o), onClick: (o) => updateStatus(o, 'fulfilled') },
        { key: 'cancel', label: 'Cancel order', icon: X, variant: 'danger', hidden: (o) => !pending(o), onClick: (o) => updateStatus(o, 'cancelled') },
    ];

    return (
        <PageShell
            headTitle="Orders"
                title="Guest Orders"
                breadcrumbs={[{ label: 'Orders' }]}
                stats={[
                    { label: 'Total Orders', value: orders.total || 0 },
                ]}
        >

            <ViewSwitcher
                label="Orders"
                views={['all', 'pending', 'fulfilled', 'cancelled'].map((status) => ({ id: status, label: status, icon: { pending: Hourglass, fulfilled: CheckCircle2, cancelled: CircleX }[status] ?? List }))}
                value={filters.status || 'all'}
                onChange={(status) => handleStatusFilter(status === 'all' ? '' : status)}
            />

            <DataTable
                emptyMessage="No orders yet"
                data={orders.data || []}
                columns={columns}
                rowActions={rowActions}
                searchPlaceholder="Search orders..."
                serverPagination={orders}
            />
        </PageShell>
    );
}
