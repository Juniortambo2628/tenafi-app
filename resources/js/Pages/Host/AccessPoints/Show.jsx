import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import { ArrowLeft, Power, Trash2 } from 'lucide-react';
import { useConfirm } from '@/hooks/useConfirm';

export default function AccessPointShow({ accessPoint }) {
    const [processing, setProcessing] = useState(false);
    const { confirm, ConfirmDialogEl } = useConfirm();

    const remove = async () => {
        const ok = await confirm({
            title: 'Remove access point',
            message: `Remove “${accessPoint.name}” (${accessPoint.mac_address})? Guests on it will see the “link this access point” page until it’s added to a property again.`,
            confirmLabel: 'Remove',
        });
        if (ok) router.delete(route('host.access-points.destroy', accessPoint.id));
    };

    const toggleStatus = () => {
        router.patch(route('host.access-points.update', accessPoint.id), {
            status: accessPoint.status === 'online' ? 'offline' : 'online',
        }, { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) });
    };

    return (
        <PageShell
                title={accessPoint.name}
                breadcrumbs={[
                    { label: 'Access Points', href: route('host.access-points.index') },
                    { label: accessPoint.name },
                ]}
                actions={[
                    { label: 'Back', icon: ArrowLeft, href: route('host.access-points.index') },
                    {
                        label: accessPoint.status === 'online' ? 'Set Offline' : 'Set Online',
                        variant: accessPoint.status === 'online' ? 'white' : 'primary',
                        icon: Power,
                        disabled: processing,
                        onClick: toggleStatus,
                    },
                    { label: 'Remove', variant: 'danger', icon: Trash2, onClick: remove },
                ]}
        >
            <TitledCard title="Access point" text="Its status and clients are read from UniFi about every 5 minutes.">
                <Facts items={[
                    ['Status', <StatusBadge status={accessPoint.status} />],
                    ['MAC address', accessPoint.mac_address],
                    ['Connected clients', accessPoint.connected_clients_count],
                    ['Last seen', accessPoint.last_seen ? new Date(accessPoint.last_seen).toLocaleString() : 'Never'],
                    ['Added', new Date(accessPoint.created_at).toLocaleDateString()],
                    ['Property', [accessPoint.property?.name || 'Unknown', accessPoint.property?.address || 'No address'].join(', ')],
                ]} />
            </TitledCard>
            {ConfirmDialogEl}
        </PageShell>
    );
}
