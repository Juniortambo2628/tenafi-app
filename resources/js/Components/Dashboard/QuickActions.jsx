import React from 'react';
import { usePage } from '@inertiajs/react';
import { QuickActionCards } from '@okjt/dashboard';
import { MapPin, Megaphone, ShoppingBag, Users, Wifi } from 'lucide-react';
import { TitledCard } from './Facts';
import { useTerms } from './Terms';

/** What a host or business opens most, as the kit's large cards. Campaigns are the account owner's. */
export default function QuickActions() {
    const t = useTerms();
    const { auth } = usePage().props;
    const isOwner = !auth.team?.member;
    const rentals = !auth.account || auth.account.type === 'host';
    const actions = [
        { id: 'guests', label: t('Guests'), description: t('See who joined your WiFi'), icon: Users, href: route('host.guests.index') },
        isOwner && { id: 'campaign', label: 'New Campaign', description: 'Write a WhatsApp, SMS or email message', icon: Megaphone, href: route('host.marketing.builder') },
        { id: 'properties', label: t('Properties'), description: 'WiFi page, reviews and settings', icon: MapPin, href: route('host.properties.index') },
        rentals
            ? { id: 'orders', label: 'Orders', description: 'Extras your guests asked for', icon: ShoppingBag, href: route('host.orders.index') }
            : { id: 'wifi', label: 'Access Points', description: 'Which are online', icon: Wifi, href: route('host.access-points.index') },
    ].filter(Boolean);

    return (
        <TitledCard title="Quick Actions" className="quick-actions">
            <QuickActionCards actions={actions} />
        </TitledCard>
    );
}
