import React, { useEffect, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import './Show.css';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import PageShell from '@/Layouts/PageShell';
import Facts, { Rows, TitledCard } from '@/Components/Dashboard/Facts';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { ArrowLeft, BadgeCheck, MapPin, Palette, PencilLine, QrCode, Radio, Trash2, Users, Wifi } from 'lucide-react';
import { useTerms } from '@/Components/Dashboard/Terms';
import { useConfirm } from '@/hooks/useConfirm';
import WifiQrCard from '@/Components/Properties/WifiQrCard';

const when = (iso) => (iso ? new Date(iso).toLocaleString() : '—');

export default function PropertyShow({ property, wifi = {}, staffWifi = null, wifiQrEnabled = false }) {
    const { confirm, ConfirmDialogEl } = useConfirm();
    const [view, setView] = useState('wifi');
    useEffect(() => {
        const timer = setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['property', 'wifi', 'staffWifi'] });
        }, 30000);
        return () => clearInterval(timer);
    }, []);
    const breadcrumbs = [
        { label: 'WiFi Access', href: route('host.properties.index') },
        { label: property.name },
    ];

    const t = useTerms();
    const { account } = usePage().props.auth || {};
    // Occupancy limits and booking-system (PMS) sync are for rentals only.
    const isRentals = !account || account.type === 'host';
    const stats = [
        { label: t('Guests'), value: property.guests_count },
        { label: 'Access Points', value: property.access_points_count },
        isRentals && { label: 'Occupancy Limit', value: property.occupancy_threshold + ' guests' },
    ].filter(Boolean);

    const remove = async () => {
        const ok = await confirm({
            title: 'Delete Property',
            message: `Delete "${property.name}"? This will remove all associated guests and data. This cannot be undone.`,
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (!ok) return;
        router.delete(route('host.properties.destroy', property.id), {
            onSuccess: () => notify.success('Property deleted'),
            onError: () => notify.error('Failed to delete property'),
        });
    };

    return (
        <PageShell
                title={property.name}
                breadcrumbs={breadcrumbs}
                stats={stats}
                actions={[
                    { label: 'Back', icon: <ArrowLeft size={16} />, href: route('host.properties.index') },
                    { label: 'Edit', icon: PencilLine, href: route('host.properties.edit', property.id) },
                    { label: 'Splash Studio', variant: 'primary', icon: Palette, href: route('host.properties.splash', property.id) },
                    { label: 'Delete Property', variant: 'danger', icon: Trash2, onClick: remove },
                ]}
        >
            <ViewSwitcher
                label="Property"
                views={[
                    { id: 'wifi', label: 'WiFi setup', icon: <Wifi size={14} /> },
                    { id: 'guests', label: 'Guests', icon: <Users size={14} />, count: wifi.guests || undefined },
                    { id: 'points', label: 'Access points', icon: <Radio size={14} />, count: property.access_points_count },
                    staffWifi && { id: 'staff', label: 'Staff WiFi', icon: <BadgeCheck size={14} /> },
                    wifiQrEnabled && { id: 'qr', label: 'QR card', icon: <QrCode size={14} /> },
                    { id: 'details', label: 'Details', icon: <MapPin size={14} /> },
                ].filter(Boolean)}
                value={view}
                onChange={setView}
            />

            {view === 'wifi' && (
                <TitledCard title="WiFi setup" text="Five steps, from the page guests see to the first connection.">
                    <ol className="host-properties-show-steps">
                        <li><Link className="underline" href={route('host.properties.splash', property.id)}>Design the splash page in the Splash Studio</Link> (welcome note, house info, local picks, offers), then <a className="underline" href={route('host.properties.splash-preview', property.id)} target="_blank" rel="noopener noreferrer">preview the saved splash</a>.</li>
                        <li><Link className="underline" href={route('host.access-points.index')}>Register the UniFi access point</Link> using its device MAC and select this property. {property.access_points_count} registered.</li>
                        <li>Controller: <strong>{wifi.controllerConfigured ? 'Credentials saved — admin must verify connectivity' : 'Not configured — ask the administrator to connect UniFi'}</strong>.</li>
                        <li>Enable the guest hotspot / external portal on the controller for <strong>{property.wifi_ssid || 'your guest SSID'}</strong>. Portal URL: <code className="break-all">{wifi.portalUrl}</code>. Allow tena-fi.com over HTTPS before guest authentication.</li>
                        <li>Join the guest WiFi from a phone with mobile data disabled. Complete the splash form and check internet access and the Guests section here.</li>
                    </ol>
                    <p className="host-properties-show-note">Saving an SSID here does not configure the router. Preview does not authorize devices. Device status syncs approximately every 5 minutes; this page refreshes every 30 seconds.</p>
                </TitledCard>
            )}

            {view === 'guests' && (
                <TitledCard title="WiFi guest engagement" text="Visits are counted after controller authorization; reconnects within 6 hours count as one visit.">
                    <Facts items={[
                        ['WiFi guests', wifi.guests || 0],
                        ['Visits', wifi.visits || 0],
                        ['Connected in the last 24 hours', wifi.recentGuests || 0],
                        ['Opted in to offers', wifi.marketingOptIns || 0],
                    ]} />
                    <Rows
                        empty={t('No WiFi guests yet. The first successful connection will appear here.')}
                        rows={(wifi.latestGuests || []).map((guest) => ({
                            id: guest.id,
                            title: guest.first_name,
                            sub: `${guest.total_visits} ${guest.total_visits === 1 ? 'visit' : 'visits'} · ${guest.marketing_opt_in ? 'Offers opted in' : 'No offers consent'}`,
                            end: when(guest.last_connected),
                            href: route('host.guests.show', guest.id),
                        }))}
                    />
                </TitledCard>
            )}

            {view === 'points' && (
                <TitledCard title="Access points" text="The number of clients comes from UniFi and includes devices that may not have completed the form.">
                    <Rows
                        empty="No access point registered here yet."
                        rows={(property.access_points || []).map((ap) => ({
                            id: ap.id,
                            title: ap.name,
                            sub: `${ap.mac_address} · ${ap.connected_clients_count} clients · Last seen: ${ap.last_seen ? when(ap.last_seen) : 'Not seen yet'}`,
                            end: <StatusBadge status={ap.status} />,
                            href: route('host.access-points.show', ap.id),
                        }))}
                    />
                </TitledCard>
            )}

            {view === 'staff' && staffWifi && (
                <TitledCard title="Staff WiFi" text="Staff sign in with their name and work email or staff ID. They are kept apart from your customer list and never get marketing messages.">
                    <Facts items={[['Network', staffWifi.ssid], ['Staff signed in today', staffWifi.today]]} />
                    <Rows
                        empty={`No staff sign-ins yet. Join ${staffWifi.ssid} from a phone to try it.`}
                        rows={staffWifi.latest.map((s) => ({
                            id: s.id,
                            title: s.name,
                            sub: `${s.identifier || 'No ID'} · ${s.visits} ${s.visits === 1 ? 'visit' : 'visits'}`,
                            end: when(s.last_seen_at),
                        }))}
                    />
                </TitledCard>
            )}

            {view === 'qr' && wifiQrEnabled && <WifiQrCard key={property.id} property={property} />}

            {view === 'details' && (
                <TitledCard title="Property details">
                    <Facts items={[
                        ['Address', property.address || 'Not set'],
                        ['WiFi SSID', property.wifi_ssid || 'Not configured'],
                        isRentals && ['PMS integration', property.pms_integration_type
                            ? <StatusBadge status={`${property.pms_integration_type} ${property.pms_connection_status || 'pending'}`} tone={property.pms_connection_status === 'connected' ? 'success' : property.pms_connection_status === 'pending' ? 'warning' : 'danger'} />
                            : <StatusBadge status="Not linked" tone="neutral" />],
                    ]} />
                    {property.splash_image_path && <img src={property.splash_image_path} alt="The splash page’s photo" className="host-properties-show-photo" />}
                </TitledCard>
            )}

            {ConfirmDialogEl}
        </PageShell>
    );
}
