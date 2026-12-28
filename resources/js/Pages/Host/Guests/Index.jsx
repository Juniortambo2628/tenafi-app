import React, { useState } from 'react';
import { useForm, router, usePage } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import { useConfirm } from '@/hooks/useConfirm';
import './Index.css';
import PageShell from '@/Layouts/PageShell';
import TabbedModal from '@/Components/Dashboard/TabbedModal';
import BulkActions from '@/Components/Dashboard/BulkActions';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import { BellOff, Download, Edit2, Eye, Megaphone, Plus, Trash2, Users } from 'lucide-react';
import StayDates, { stayText } from '@/Components/Guests/StayDates';
import { T, useTerms } from '@/Components/Dashboard/Terms';
import { formatDay } from '@/lib/dates';

// Inline: the legacy Bootstrap sheet's label rule outranks Tailwind's layered `flex`.
const consentRow = { display: 'flex', alignItems: 'flex-start', gap: 12 };

export default function GuestIndex({ guests, counts, filters, properties }) {
    const t = useTerms();
    const { account, team } = usePage().props.auth || {};
    // Stays (check-in and check-out) are for rentals only.
    const isRentals = !account || account.type === 'host';
    const [showModal, setShowModal] = useState(false);
    const [editingGuest, setEditingGuest] = useState(null);
    const [selectedIds, setSelectedIds] = useState([]);
    const [searchQuery, setSearchQuery] = useState(filters?.search || '');
    const { confirm, ConfirmDialogEl } = useConfirm();

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        property_id: '',
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        check_in: '',
        check_out: '',
        contact_consent: false,
        marketing_opt_in: false,
    });

    // The list again, searched or narrowed to one of the panel's views.
    const list = (changes) => router.get(route('host.guests.index'), { search: filters?.search, view: filters?.view, ...changes }, { preserveState: true, replace: true });
    const handleSearch = (value) => {
        setSearchQuery(value);
        list({ search: value });
    };

    const openCreateModal = () => {
        setEditingGuest(null);
        reset();
        clearErrors();
        setShowModal(true);
    };

    const openEditModal = (guest) => {
        setEditingGuest(guest);
        setData({
            property_id: guest.property_id,
            first_name: guest.first_name,
            last_name: guest.last_name,
            email: guest.email || '',
            phone: guest.phone || '',
            check_in: guest.check_in?.slice(0, 10) || '',
            check_out: guest.check_out?.slice(0, 10) || '',
            contact_consent: true,
            marketing_opt_in: !!guest.marketing_opt_in,
        });
        setShowModal(true);
    };

    const submit = () => {
        const options = {
            onSuccess: () => {
                setShowModal(false);
                reset();
            },
        };

        if (editingGuest) {
            put(route('host.guests.update', editingGuest.id), options);
        } else {
            post(route('host.guests.store'), options);
        }
    };

    const handleDelete = async (guest) => {
        const result = await confirm({
            title: 'Delete Guest',
            message: `Delete guest "${guest.first_name} ${guest.last_name}"?`,
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (result) {
            router.delete(route('host.guests.destroy', guest.id), {
                preserveScroll: true,
                onSuccess: () => notify.success('Guest deleted'),
                onError: () => notify.error('Failed to delete guest'),
            });
        }
    };

    const columns = [
        {
            id: 'name',
            header: t('Guest'),
            accessorFn: (guest) => `${guest.first_name ?? ''} ${guest.last_name ?? ''}`.trim(),
            cell: ({ row: { original: guest }, getValue }) => <Stack title={getValue() || t('Guest')} sub={guest.email || guest.phone || 'No contact'} />,
        },
        { id: 'phone', header: 'Phone', accessorFn: (guest) => guest.phone || 'No phone', enableSorting: false },
        { id: 'email', header: 'Email', accessorFn: (guest) => guest.email || 'No email', meta: { detailOnly: true } },
        { id: 'property', header: t('Property'), accessorFn: (guest) => guest.property?.name || 'Unknown' },
        { id: 'visits', header: 'Visits', accessorFn: (guest) => guest.total_visits, meta: { align: 'right', width: '6rem' } },
        {
            id: 'seen',
            header: 'Last seen',
            accessorFn: (guest) => guest.last_connected,
            cell: ({ getValue }) => formatDay(getValue(), 'Never'),
        },
        isRentals && { id: 'stay', header: 'Stay', accessorFn: (guest) => stayText(guest) || 'No dates', enableSorting: false, meta: { detailOnly: true } },
        { id: 'number', header: 'ID', accessorFn: (guest) => guest.id, meta: { detailOnly: true } },
    ].filter(Boolean);

    const rowActions = [
        { key: 'open', label: 'Open', icon: Eye, variant: 'main', href: (guest) => route('host.guests.show', guest.id) },
        { key: 'edit', label: 'Edit', icon: Edit2, onClick: openEditModal },
        { key: 'delete', label: 'Delete', icon: Trash2, variant: 'danger', onClick: handleDelete },
    ];

    const breadcrumbs = [{ label: 'Guests' }];
    const actions = [
        // The owner's list to take away, on every plan.
        !team?.member && counts.all > 0 && { label: 'Export List', icon: <Download size={16} />, onClick: () => { window.location.href = route('host.guests.export'); } },
        { label: 'Add Guest', variant: 'primary', icon: <Plus size={16} />, onClick: openCreateModal },
    ].filter(Boolean);

    const modalTabs = [
        {
            label: 'Details',
            content: (
                <div className="space-y-6">
                    <div className="grid grid-cols-2 gap-4">
                        <div>
                            <label htmlFor="f-first-name" className="form-field__label">First Name</label>
                            <input id="f-first-name"
                                type="text"
                                className="form-input"
                                value={data.first_name}
                                onChange={e => setData('first_name', e.target.value)}
                            />
                            {errors.first_name && <p className="input-error mt-1.5">{errors.first_name}</p>}
                        </div>
                        <div>
                            <label htmlFor="f-last-name-optional" className="form-field__label">Last Name <span className="font-bold text-soft">(optional)</span></label>
                            <input id="f-last-name-optional"
                                type="text"
                                className="form-input"
                                value={data.last_name}
                                onChange={e => setData('last_name', e.target.value)}
                            />
                            {errors.last_name && <p className="input-error mt-1.5">{errors.last_name}</p>}
                        </div>
                    </div>
                    <div>
                        <label htmlFor="f-email" className="form-field__label">Email</label>
                        <input id="f-email"
                            type="email"
                            className="form-input"
                            value={data.email}
                            onChange={e => setData('email', e.target.value)}
                        />
                        {errors.email && <p className="input-error mt-1.5">{errors.email}</p>}
                    </div>
                    <div>
                        <label htmlFor="f-phone" className="form-field__label">Phone</label>
                        <input id="f-phone"
                            type="text"
                            className="form-input"
                            value={data.phone}
                            onChange={e => setData('phone', e.target.value)}
                            placeholder="0712 345 678"
                            inputMode="tel"
                        />
                        {errors.phone && <p className="input-error mt-1.5">{errors.phone}</p>}
                        <p className="text-xs text-soft mt-2 ml-1 font-bold">A phone number or an email is enough. Kenyan numbers can start with 0.</p>
                    </div>
                    {isRentals && <StayDates data={data} setData={setData} errors={errors} />}
                    {!editingGuest && (
                        <div>
                            <label htmlFor="f-property" className="form-field__label"><T>Property</T></label>
                            <select id="f-property"
                                className="form-select"
                                value={data.property_id}
                                onChange={e => setData('property_id', e.target.value)}
                            >
                                <option value="">{t('Select property...')}</option>
                                {properties.map(p => (
                                    <option key={p.id} value={p.id}>{p.name}</option>
                                ))}
                            </select>
                            {errors.property_id && <p className="input-error mt-1.5">{errors.property_id}</p>}
                        </div>
                    )}
                    {!editingGuest && (
                        <div className="space-y-3 rounded-2xl bg-black/[0.03] p-4">
                            <label className="text-xs font-bold leading-relaxed cursor-pointer" style={consentRow}>
                                <input type="checkbox" className="w-4 h-4 accent-black" style={{ marginTop: 2, flex: "none" }} checked={data.contact_consent} onChange={e => setData('contact_consent', e.target.checked)} />
                                <span>The guest agreed to be contacted about their stay (e.g. a thank-you and a review request).</span>
                            </label>
                            {errors.contact_consent && <p className="text-red-500 text-xs font-bold">{errors.contact_consent}</p>}
                            <label className="text-xs font-bold leading-relaxed cursor-pointer" style={consentRow}>
                                <input type="checkbox" className="w-4 h-4 accent-black" style={{ marginTop: 2, flex: "none" }} checked={data.marketing_opt_in} onChange={e => setData('marketing_opt_in', e.target.checked)} />
                                <span>They also want offers and news. Only these guests receive campaigns.</span>
                            </label>
                        </div>
                    )}
                </div>
            )
        }
    ];

    return (
        <PageShell
            headTitle="Guest List"
                title="Guest Database"
                breadcrumbs={breadcrumbs}
                actions={actions}
                stats={[
                    { label: 'Total Guests', value: guests.total || 0 },
                ]}
        >

            <ViewSwitcher
                label="Guests"
                views={[
                    { id: 'all', label: 'All guests', icon: Users, count: counts.all },
                    { id: 'offers', label: 'Want offers', icon: Megaphone, count: counts.offers },
                    { id: 'quiet', label: 'No offers', icon: BellOff, count: counts.all - counts.offers },
                ]}
                value={filters?.view || 'all'}
                onChange={(id) => list({ view: id === 'all' ? undefined : id })}
            />

            <DataTable
                data={guests.data}
                columns={columns}
                rowActions={rowActions}
                searchPlaceholder={t('Search guests...')}
                searchValue={searchQuery}
                onSearch={handleSearch}
                serverPagination={guests}
                enableSelection
                selectedIds={selectedIds}
                onSelectionChange={setSelectedIds}
                emptyIcon={Users}
                emptyMessage={searchQuery ? 'No guests match your search' : 'No guests yet'}
                emptyAction={searchQuery ? null : { label: 'Add Guest', icon: <Plus size={14} />, onClick: openCreateModal }}
            />

            <BulkActions
                selectedCount={selectedIds.length}
                onClearSelection={() => setSelectedIds([])}
                actions={[
                    {
                        label: 'Delete',
                        icon: <Trash2 size={16} />,
                        variant: 'danger',
                        onClick: async () => {
                            const result = await confirm({
                                title: 'Delete Guests',
                                message: `Delete ${selectedIds.length} guest(s)?`,
                                confirmLabel: 'Delete',
                                variant: 'danger',
                            });
                            if (result) {
                                for (const id of selectedIds) {
                                    await new Promise((resolve, reject) => {
                                        router.delete(route('host.guests.destroy', id), {
                                            preserveScroll: true,
                                            onSuccess: resolve,
                                            onError: reject,
                                        });
                                    });
                                }
                                notify.success(`${selectedIds.length} guest(s) deleted`);
                                setSelectedIds([]);
                            }
                        },
                    },
                ]}
            />

            <TabbedModal
                show={showModal}
                onClose={() => setShowModal(false)}
                title={editingGuest ? 'Edit Guest' : 'Add Guest'}
                description={editingGuest ? `Updating ${editingGuest.first_name} ${editingGuest.last_name}` : 'Add a new guest to your property'}
                tabs={modalTabs}
                onConfirm={submit}
                confirmLabel={editingGuest ? 'Update Guest' : 'Add Guest'}
                processing={processing}
            />
            {ConfirmDialogEl}
        </PageShell>
    );
}
