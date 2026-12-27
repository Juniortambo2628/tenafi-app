import React, { useState } from 'react';
import { ChevronLeft, LineChart, MailOpen, MousePointerClick, PencilLine, Send } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import ChartCard from '@/Components/Dashboard/ChartCard';
import { BRAND_COLORS } from '@/constants';

const SERIES = {
    delivered: ['Delivered', BRAND_COLORS.dark, Send],
    opened: ['Opened', BRAND_COLORS.primary, MailOpen],
    clicks: ['Clicked', '#3B82F6', MousePointerClick],
};

/** One campaign's results, from its own sends (MarketingController::analytics). */
export default function MarketingAnalytics({ campaign, performance, summary }) {
    const [view, setView] = useState('all');
    const shown = view === 'all' ? Object.keys(SERIES) : [view];

    return (
        <PageShell
            headTitle={`Analytics: ${campaign.name}`}
            title={campaign.name}
            breadcrumbs={[{ label: 'Marketing', href: route('host.marketing.index') }, { label: 'Results' }]}
            actions={[
                { label: 'Back', icon: ChevronLeft, href: route('host.marketing.index') },
                { label: 'Edit Campaign', variant: 'primary', icon: PencilLine, href: route('host.marketing.edit', campaign.id) },
            ]}
            stats={[
                { label: 'Delivered', value: summary.totalDelivered },
                { label: 'Open rate', value: summary.openRate },
                { label: 'Click rate', value: summary.clickRate },
                { label: 'Unsubscribes', value: summary.unsubscribes },
            ]}
        >
            <ViewSwitcher
                label="Results"
                views={[
                    { id: 'all', label: 'All results', icon: LineChart },
                    ...Object.entries(SERIES).map(([id, [label, , icon]]) => ({ id, label, icon })),
                ]}
                value={view}
                onChange={setView}
            />
            <ChartCard
                key={view}
                data={performance}
                type="area"
                dataKeys={shown}
                colors={shown.map((id) => SERIES[id][1])}
                title={view === 'all' ? 'Results by day' : `${SERIES[view][0]} by day`}
                subtitle={view === 'all' ? 'Delivered, opened and clicked' : undefined}
                height={360}
                showLegend={view === 'all'}
            />
        </PageShell>
    );
}
