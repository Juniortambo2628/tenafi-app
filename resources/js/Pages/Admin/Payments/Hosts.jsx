import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import { BadgeCheck, Building2, CircleOff, Users } from 'lucide-react';
import { formatDay } from '@/lib/dates';

// Where a host's plan stands; just active or not while billing is off.
const STATES = { waiting: 'Not started', free_months: 'Free months', grace: 'Just ended', free: 'Free' };
const standing = (host) => STATES[host.plan_state] ?? (host.subscribed ? 'Active' : 'Inactive');

export default function PaymentHosts({ hosts }) {
    const [view, setView] = useState('all');
    const subscribed = hosts.filter((h) => h.subscribed).length;
    const columns = [
        {
            id: 'name',
            accessorFn: (item) => `${item.name} ${item.email}`,
            header: 'Host',
            cell: ({ row: { original: item } }) => <Stack title={item.name} sub={item.email} />,
        },
        { id: 'status', accessorFn: standing, header: 'Subscription', cell: ({ getValue }) => <StatusBadge status={getValue()} colors={{ inactive: 'neutral', free: 'neutral', 'not started': 'neutral', 'free months': 'success', 'just ended': 'warning' }} /> },
        { id: 'total_paid', accessorFn: (item) => item.total_paid, header: 'Total paid', cell: ({ getValue }) => `KES ${getValue().toLocaleString()}`, meta: { align: 'right' } },
        { id: 'transactions', accessorFn: (item) => item.transaction_count, header: 'Transactions', meta: { align: 'right' } },
        { id: 'last_payment', accessorFn: (item) => item.last_payment, header: 'Last payment', cell: ({ getValue }) => formatDay(getValue(), 'Never') },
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
                { label: 'Subscribed', value: subscribed },
                { label: 'Total Revenue', value: `KES ${hosts.reduce((sum, h) => sum + h.total_paid, 0).toLocaleString()}` },
            ]}
        >
            <ViewSwitcher
                label="Host payments"
                views={[
                    { id: 'all', label: 'All hosts', icon: Users, count: hosts.length },
                    { id: 'subscribed', label: 'Subscribed', icon: BadgeCheck, count: subscribed },
                    { id: 'not', label: 'Not subscribed', icon: CircleOff, count: hosts.length - subscribed },
                ]}
                value={view}
                onChange={setView}
            />
            <DataTable
                data={hosts.filter((h) => view === 'all' || Boolean(h.subscribed) === (view === 'subscribed'))}
                columns={columns}
                rowActions={tableActions}
                emptyMessage="No hosts found"
                searchPlaceholder="Search hosts..."
            />
        </PageShell>
    );
}
