import React, { useState } from 'react';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import { router } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import { ArrowLeft, Check, MapPin, ShoppingBag, User, X } from 'lucide-react';
import { PAYMENT } from './payment';
import { formatDayTime } from '@/lib/dates';

export default function OrderShow({ order }) {
    const [view, setView] = useState('order');
    const guest = `${order.guest?.first_name ?? ''} ${order.guest?.last_name ?? ''}`.trim();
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
            <ViewSwitcher
                label="Order"
                views={[
                    { id: 'order', label: 'What they ordered', icon: ShoppingBag },
                    { id: 'guest', label: 'Who ordered', icon: User },
                    { id: 'place', label: 'Where', icon: MapPin },
                ]}
                value={view}
                onChange={setView}
            />
            <TitledCard title={{ order: order.amenity?.name || 'Order', guest: 'Who ordered', place: 'Where' }[view]} text={`Ordered ${formatDayTime(order.created_at)}`} end={<StatusBadge status={order.status} colors={{ pending: 'brand', fulfilled: 'success', cancelled: 'danger' }} />}>
                <Facts items={{
                    order: [
                        ['Total', `KES ${Number(order.total || 0).toLocaleString('en-KE')}`],
                        ['Payment', PAYMENT[order.payment_status] || order.payment_status],
                        ...(order.mpesa_receipt ? [['M-Pesa receipt', order.mpesa_receipt]] : []),
                        ['Updated', formatDayTime(order.updated_at)],
                    ],
                    guest: [['Name', guest], ['Email', order.guest?.email]],
                    place: [['Property', order.property?.name || 'Unknown'], ['Address', order.property?.address || 'No address']],
                }[view]} />
            </TitledCard>
        </PageShell>
    );
}
