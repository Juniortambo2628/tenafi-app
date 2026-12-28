import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import PageShell from '@/Layouts/PageShell';
import GlassCard from '@/Components/Dashboard/GlassCard';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { useConfirm } from '@/hooks/useConfirm';
import {
    Play,
    Plus,
    BarChart3,
    Clock,
    Edit2,
    Trash2,
    Pause,
    Zap,
    Megaphone } from 'lucide-react';
import './Index.css';

export default function MarketingIndex({ campaigns, stats, messagesLeft = null, insights = [], triggers = [] }) {
    const { confirm, ConfirmDialogEl } = useConfirm();
    const [view, setView] = useState('campaigns');

    const handleDelete = async (campaign) => {
        const ok = await confirm({
            title: 'Delete Campaign',
            message: `Delete campaign "${campaign.name}"?`,
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (!ok) return;
        router.delete(route('host.marketing.destroy', campaign.id), {
            preserveScroll: true,
            onSuccess: () => notify.success('Campaign deleted'),
            onError: () => notify.error('Failed to delete campaign'),
        });
    };

    const columns = [
        {
            header: 'Campaign',
            accessorKey: 'name',
            cell: ({ row: { original: campaign } }) => <Stack title={campaign.name} sub={campaign.last_sent ? `Last sent ${campaign.last_sent}` : campaign.sent ? 'Sent' : 'Not sent yet'} />,
        },
        {
            header: 'Type',
            accessorKey: 'type',
        },
        {
            header: 'Status',
            accessorKey: 'status',
            cell: ({ getValue }) => <StatusBadge status={getValue()} />,
        },
        {
            header: 'Performance',
            accessorKey: 'performance',
        },
    ];

    const change = (campaign, name, done, failed) => router.post(route(name, campaign.id), {}, {
        preserveScroll: true,
        onSuccess: () => notify.success(done),
        onError: () => notify.error(failed),
    });
    const rowActions = [
        { key: 'edit', label: 'Edit', icon: Edit2, variant: 'main', href: (c) => route('host.marketing.edit', c.id) },
        { key: 'results', label: 'Results', icon: BarChart3, href: (c) => route('host.marketing.analytics', c.id) },
        { key: 'send', label: 'Activate and send', icon: Play, hidden: (c) => c.status === 'Active', onClick: (c) => change(c, 'host.marketing.activate', 'Campaign activated', 'Failed to activate campaign') },
        { key: 'pause', label: 'Pause', icon: Pause, hidden: (c) => c.status !== 'Active', onClick: (c) => change(c, 'host.marketing.pause', 'Campaign paused', 'Failed to pause campaign') },
        { key: 'delete', label: 'Delete', icon: Trash2, variant: 'danger', onClick: handleDelete },
    ];
    const breadcrumbs = [{ label: 'Marketing' }];

    const actions = [
        { label: 'Open Campaign Studio', variant: 'primary', icon: <Plus size={16} />, href: route('host.marketing.builder') },
    ];

    const heroStats = [
        { label: 'Total Messages', value: stats.totalSent.toLocaleString() },
        { label: 'Avg. Open Rate', value: stats.avgOpenRate },
        { label: 'Total Clicks', value: stats.clicks.toLocaleString() },
        { label: 'Reachable Guests', value: (stats.reachable ?? 0).toLocaleString() },
        messagesLeft !== null && { label: 'Messages Left', value: messagesLeft.toLocaleString() },
    ].filter(Boolean);

    return (
        <PageShell
                title="Marketing"
                breadcrumbs={breadcrumbs}
                actions={actions}
                stats={heroStats}
        >

            <ViewSwitcher
                label="Marketing"
                views={[
                    { id: 'campaigns', label: 'Campaigns', count: campaigns.length, icon: <Megaphone size={14} /> },
                    { id: 'triggers', label: 'Sent by themselves', icon: <Clock size={14} /> },
                    { id: 'suggestions', label: 'Suggestions', count: insights.length || undefined, icon: <Zap size={14} /> },
                ]}
                value={view}
                onChange={setView}
            />

            {view === 'campaigns' && (
                <DataTable
                    data={campaigns}
                    columns={columns}
                    rowActions={rowActions}
                    searchPlaceholder="Search campaigns..."
                    emptyIcon={Megaphone}
                    emptyMessage="No campaigns yet"
                    emptyAction={{ label: 'Open Campaign Studio', icon: <Plus size={14} />, href: route('host.marketing.builder') }}
                />
            )}

            {view === 'triggers' && (
                <GlassCard>
                    <p className="host-marketing-index-intro">Campaigns that go out on their own when something happens. One is on when an active campaign uses it.</p>
                    <div className="host-marketing-index-rows">
                        {triggers.map((trigger) => <TriggerItem key={trigger.title} {...trigger} />)}
                    </div>
                </GlassCard>
            )}

            {view === 'suggestions' && (
                <GlassCard>
                    <p className="host-marketing-index-intro">From your own numbers.</p>
                    <div className="host-marketing-index-rows">
                        {insights.length === 0
                            ? <p className="host-marketing-index-row">Nothing to fix right now. Keep your campaigns running.</p>
                            : insights.map((tip) => <SuggestionItem key={tip.text} {...tip} />)}
                    </div>
                </GlassCard>
            )}
            {ConfirmDialogEl}
        </PageShell>
    );
}

// A trigger is on when at least one active campaign uses it.
function TriggerItem({ title, active }) {
    return (
        <Link href={route('host.marketing.builder')} className="host-marketing-index-row host-marketing-index-row--link">
            <b>{title}</b>
            <StatusBadge status={active ? `${active} active` : 'Set up'} tone={active ? 'success' : 'neutral'} />
        </Link>
    );
}

function SuggestionItem({ text, detail, href }) {
    const body = <span><b>{text}</b><small>{detail}</small></span>;

    return href
        ? <Link href={href} className="host-marketing-index-row host-marketing-index-row--link">{body}</Link>
        : <div className="host-marketing-index-row">{body}</div>;
}
