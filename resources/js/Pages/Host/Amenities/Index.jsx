import React, { useState, useMemo } from 'react';
import { router } from '@inertiajs/react';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import PageShell from '@/Layouts/PageShell';
import AmenityModal from '@/Components/Dashboard/AmenityModal';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import { Eye, PencilLine, Plus } from 'lucide-react';

export default function AmenityIndex({ amenities, filters, properties }) {
    const [adding, setAdding] = useState(false);
    // The amenity stays set while the dialog closes, so its title doesn't change on the way out.
    const [editing, setEditing] = useState({ open: false, amenity: null });

    const handleSearch = (search) => {
        router.get(route('host.amenities.index'), { search }, { preserveState: true });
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
                breadcrumbs={[{ label: 'Amenities' }]}
                actions={[
                    { label: 'Add Amenity', variant: 'primary', icon: <Plus size={16} />, onClick: () => setAdding(true) },
                ]}
                stats={[
                    { label: 'Total Amenities', value: amenities.total || 0 },
                ]}
        >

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
