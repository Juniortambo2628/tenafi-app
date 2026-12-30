import { sentence } from '@/lib/words';
import React, { useState } from 'react';
import { Link } from '@inertiajs/react';
import ChartCard from '@/Components/Dashboard/ChartCard';
import Facts, { Rows, TitledCard } from '@/Components/Dashboard/Facts';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import PageShell from '@/Layouts/PageShell';
import { Activity, BarChart3, DollarSign, Plus, Users } from 'lucide-react';
import { motion } from 'framer-motion';
import './Dashboard.css';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { BRAND_COLORS } from '@/constants';
import { kes, series } from '@/lib/figures';
import BusinessHome from '@/Components/Dashboard/BusinessHome';

const VIEWS = [
    { id: 'overview', label: 'Overview', icon: <Activity size={14} /> },
    { id: 'guests', label: 'Guests', icon: <Users size={14} /> },
    { id: 'revenue', label: 'Revenue', icon: <DollarSign size={14} /> },
    { id: 'properties', label: 'Properties', icon: <BarChart3 size={14} /> },
];

export default function Dashboard({ properties, stats, analytics, business = null }) {
    const [activeView, setActiveView] = useState('overview');
    // Businesses and events: visits, repeat customers, reviews and sites instead of rental occupancy and extras.
    if (business) return <BusinessHome data={business} userName={stats.userName} />;
    const guestTrend = stats.guestTrend || 0;

    const totalGuests = stats.totalGuests || 0;
    const heroStats = [
        { label: 'Total Guests', value: totalGuests, trend: guestTrend !== 0 ? guestTrend : undefined, trendLabel: 'vs. last week', chart: series(analytics.guestGrowth, 'guests', { total: totalGuests }), contrast: true },
        { label: 'Revenue', value: stats.totalRevenue || 0, format: kes, hint: `${stats.totalOrders || 0} ${stats.totalOrders === 1 ? 'order' : 'orders'}`, chart: series(analytics.orderRevenue, 'revenue', { label: 'Revenue each day' }) },
        { label: 'Occupancy', value: stats.avgOccupancy ?? '—', hint: 'Last 30 days' },
        { label: 'Properties', value: stats.totalProperties || 0, hint: `${stats.onlineAPs || 0} access points online` },
    ];

    const actions = [
        { label: 'Add Property', variant: 'primary', icon: <Plus size={16} />, href: route('host.properties.index') },
    ];

    const breadcrumbs = [{ label: 'Overview' }];

    const container = {
        hidden: { opacity: 0 },
        show: { opacity: 1, transition: { staggerChildren: 0.08 } }
    };

    const item = {
        hidden: { opacity: 0, y: 16 },
        show: { opacity: 1, y: 0 }
    };

    const formatCurrency = (value) => `KES ${Number(value).toLocaleString()}`;

    return (
        <PageShell
            headTitle="Host Dashboard"
                title={`Welcome back, ${stats.userName || 'Superhost'}`}
                breadcrumbs={breadcrumbs}
                actions={actions}
                stats={heroStats}
        >

            <ViewSwitcher views={VIEWS} value={activeView} onChange={setActiveView} />

            <motion.div
                variants={container}
                initial="hidden"
                animate="show"
                key={activeView}
                className="host-dashboard-grid"
            >
                {activeView === 'overview' && (
                    <motion.div variants={item} className="host-overview">
                        <ChartCard
                            data={analytics.guestGrowth}
                            type="area"
                            dataKeys={['guests']}
                            colors={[BRAND_COLORS.primary]}
                            title="Guest Growth"
                            subtitle={`Trend: ${guestTrend >= 0 ? '+' : ''}${guestTrend}% this week`}
                            height={280}
                        />
                        <TitledCard
                            title="Active properties"
                            end={<Link href={route('host.properties.index')} className="host-dashboard-see-all">See all</Link>}
                        >
                            <Rows
                                empty="No properties yet"
                                rows={properties.map((property) => ({
                                    id: property.id,
                                    title: property.name,
                                    sub: [
                                        property.occupancy_rate != null && `${property.occupancy_rate}% occupied`,
                                        `${property.guests_count} ${property.guests_count === 1 ? 'guest' : 'guests'}`,
                                    ].filter(Boolean).join(' · '),
                                    end: <StatusBadge status={property.network_status} />,
                                    href: route('host.properties.show', property.id),
                                }))}
                            />
                        </TitledCard>
                        <TitledCard title="Quick stats">
                            <Facts items={[
                                ['Orders', stats.totalOrders || 0],
                                ['Revenue', formatCurrency(stats.totalRevenue || 0)],
                                ['Campaigns', stats.activeCampaigns || 0],
                                ['Access points online', stats.onlineAPs || 0],
                            ]} />
                        </TitledCard>
                    </motion.div>
                )}

                {activeView === 'guests' && (
                    <div className="host-full-width">
                        <motion.div variants={item} className="host-chart-row">
                            <ChartCard
                                data={analytics.guestMonthly}
                                type="bar"
                                dataKeys={['guests']}
                                colors={[BRAND_COLORS.primary]}
                                title="Monthly Guests"
                                subtitle="Guest growth over 6 months"
                                height={320}
                            />
                            {analytics.guestSources.length > 0 && (
                                <ChartCard
                                    data={analytics.guestSources}
                                    type="pie"
                                    dataKeys={['value']}
                                    colors={[BRAND_COLORS.primary, '#3B82F6', '#10B981', '#EF4444', '#8B5CF6']}
                                    title="Guest Sources"
                                    subtitle="Where guests come from"
                                    height={320}
                                    xAxisKey="name"
                                    showLegend
                                />
                            )}
                        </motion.div>
                        <motion.div variants={item}>
                            <ChartCard
                                data={analytics.guestGrowth}
                                type="area"
                                dataKeys={['guests']}
                                colors={[BRAND_COLORS.primary]}
                                title="Daily Guest Connections"
                                subtitle="Last 30 days"
                                height={280}
                            />
                        </motion.div>
                    </div>
                )}

                {activeView === 'revenue' && (
                    <div className="host-full-width">
                        <motion.div variants={item}>
                            <ChartCard
                                data={analytics.orderRevenue}
                                type="area"
                                dataKeys={['revenue']}
                                colors={['#10B981']}
                                title="Order Revenue"
                                subtitle="Last 30 days"
                                height={320}
                                formatTooltip={({ payload, label }) => (
                                    <div className="chart-tooltip">
                                        <p className="chart-tooltip__label">{label}</p>
                                        <div className="chart-tooltip__item">
                                            <span className="chart-tooltip__dot" style={{ background: '#10B981' }} />
                                            <span className="chart-tooltip__value">{formatCurrency(payload[0]?.value)}</span>
                                        </div>
                                    </div>
                                )}
                            />
                        </motion.div>
                        {analytics.campaignStats.length > 0 && (
                            <motion.div variants={item}>
                                <TitledCard title="Campaign performance">
                                    <Rows rows={analytics.campaignStats.map((c, i) => ({ id: i, title: c.type === 'sms' ? 'SMS' : sentence(c.type), sub: `${c.count} ${c.count === 1 ? 'campaign' : 'campaigns'}`, end: `${c.sent} sent · ${c.opened} opened` }))} />
                                </TitledCard>
                            </motion.div>
                        )}
                    </div>
                )}

                {activeView === 'properties' && (
                    <div className="host-full-width">
                        <motion.div variants={item} className="host-chart-row">
                            <ChartCard
                                data={analytics.guestsPerProperty}
                                type="bar"
                                dataKeys={['guests']}
                                colors={[BRAND_COLORS.primary, '#3B82F6', '#10B981', '#8B5CF6']}
                                title="Guests per Property"
                                subtitle="Distribution across properties"
                                height={320}
                                xAxisKey="name"
                            />
                            {analytics.occupancyData.length > 0 && (
                                <ChartCard
                                    data={analytics.occupancyData}
                                    type="bar"
                                    dataKeys={['occupancy']}
                                    colors={[BRAND_COLORS.primary]}
                                    title="Occupancy Rates"
                                    subtitle="Nights booked in the last 30 days, % by property"
                                    height={320}
                                    xAxisKey="name"
                                />
                            )}
                        </motion.div>
                    </div>
                )}
            </motion.div>
        </PageShell>
    );
}
