import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Building2, Check, Package, Users } from 'lucide-react';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import { PAYMENT } from '@/Pages/Host/Orders/payment';
import PageShell from '@/Layouts/PageShell';
import { Rows, TitledCard } from '@/Components/Dashboard/Facts';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { formatDay } from '@/lib/dates';

const nameOf = (person) => [person?.first_name, person?.last_name].filter(Boolean).join(' ') || 'Guest';

const ORDER_COLUMNS = [
    { id: 'order', header: 'Order', accessorFn: (o) => o.amenity?.name, cell: ({ row: { original: o } }) => <Stack title={o.amenity?.name || 'Extra'} sub={`#${o.id} · ${nameOf(o.guest)}`} /> },
    { header: 'Property', accessorKey: 'property.name' },
    { header: 'Total', accessorKey: 'total', cell: ({ getValue }) => `KES ${Number(getValue() || 0).toLocaleString('en-KE')}`, meta: { align: 'right' } },
    { id: 'payment', header: 'Payment', accessorFn: (o) => ({ paid: 'Paid', unpaid: 'To collect' })[o.payment_status] || PAYMENT[o.payment_status] || o.payment_status, meta: { phone: true } },
];

const markDone = (order) => router.patch(route('staff.orders.fulfil', order.id), {}, { preserveScroll: true });

export default function StaffDashboard({ properties, recentGuests, pendingOrders, stats }) {
    const [view, setView] = useState('orders');

    return (
        <PageShell
            headTitle="Staff Dashboard"
            title="Staff Overview"
            breadcrumbs={[{ label: 'Overview' }]}
            rootRoute="staff.dashboard"
            stats={[
                { label: 'Assigned Properties', value: stats.assignedProperties },
                { label: 'Total Guests', value: stats.totalGuests },
                { label: 'Pending Orders', value: stats.pendingOrders },
            ]}
        >
            <ViewSwitcher
                label="Your work"
                views={[
                    { id: 'orders', label: 'Pending orders', icon: <Package size={14} />, count: pendingOrders.length || undefined },
                    { id: 'properties', label: 'Properties', icon: <Building2 size={14} />, count: properties.length || undefined },
                    { id: 'guests', label: 'Recent guests', icon: <Users size={14} /> },
                ]}
                value={view}
                onChange={setView}
            />

            {view === 'orders' && (
                <DataTable
                    title="Pending orders"
                    data={pendingOrders}
                    columns={ORDER_COLUMNS}
                    rowActions={[{ key: 'done', label: 'Mark done', icon: Check, variant: 'main', onClick: markDone }]}
                    searchPlaceholder="Search orders..."
                    emptyMessage={properties.length ? 'No pending orders' : 'You haven’t been given a property yet. Ask your host.'}
                />
            )}

            {view === 'properties' && (
                <TitledCard title="Assigned properties">
                    <Rows
                        empty="No assigned properties"
                        rows={properties.map((property) => ({
                            id: property.id,
                            title: property.name,
                            sub: property.address || 'No address',
                            end: `${property.guests_count} guests · ${property.access_points_count} access points`,
                        }))}
                    />
                </TitledCard>
            )}

            {view === 'guests' && (
                <TitledCard title="Recent guests">
                    <Rows
                        empty="No recent guests"
                        rows={recentGuests.map((guest) => ({
                            id: guest.id,
                            title: nameOf(guest),
                            sub: guest.property?.name,
                            end: formatDay(guest.created_at),
                        }))}
                    />
                </TitledCard>
            )}
        </PageShell>
    );
}
