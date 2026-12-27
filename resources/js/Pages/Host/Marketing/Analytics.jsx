import React from 'react';
import { ChevronLeft, PencilLine } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import ChartCard from '@/Components/Dashboard/ChartCard';
import { BRAND_COLORS } from '@/constants';

/** One campaign's results, from its own sends (MarketingController::analytics). */
export default function MarketingAnalytics({ campaign, performance, summary }) {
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
            <ChartCard
                data={performance}
                type="area"
                dataKeys={['delivered', 'opened', 'clicks']}
                colors={[BRAND_COLORS.dark, BRAND_COLORS.primary, '#3B82F6']}
                title="Results by day"
                subtitle="Delivered, opened and clicked"
                height={360}
                showLegend
            />
        </PageShell>
    );
}
