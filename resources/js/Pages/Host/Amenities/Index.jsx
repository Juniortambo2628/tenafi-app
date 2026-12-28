import React, { useState, useMemo } from 'react';
import { router } from '@inertiajs/react';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import PageShell from '@/Layouts/PageShell';
import AmenityModal from '@/Components/Dashboard/AmenityModal';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import { CheckCircle2, CircleOff, Eye, PencilLine, Plus, Sparkles } from 'lucide-react';

export default function AmenityIndex({ amenities, counts, filters, properties, extrasOn = true }) {
    const [adding, setAdding] = useState(false);
    // The amenity stays set while the dialog closes, so its title doesn't change on the way out.
    const [editing, setEditing] = useState({ open: false, amenity: null });

    // The list again, searched or narrowed to one of the panel's views.
    const list = (changes) => router.get(route('host.amenities.index'), { search: filters?.search, view: filters?.view, ...changes }, { preserveState: true, replace: true });
    const handleSearch = (search) => {
        list({ search });
    };

    const columns = useMemo(() => [
        {
            header: 'Amenity',
            accessorKey: 'name',
            cell: info => <Stack title={info.getValue()} sub={info.row.original.description || 'No description'} />
        },
        {
            header: 'Property',
            accessorKey: 'property.name'
        },
        {
            header: 'Price',
            accessorKey: 'price',
            cell: info => `KES ${Number(info.getValue() || 0).toLocaleString('en-KE')}`,
            meta: { align: 'right' }
        },
        {
            header: 'Status',
            accessorKey: 'is_active',
            cell: info => <StatusBadge status={info.getValue() ? 'Active' : 'Inactive'} colors={{ inactive: 'neutral' }} />
        },
    ], []);

    return (
        <PageShell
            headTitle="Amenities"
                title="Property Amenities"
                subtitle={extrasOn ? undefined : 'Guests can’t order extras on your plan. They’re part of Starter and Growth.'}
                breadcrumbs={[{ label: 'Amenities' }]}
                actions={[
                    { label: 'Add Amenity', variant: 'primary', icon: <Plus size={16} />, onClick: () => setAdding(true) },
                ]}
                stats={[
                    { label: 'Total Amenities', value: amenities.total || 0 },
                ]}
        >

            <ViewSwitcher
                label="Amenities"
                views={[
                    { id: 'all', label: 'All amenities', icon: Sparkles, count: counts.all },
                    { id: 'active', label: 'Active', icon: CheckCircle2, count: counts.active },
                    { id: 'inactive', label: 'Inactive', icon: CircleOff, count: counts.all - counts.active },
                ]}
                value={filters?.view || 'all'}
                onChange={(id) => list({ view: id === 'all' ? undefined : id })}
            />

            <DataTable
                emptyMessage="No amenities yet"
                data={amenities.data || []}
                columns={columns}
                rowActions={[
                    { key: 'open', label: 'Open', icon: Eye, variant: 'main', href: (a) => route('host.amenities.show', a.id) },
                    { key: 'edit', label: 'Edit', icon: PencilLine, onClick: (amenity) => setEditing({ open: true, amenity }) },
                ]}
                searchPlaceholder="Search amenities..."
                serverPagination={amenities}
                onSearch={handleSearch}
            />

            <AmenityModal show={adding} onClose={() => setAdding(false)} properties={properties} />
            <AmenityModal show={editing.open} onClose={() => setEditing((was) => ({ ...was, open: false }))} amenity={editing.amenity} />
        </PageShell>
    );
}
