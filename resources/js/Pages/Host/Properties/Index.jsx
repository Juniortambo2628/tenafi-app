import React, { useState } from 'react';
import { useForm, router, usePage } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import PageShell from '@/Layouts/PageShell';
import { deletePropertyQuestion } from '@/lib/deleteProperty';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import TabbedModal from '@/Components/Dashboard/TabbedModal';
import { ArrowLeftRight, Download, Eye, Home, Info, Palette, PencilLine, Plus, Trash2, Wifi, WifiOff } from 'lucide-react';
import { FilePond, registerPlugin } from 'react-filepond';
import FilePondPluginImagePreview from 'filepond-plugin-image-preview';

// Import FilePond styles
import 'filepond/dist/filepond.min.css';
import 'filepond-plugin-image-preview/dist/filepond-plugin-image-preview.css';
import InputError from '@/Components/InputError';
import { T, useTerms } from '@/Components/Dashboard/Terms';
import SplashEditor from '@/Components/Properties/SplashEditor';
import AddressPicker from '@/Components/Properties/AddressPicker';
import { normalizeTemplate, templateGroups, businessTypes, businessType, recommendedTemplate, isBusinessType, applyTemplate, findTemplate } from '@/Components/Properties/splashTemplates';
import GroupedSelect from '@/Components/Forms/GroupedSelect';
import { useConfirm } from '@/hooks/useConfirm';
import { BRAND_COLORS } from '@/constants';

// The modal only picks the look; the Splash Studio owns the rest of branding_json.
const quickDesign = (saved = {}) => ({ template: normalizeTemplate(saved?.template), accent: saved?.accent || BRAND_COLORS.primary });

// The business types under their group headings, for the business type dropdown.
const businessTypeGroups = templateGroups.map(group => ({
    id: group.id,
    label: group.label,
    options: businessTypes.filter(b => b.group === group.id).map(b => ({ value: b.id, label: b.label })),
}));

// The site's WiFi at a glance, from its access points' last sync with the controller.
function WifiBadge({ total = 0, online = 0 }) {
    if (!total) return <StatusBadge status="Not set up" tone="neutral" />;
    if (online === total) return <StatusBadge status="WiFi online" tone="success" />;
    if (online === 0) return <StatusBadge status="WiFi offline" tone="danger" />;
    return <StatusBadge status={`${online} of ${total} online`} tone="warning" />;
}

// Register the plugins
registerPlugin(FilePondPluginImagePreview);

