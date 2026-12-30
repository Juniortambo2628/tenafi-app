import React, { useMemo } from 'react';
import { usePage } from '@inertiajs/react';
import {
    Activity, AlignLeft, ArrowLeftRight, Bell, Building2, CalendarDays, CreditCard, DoorOpen, FileText, Globe,
    LayoutDashboard, Megaphone, Router, Settings, Smartphone, UserCog, Users, UserX, Wifi,
} from 'lucide-react';
import { InertiaRouter } from '@okjt/inertia';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { DashboardProvider, DashboardShell } from '@okjt/dashboard';
import { hasRoute } from '@/lib/route';
import { useBrand } from '@/Components/BrandLogo';
import { useTerms } from '@/Components/Dashboard/Terms';
import { DashboardThemeProvider } from '@/hooks/useTheme';
import useContrastPanel from '@/hooks/useContrastPanel';
import { findRecords } from './findRecords';
import { HelpMenu, NotificationsMenu, ProfileMenu, ThemeMenu } from './HeaderMenus';
import './DashboardLayout.css';

// The kit's frame asks for one; TenaFi's pages get their data from Inertia.
const queryClient = new QueryClient();

const pathOf = (name) => new URL(route(name), 'http://x').pathname;

/** The sidebar's pages for this account, in groups. An item stays lit on the pages under its address. */
function groupsFor({ auth }) {
    const role = auth.user.role || 'host';
    // Billing, marketing and the team belong to the account owner, not to a manager they invited.
    const isOwner = !auth.team?.member;

    if (role === 'admin') {
        return [
            { items: [{ name: 'Overview', icon: LayoutDashboard, route: 'admin.dashboard' }] },
            {
                title: 'Accounts',
                items: [
                    { name: 'Accounts', icon: Building2, route: 'admin.hosts.index' },
                    { name: 'Users', icon: Users, route: 'admin.users.index' },
                    { name: 'Sign-ups', icon: AlignLeft, route: 'admin.registrations.index' },
                    { name: 'Delete Requests', icon: UserX, route: 'admin.delete-requests.index' },
                    auth.adminTransfers && { name: 'Transfers', icon: ArrowLeftRight, route: 'admin.transfers.index' },
                ],
            },
            {
                title: 'Money & Equipment',
                items: [
                    { name: 'Payments', icon: CreditCard, route: 'admin.payments.index' },
                    auth.eventBilling && { name: 'Event Quotes', icon: CalendarDays, route: 'admin.event-quotes.index' },
                    auth.deviceRegister && { name: 'Devices', icon: Router, route: 'admin.devices.index' },
                    { name: 'M-Pesa', icon: Smartphone, route: 'admin.mpesa.edit' },
                ],
            },
            {
                title: 'Website',
                items: [
                    { name: 'Public Pages', icon: Globe, route: 'admin.landing.index' },
                    { name: 'Policies', icon: FileText, route: 'admin.policies.index' },
                ],
            },
            {
                title: 'Platform',
                items: [
                    { name: 'WiFi Portal', icon: Wifi, route: 'admin.wifi.edit' },
                    { name: 'System', icon: Activity, route: 'admin.system.index' },
                    { name: 'Settings', icon: Settings, route: 'admin.settings.index' },
                ],
            },
        ];
    }

    if (role === 'staff') {
        return [{
            items: [
                { name: 'Overview', icon: LayoutDashboard, route: 'staff.dashboard' },
                { name: 'Settings', icon: Settings, route: 'profile.edit' },
            ],
        }];
    }

    return [
        { items: [{ name: 'Dashboard', icon: LayoutDashboard, route: 'host.dashboard' }] },
        {
            title: 'People',
            items: [
                auth.account?.type === 'event' && { name: 'Events', icon: CalendarDays, route: 'host.events.index' },
                { name: 'Guests', icon: Users, route: 'host.guests.index' },
                auth.visitorLog && { name: 'Visitors', icon: DoorOpen, route: 'host.visitors.index' },
                isOwner && { name: 'Marketing', icon: Megaphone, route: 'host.marketing.index' },
            ],
        },
        {
            title: 'Places',
            items: [{ name: 'WiFi Access', icon: Wifi, route: 'host.properties.index' }],
        },
        {
            title: 'Account',
            items: [
                isOwner && auth.team?.enabled && { name: 'Team', icon: UserCog, route: 'host.team.index' },
                isOwner && { name: 'Billing', icon: CreditCard, route: 'host.billing.index' },
                { name: 'Notifications', icon: Bell, route: 'profile.notifications' },
                { name: 'Settings', icon: Settings, route: 'profile.edit' },
            ],
        },
    ];
}

const HOME = { admin: 'admin.dashboard', staff: 'staff.dashboard' };

/**
 * Every dashboard page's frame: the OKJT kit's DashboardShell, arranged as in
 * Mkreativity (Kevin, 23 December 2026) in TenaFi's own yellow and near-black.
 * Mounted once as the persistent layout (see app.jsx), so the sidebar and the
 * header keep their state while only the page swaps.
 */
export default function DashboardLayout({ children }) {
    useContrastPanel();
    const { props } = usePage();
    const t = useTerms();
    const brand = useBrand();

    const dashboard = useMemo(() => {
        const nav = groupsFor(props)
            .map((group) => ({
                title: group.title,
                items: group.items.filter((item) => item && hasRoute(item.route)).map((item) => ({
                    path: pathOf(item.route),
                    icon: item.icon,
                    label: t(item.name),
                })),
            }))
            .filter((group) => group.items.length > 0);

        return {
            home: { label: 'Dashboard', path: pathOf(HOME[props.auth.user.role] ?? 'host.dashboard') },
            shell: {
                logo: { src: brand.dark, alt: brand.name, to: '/' },
                nav,
                background: 'var(--tena-backdrop)',
                sidebarBackground: 'var(--tena-sidebar)',
                sidebarScrollbar: 'rgb(255 255 255 / 0.2) transparent',
                sidebarWidth: 264,
                collapsible: true,
                logoBoxClass: 'px-6 py-6',
                logoClass: 'h-10 w-auto',
                navItemClass: 'px-3.5 py-2.5 rounded-xl',
                navActiveClass: 'bg-primary text-[#1b1b1b] font-semibold [&>div]:hidden',
                navIdleClass: 'text-white/70 hover:bg-white/10 hover:text-white',
                headerBackground: 'var(--tena-header)',
                headerBorder: '1px solid var(--okjt-glass-line)',
                // The search is for admins and hosts; staff have one page.
                search: props.auth.user.role !== 'staff' && {
                    find: findRecords(props.auth.user.role === 'admin' ? 'admin.search' : 'host.search', t),
                    placeholder: props.auth.user.role === 'admin' ? 'Search hosts, guests, properties and pages' : t('Search guests, properties and pages'),
                    buttonClass: 'dashboard-layout__menu-button',
                    recentKey: `tena-recent-${props.auth.user.id}`,
                },
                headerActions: [ThemeMenu, HelpMenu],
                Notifications: NotificationsMenu,
                AccountMenu: ProfileMenu,
            },
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [props.auth, brand.dark, brand.name]);

    return (
        <DashboardThemeProvider>
            <InertiaRouter>
                <QueryClientProvider client={queryClient}>
                    <DashboardProvider dashboard={dashboard}>
                        <DashboardShell>{children}</DashboardShell>
                    </DashboardProvider>
                </QueryClientProvider>
            </InertiaRouter>
        </DashboardThemeProvider>
    );
}
