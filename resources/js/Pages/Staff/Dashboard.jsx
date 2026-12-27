import React, { useState } from 'react';
import { Building2, Package, Users } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import { Rows, TitledCard } from '@/Components/Dashboard/Facts';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';

const nameOf = (person) => [person?.first_name, person?.last_name].filter(Boolean).join(' ') || 'Guest';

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
                <TitledCard title="Pending orders" text="Awaiting fulfilment.">
                    <Rows
                        empty="No pending orders"
                        rows={pendingOrders.map((order) => ({
                            id: order.id,
                            title: order.amenity?.name,
                            sub: `${nameOf(order.guest)} · ${order.property?.name ?? ''}`,
                            end: `KES ${Number(order.total || 0).toLocaleString('en-KE')}`,
                        }))}
                    />
                </TitledCard>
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
                            end: new Date(guest.created_at).toLocaleDateString(),
                        }))}
                    />
                </TitledCard>
            )}
        </PageShell>
    );
}