export default function PropertyIndex({ properties, stats: live = {}, addressMapEnabled = false }) {
    const { confirm, ConfirmDialogEl } = useConfirm();
    const t = useTerms();
    const { account, team, propertyTransfers } = usePage().props.auth || {};
    // A manager the owner invited works on their sites but doesn't add or remove them.
    const canManageSites = !team?.member;
    // Occupancy, guest limits and booking-system (PMS) sync are for rentals only.
    const isRentals = !account || account.type === 'host';
    // Businesses and event venues start from the business templates (App\Support\AccountType).
    const accountIsBusiness = account?.splash === 'business';
    const [showCreateModal, setShowCreateModal] = useState(false);
    const [editingProperty, setEditingProperty] = useState(null);
    // Once the owner picks a template or colour themselves, the business type stops choosing for them.
    const [picked, setPicked] = useState({ template: false, accent: false });

    const { data, setData, post, transform, processing, errors, reset, clearErrors } = useForm({
        name: '',
        business_type: '',
        address: '',
        latitude: '',
        longitude: '',
        region: '',
        wifi_ssid: '',
        splash_image_path: '',
        splash_image: null,
        logo: null,
        branding_json: quickDesign(),
        occupancy_threshold: 20,
        review_requests_enabled: false,
        review_url: '',
    });

    const openCreateModal = () => {
        setEditingProperty(null);
        setPicked({ template: false, accent: false });
        reset();
        clearErrors();
        setShowCreateModal(true);
    };

    const business = isBusinessType(data.business_type, accountIsBusiness);
    const recommended = recommendedTemplate(data.business_type);

    const chooseBusinessType = (type) => {
        const template = recommendedTemplate(type);
        setData(d => ({
            ...d,
            business_type: type,
            branding_json: template && !picked.template
                ? applyTemplate(d.branding_json, template, { business: isBusinessType(type, accountIsBusiness), keepAccent: picked.accent })
                : d.branding_json,
        }));
    };

    const chooseTemplate = (template) => {
        setPicked(p => ({ ...p, template: true }));
        setData('branding_json', applyTemplate(data.branding_json, template, { business, keepAccent: picked.accent }));
    };

    const openEditModal = (property) => {
        setEditingProperty(property);
        setData({
            name: property.name || '',
            business_type: property.business_type || '',
            address: property.address || '',
            latitude: property.latitude ?? '',
            longitude: property.longitude ?? '',
            region: property.region || '',
            wifi_ssid: property.wifi_ssid || '',
            splash_image_path: property.splash_image_path || '',
            splash_image: null,
            logo: null,
            branding_json: quickDesign(property.branding_json),
            occupancy_threshold: property.occupancy_threshold || 20,
        });
        // A saved page already has the owner's template and colour.
        setPicked({ template: true, accent: true });
        clearErrors();
        setShowCreateModal(true);
    };

    const submit = (e) => {
        if (e) e.preventDefault();

        const url = editingProperty ? route('host.properties.update', editingProperty.id) : route('host.properties.store');

        const options = {
            onSuccess: () => {
                setShowCreateModal(false);
                reset();
            },
            forceFormData: true,
        };

        // useForm.post doesn't accept replacement data in its options argument.
        // Editing only changes the look; the server swaps template defaults the owner hasn't changed.
        transform(({ review_requests_enabled, review_url, ...values }) => editingProperty
            ? { ...values, branding_json: { template: values.branding_json.template, accent: values.branding_json.accent }, _method: 'patch' }
            : { ...values, review_requests_enabled, review_url });
        post(url, options);
    };

    const [view, setView] = useState('all');
    const online = (p) => p.access_points_online_count > 0;
    const breadcrumbs = [{ label: 'WiFi Access' }];

    const actions = [
        { label: 'Export Data', icon: <Download size={16} />, onClick: () => { window.location.href = route('host.properties.export'); } },
        // Handing a property to another TenaFi account, or accepting one (Admin -> Settings switches it on).
        propertyTransfers && { label: propertyTransfers.incoming ? `Transfers (${propertyTransfers.incoming} waiting)` : 'Transfers', icon: <ArrowLeftRight size={16} />, href: route('host.transfers.index') },
        canManageSites && { label: 'Add Property', variant: 'primary', icon: <Plus size={16} />, onClick: openCreateModal },
    ].filter(Boolean);

    const stats = [
        { label: isRentals ? 'Active Units' : t('Properties'), value: properties.length },
        // From guests' check-in and check-out dates; "—" until there are some.
        isRentals && { label: 'Occupancy (30 days)', value: live.occupancy == null ? '—' : `${live.occupancy}%` },
        { label: 'Access Points Online', value: live.aps_total ? `${live.aps_online} / ${live.aps_total}` : '—' },
    ].filter(Boolean);

    const columns = [
        { id: 'name', header: t('Property'), accessorFn: (p) => p.name, cell: ({ row: { original: p } }) => <Stack title={p.name} sub={p.address || 'No address set'} /> },
        { id: 'ssid', header: 'WiFi SSID', accessorFn: (p) => p.wifi_ssid || 'Unset' },
        isRentals && { id: 'limit', header: 'Guest limit', accessorFn: (p) => p.occupancy_threshold, meta: { align: 'right', width: '8rem' } },
        isRentals && properties.some((p) => p.pms_integration_type) && {
            id: 'bookings',
            header: 'Bookings',
            accessorFn: (p) => (p.pms_integration_type ? p.pms_connection_status || 'pending' : 'Not linked'),
            cell: ({ getValue }) => <StatusBadge status={getValue()} colors={{ 'not linked': 'neutral' }} />,
        },
        {
            id: 'wifi',
            header: 'WiFi',
            accessorFn: (p) => p.access_points_online_count,
            cell: ({ row: { original: p } }) => <WifiBadge total={p.access_points_count} online={p.access_points_online_count} />,
            meta: { phone: true },
        },
    ].filter(Boolean);

    const remove = async (property) => {
        const ok = await confirm(deletePropertyQuestion(property));
        if (!ok) return;
        router.delete(route('host.properties.destroy', property.id), {
            onSuccess: () => notify.success('Property deleted'),
            onError: () => notify.error('Failed to delete property'),
        });
    };

    const rowActions = [
        { key: 'open', label: 'Open', icon: Eye, variant: 'main', href: (p) => route('host.properties.show', p.id) },
        { key: 'splash', label: 'Splash Studio', icon: Palette, href: (p) => route('host.properties.splash', p.id) },
        { key: 'configure', label: 'Configure', icon: PencilLine, onClick: openEditModal },
        canManageSites && { key: 'delete', label: 'Delete', icon: Trash2, variant: 'danger', onClick: remove },
    ].filter(Boolean);

    const modalTabs = [
        {
            label: 'Basic Info',
            content: (
                <div className="space-y-6">
                    <div>
                        <label htmlFor="business_type" className="form-field__label">Business type</label>
                        <GroupedSelect
                            id="business_type"
                            value={data.business_type}
                            onChange={chooseBusinessType}
                            groups={businessTypeGroups}
                        />
                        <p className="text-xs text-soft mt-2 ml-1 font-bold">We use it to recommend a WiFi page template.</p>
                        {errors.business_type && <p className="input-error mt-1.5   ml-1">{errors.business_type}</p>}
                    </div>
                    <div>
                        <label htmlFor="f-field" className="form-field__label">{business ? 'Business name' : <T>Property Name</T>}</label>
                        <input id="f-field"
                            type="text"
                            className="form-input"
                            placeholder={`e.g. ${businessType(data.business_type)?.sample || (business ? 'Kahawa House' : 'Blue Haven Apartments')}`}
                            value={data.name}
                            onChange={e => setData('name', e.target.value)}
                        />
                        {errors.name && <p className="input-error mt-1.5   ml-1">{errors.name}</p>}
                    </div>
                    <div>
                        <label htmlFor="property-address" className="form-field__label">Address</label>
                        {addressMapEnabled && (
                            <div className="mb-3">
                                <AddressPicker
                                    latitude={data.latitude === '' ? null : Number(data.latitude)}
                                    longitude={data.longitude === '' ? null : Number(data.longitude)}
                                    onPick={({ address, latitude, longitude }) => setData(d => ({ ...d, latitude, longitude, address: address || d.address }))}
                                />
                            </div>
                        )}
                        <textarea
                            id="property-address"
                            rows="2"
                            className="form-input resize-none"
                            placeholder="Full physical address"
                            value={data.address}
                            onChange={e => setData('address', e.target.value)}
                        />
                        {(errors.address || errors.latitude || errors.longitude) && <p className="input-error mt-1.5   ml-1">{errors.address || errors.latitude || errors.longitude}</p>}
                    </div>
                    {account && account.type !== 'host' && (
                        <div>
                            <label htmlFor="property-region" className="form-field__label">Region <span className=" ">(optional)</span></label>
                            <input
                                id="property-region"
                                type="text"
                                className="form-input"
                                placeholder="e.g. Nairobi branches"
                                value={data.region}
                                onChange={e => setData('region', e.target.value)}
                            />
                            {errors.region && <p className="input-error mt-1.5   ml-1">{errors.region}</p>}
                        </div>
                    )}
                </div>
            )
        },
        {
            label: 'WiFi Configuration',
            content: (
                <div className="space-y-6">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label htmlFor="f-wifi-ssid" className="form-field__label">WiFi SSID</label>
                            <input id="f-wifi-ssid"
                                type="text"
                                className="form-input"
                                placeholder="StayAway_WiFi"
                                value={data.wifi_ssid}
                                onChange={e => setData('wifi_ssid', e.target.value)}
                            />
                        </div>
                        {isRentals && <div>
                            <label className="form-field__label">Occupancy Limit</label>
                            <div className="relative">
                                <input
                                    type="number"
                                    className="form-input"
                                    value={data.occupancy_threshold}
                                    onChange={e => setData('occupancy_threshold', e.target.value)}
                                />
                                <span className="absolute right-6 top-1/2 -translate-y-1/2 font-semibold text-soft">guests</span>
                            </div>
                        </div>}
                    </div>
                    <div className="p-6 bg-black/[0.02] rounded-2xl border border-black/5">
                        <p className="text-xs font-bold text-soft leading-relaxed">
                            <Info size={16} className="mr-2 inline"></Info>
                            {isRentals && 'This is the number of recent WiFi guests that triggers an occupancy alert for the host. '}Set the same SSID on your UniFi controller, then register the access point under Access Points.
                        </p>
                    </div>
                </div>
            )
        },
        {
            label: 'Brand & Splash',
            content: (
                <div className="space-y-6">
                    {recommended && (
                        <p className="text-sm font-bold text-body ml-1">
                            Recommended for {businessType(data.business_type).label.toLowerCase()}: <strong className="text-black">{findTemplate(recommended).name}</strong>. Pick any template you like.
                        </p>
                    )}
                    <SplashEditor
                        value={data.branding_json}
                        onChange={value => setData('branding_json', value)}
                        onTemplate={chooseTemplate}
                        onAccent={() => setPicked(p => ({ ...p, accent: true }))}
                        errors={errors}
                        propertyId={editingProperty?.id}
                        recommended={recommended}
                        business={business}
                    />
                    <div>
                        <label className="form-field__label">Splash Background</label>
                        <div className="tena-filepond-wrapper">
                            <FilePond
                                files={data.splash_image ? [data.splash_image] : []}
                                onupdatefiles={fileItems => {
                                    setData('splash_image', fileItems[0]?.file || null);
                                }}
                                allowMultiple={false}
                                maxFiles={1}
                                name="splash_image"
                                labelIdle='Drag & Drop your image or <span class="filepond--label-action">Browse</span>'
                                imagePreviewHeight={170}
                                imageCropAspectRatio="16:9"
                                imageResizeTargetWidth={1200}
                                imageResizeTargetHeight={675}
                                credits={false}
                                className="rounded-2xl overflow-hidden"
                            />
                        </div>
                        <p className="text-xs text-soft mt-3 font-bold   italic">
                            This image will be used as the background for your guest portal splash screen.
                        </p>
                    </div>
                    {data.splash_image_path && !data.splash_image && (
                        <div className="space-y-3">
                            <label className="block text-xs font-semibold   text-soft ml-1">Current Image</label>
                            <div className="w-full h-32 rounded-2xl overflow-hidden border border-black/5 relative group">
                                <img src={data.splash_image_path} className="w-full h-full object-cover transition-transform group-hover:scale-110" alt="Current" />
                                <div className="absolute inset-0 bg-black/20 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity">
                                    <span className="text-xs font-semibold text-white   bg-black/20 px-4 py-2 rounded-full backdrop-blur-sm">Active Preview</span>
                                </div>
                            </div>
                        </div>
                    )}
                </div>
            )
        },
        // Asked once, when it is set up; afterwards it is on the Edit page.
        !editingProperty && {
            label: 'Google reviews',
            content: (
                <div className="space-y-6">
                    <p className="text-sm font-bold text-body">
                        {business
                            ? 'About three hours after a visit, TenaFi can thank each customer and ask for a Google review. After an evening visit, it waits until morning.'
                            : 'The day after check-out, TenaFi can thank each guest and ask for a review.'}
                    </p>
                    <label className="flex items-center gap-3 text-sm font-bold cursor-pointer" style={{ display: 'flex' }}>
                        <input type="checkbox" className="h-4 w-4 accent-black" checked={data.review_requests_enabled} onChange={e => setData('review_requests_enabled', e.target.checked)} />
                        <span>Ask for reviews automatically</span>
                    </label>
                    <div>
                        <label htmlFor="f-review-url" className="form-field__label">Google review link</label>
                        <input id="f-review-url"
                            type="url"
                            className="form-input"
                            placeholder="https://g.page/r/..."
                            value={data.review_url}
                            onChange={e => setData('review_url', e.target.value)}
                        />
                        <p className="text-xs text-soft mt-2 ml-1 font-bold">In your Google Business Profile, choose “Ask for reviews” and copy the link. No link yet? Leave this for now: it’s on the Edit page too.</p>
                        <InputError className="mt-2" message={errors.review_url} />
                    </div>
                </div>
            )
        },
    ].filter(Boolean);

    return (
        <PageShell
            headTitle="Properties"
                title="Your Properties"
                subtitle={propertyTransfers?.incoming > 0
                    ? (propertyTransfers.incoming === 1
                        ? 'Someone wants to hand a property to you. Open Transfers to answer.'
                        : `${propertyTransfers.incoming} properties are waiting to be handed to you. Open Transfers to answer.`)
                    : undefined}
                breadcrumbs={breadcrumbs}
                actions={actions}
                stats={stats}
        >

            <ViewSwitcher
                label="Properties"
                views={[
                    { id: 'all', label: 'All properties', icon: Home, count: properties.length },
                    { id: 'online', label: 'WiFi online', icon: Wifi, count: properties.filter(online).length },
                    { id: 'offline', label: 'WiFi off or not set up', icon: WifiOff, count: properties.length - properties.filter(online).length },
                ]}
                value={view}
                onChange={setView}
            />

            <DataTable
                data={properties.filter((p) => view === 'all' || online(p) === (view === 'online'))}
                columns={columns}
                rowActions={rowActions}
                searchPlaceholder={t('Search properties...')}
                emptyIcon={Home}
                emptyMessage={t(properties.length ? 'No properties here' : 'No properties yet')}
                emptyAction={canManageSites ? { label: t('Add Property'), icon: <Plus size={16} />, onClick: openCreateModal } : null}
            />

            <TabbedModal
                show={showCreateModal}
                onClose={() => setShowCreateModal(false)}
                title={editingProperty ? 'Property Config' : 'Quick Onboard'}
                description={editingProperty ? `Updating ${editingProperty.name}` : 'Set up your WiFi page in seconds'}
                tabs={modalTabs}
                onConfirm={submit}
                confirmLabel={editingProperty ? 'Update Property' : 'Create Property'}
                processing={processing}
            />
            {ConfirmDialogEl}
        </PageShell>
    );
}
