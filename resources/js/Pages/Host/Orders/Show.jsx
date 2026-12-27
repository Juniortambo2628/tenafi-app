import React from 'react';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import { router } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import { ArrowLeft, Check, X } from 'lucide-react';

export default function OrderShow({ order }) {

    const updateStatus = (status) => {
        router.patch(route('host.orders.update', order.id), { status }, { preserveScroll: true });
    };

    return (
        <PageShell
                title={`Order #${order.id}`}
                breadcrumbs={[
                    { label: 'Orders', href: route('host.orders.index') },
                    { label: `#${order.id}` },
                ]}
                actions={[
                    { label: 'Back', icon: ArrowLeft, href: route('host.orders.index') },
                    ...(order.status === 'pending' ? [
                        { label: 'Mark fulfilled', variant: 'primary', icon: Check, onClick: () => updateStatus('fulfilled') },
                        { label: 'Cancel order', variant: 'danger', icon: X, onClick: () => updateStatus('cancelled') },
                    ] : []),
                ]}
        >
            <TitledCard title={order.amenity?.name || 'Order'} text={`Ordered ${new Date(order.created_at).toLocaleString()}`} end={<StatusBadge status={order.status} colors={{ pending: 'brand', fulfilled: 'success', cancelled: 'danger' }} />}>
                <Facts items={[
                    ['Total', `KES ${Number(order.total || 0).toLocaleString('en-KE')}`],
                    ['Guest', [`${order.guest?.first_name ?? ''} ${order.guest?.last_name ?? ''}`.trim(), order.guest?.email].filter(Boolean).join(' · ')],
                    ['Property', [order.property?.name || 'Unknown', order.property?.address || 'No address'].join(', ')],
                    ['Updated', new Date(order.updated_at).toLocaleString()],
                ]} />
            </TitledCard>
        </PageShell>
    );
}
