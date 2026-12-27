import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import AmenityModal from '@/Components/Dashboard/AmenityModal';
import { ArrowLeft, MapPin, PencilLine, Power, Sparkles } from 'lucide-react';

export default function AmenityShow({ amenity }) {
    const [view, setView] = useState('amenity');
    const [processing, setProcessing] = useState(false);
    const [editing, setEditing] = useState(false);

    const toggleActive = () => {
        router.patch(route('host.amenities.update', amenity.id), {
            is_active: !amenity.is_active,
        }, { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false) });
    };

    return (
        <PageShell
                title={amenity.name}
                breadcrumbs={[
                    { label: 'Amenities', href: route('host.amenities.index') },
                    { label: amenity.name },
                ]}
                actions={[
                    { label: 'Back', icon: ArrowLeft, href: route('host.amenities.index') },
                    { label: 'Edit', icon: PencilLine, onClick: () => setEditing(true) },
                    {
                        label: amenity.is_active ? 'Deactivate' : 'Activate',
                        variant: amenity.is_active ? 'white' : 'primary',
                        icon: Power,
                        disabled: processing,
                        onClick: toggleActive,
                    },
                ]}
        >
            <ViewSwitcher
                label="Amenity"
                views={[
                    { id: 'amenity', label: 'What it is', icon: Sparkles },
                    { id: 'place', label: 'Where it’s offered', icon: MapPin },
                ]}
                value={view}
                onChange={setView}
            />
            <TitledCard title={view === 'amenity' ? 'What it is' : 'Where it’s offered'} text={view === 'amenity' ? amenity.description || 'No description' : undefined} end={<StatusBadge status={amenity.is_active ? 'Active' : 'Inactive'} colors={{ inactive: 'neutral' }} />}>
                {view === 'amenity' && amenity.image_path && <img src={amenity.image_path} alt="" className="mb-4 h-56 w-full rounded-xl object-cover" />}
                <Facts items={view === 'amenity' ? [
                    ['Price', `KES ${Number(amenity.price || 0).toLocaleString('en-KE')}`],
                ] : [
                    ['Property', amenity.property?.name || 'Unknown'],
                    ['Address', amenity.property?.address || 'No address'],
                ]} />
            </TitledCard>
            <AmenityModal show={editing} onClose={() => setEditing(false)} amenity={amenity} />
        </PageShell>
    );
}
