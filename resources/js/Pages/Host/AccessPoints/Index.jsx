import React, { useState, useMemo } from 'react';
import { useForm, router } from '@inertiajs/react';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import PageShell from '@/Layouts/PageShell';
import TabbedModal from '@/Components/Dashboard/TabbedModal';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import { Eye, Plus, Router, Trash2, Wifi, WifiOff } from 'lucide-react';
import { useConfirm } from '@/hooks/useConfirm';
import { T } from '@/Components/Dashboard/Terms';

export default function AccessPointIndex({ accessPoints, counts, filters, properties }) {
    const [showModal, setShowModal] = useState(false);
    const { confirm, ConfirmDialogEl } = useConfirm();
    const { data, setData, post, processing, errors, reset } = useForm({
        property_id: properties[0]?.id || '',
        name: '',
        mac_address: '',
        status: 'offline',
    });

    // The list again, searched or narrowed to one of the panel's views.
    const list = (changes) => router.get(route('host.access-points.index'), { search: filters?.search, view: filters?.view, ...changes }, { preserveState: true, replace: true });
    const handleSearch = (search) => {
        list({ search });
    };

    const submit = () => {
        post(route('host.access-points.store'), {
            onSuccess: () => {
                setShowModal(false);
                reset();
            },
        });
    };

    const columns = useMemo(() => [
        {
            header: 'Access Point',
            accessorKey: 'name',
            cell: info => <Stack title={info.getValue()} sub={info.row.original.mac_address} />
        },
        {
            header: 'Property',
            accessorKey: 'property.name'
        },
        {
            header: 'Status',
            accessorKey: 'status',
            cell: info => <StatusBadge status={info.getValue()} />
        },
        {
            header: 'Clients',
            accessorKey: 'connected_clients_count'
        },
    ], []);

    const remove = async (ap) => {
        const ok = await confirm({
            title: 'Remove access point',
            message: `Remove “${ap.name}” (${ap.mac_address})? Guests on it will see the “link this access point” page until it’s added to a property again.`,
            confirmLabel: 'Remove',
        });
        if (ok) router.delete(route('host.access-points.destroy', ap.id), { preserveScroll: true });
    };

    const rowActions = [
        { key: 'view', label: 'Open', icon: Eye, variant: 'main', href: (ap) => route('host.access-points.show', ap.id) },
        { key: 'remove', label: 'Remove', icon: <Trash2 size={14} />, variant: 'danger', onClick: remove },
    ];

    const modalTabs = [
        {
            label: 'Details',
            content: (
                <div className="space-y-6">
                    <div>
                        <label htmlFor="f-property" className="form-field__label"><T>Property</T></label>
                        <select id="f-property"
                            className="form-select"
                            value={data.property_id}
                            onChange={e => setData('property_id', e.target.value)}
                        >
                            {properties.map(p => (
                                <option key={p.id} value={p.id}>{p.name}</option>
                            ))}
                        </select>
                        {errors.property_id && <p className="input-error mt-1.5">{errors.property_id}</p>}
                    </div>
                    <div>
                        <label htmlFor="f-name" className="form-field__label">Name</label>
                        <input id="f-name"
                            type="text"
                            className="form-input"
                            value={data.name}
                            onChange={e => setData('name', e.target.value)}
                            placeholder="e.g. Lobby AP"
                        />
                        {errors.name && <p className="input-error mt-1.5">{errors.name}</p>}
                    </div>
                    <div>
                        <label htmlFor="f-mac-address" className="form-field__label">MAC Address</label>
                        <input id="f-mac-address"
                            type="text"
                            className="form-input"
                            value={data.mac_address}
                            onChange={e => setData('mac_address', e.target.value)}
                            placeholder="AA:BB:CC:DD:EE:FF"
                        />
                        {errors.mac_address && <p className="input-error mt-1.5">{errors.mac_address}</p>}
                    </div>
                </div>
            )
        }
    ];

    return (
        <PageShell
            headTitle="Access Points"
                title="WiFi Access Points"
                breadcrumbs={[{ label: 'Access Points' }]}
                actions={[
                    { label: 'Add Access Point', variant: 'primary', icon: <Plus size={16} />, onClick: () => setShowModal(true) },
                ]}
                stats={[
                    { label: 'Access points', value: accessPoints.total || 0 },
                ]}
        >

            <ViewSwitcher
                label="Access points"
                views={[
                    { id: 'all', label: 'All access points', icon: Router, count: counts.all },
                    { id: 'online', label: 'Online', icon: Wifi, count: counts.online },
                    { id: 'offline', label: 'Offline or not seen', icon: WifiOff, count: counts.all - counts.online },
                ]}
                value={filters?.view || 'all'}
                onChange={(id) => list({ view: id === 'all' ? undefined : id })}
            />

            <DataTable
                emptyMessage="No access points yet"
                data={accessPoints.data || []}
                columns={columns}
                searchPlaceholder="Search access points..."
                serverPagination={accessPoints}
                onSearch={handleSearch}
                rowActions={rowActions}
            />

            <TabbedModal
                show={showModal}
                onClose={() => setShowModal(false)}
                title="Add Access Point"
                description="Register a new access point for one of your properties"
                tabs={modalTabs}
                onConfirm={submit}
                confirmLabel="Add Access Point"
                processing={processing}
            />
            {ConfirmDialogEl}
        </PageShell>
    );
}
