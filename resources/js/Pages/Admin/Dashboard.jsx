import { sentence } from '@/lib/words';
import React, { useState } from 'react';
import ChartCard from '@/Components/Dashboard/ChartCard';
import { Link } from '@inertiajs/react';
import { Rows, TitledCard } from '@/Components/Dashboard/Facts';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import PageShell from '@/Layouts/PageShell';
import { Activity, DollarSign, TrendingUp, UserPlus } from 'lucide-react';
import { motion } from 'framer-motion';
import './Dashboard.css';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { BRAND_COLORS } from '@/constants';
import { kes, series } from '@/lib/figures';
import { formatDay } from '@/lib/dates';

const VIEWS = [
    { id: 'overview', label: 'Overview', icon: <Activity size={14} /> },
    { id: 'revenue', label: 'Revenue', icon: <DollarSign size={14} /> },
    { id: 'growth', label: 'Growth', icon: <TrendingUp size={14} /> },
    { id: 'registrations', label: 'Signups', icon: <UserPlus size={14} /> },
];

export default function AdminDashboard({ stats, hosts, recentRegistrations, analytics }) {
    const [activeView, setActiveView] = useState('overview');

    const heroStats = [
        { label: 'Revenue', value: Number(stats.totalRevenue) || 0, format: kes, chart: series(analytics.revenue, 'revenue', { kind: 'bars', label: 'Revenue each month' }), contrast: true },
        { label: 'Total Guests', value: stats.totalGuests, chart: series(analytics.guests, 'guests', { total: stats.totalGuests }) },
        { label: 'Properties', value: stats.totalProperties, hint: `${stats.newPropertiesThisMonth} new this month`, chart: series(analytics.properties, 'properties', { total: stats.totalProperties }) },
        { label: 'Active Hosts', value: stats.totalHosts, hint: `${stats.newHostsThisMonth} new this month` },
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
            headTitle="Admin Dashboard"
                title="Platform Overview"
                breadcrumbs={breadcrumbs}
                stats={heroStats}
                rootRoute="admin.dashboard"
        >

            <ViewSwitcher views={VIEWS} value={activeView} onChange={setActiveView} />

            <motion.div
                variants={container}
                initial="hidden"
                animate="show"
                key={activeView}
                className="admin-dashboard-grid"
            >
                {activeView === 'overview' && (
                    <motion.div variants={item} className="admin-overview">
                        <ChartCard
                            data={analytics.revenue}
                            type="area"
                            dataKeys={['revenue']}
                            colors={['#10B981']}
                            title="Revenue Trend"
                            subtitle="Monthly revenue (M-Pesa)"
                            height={280}
                            formatTooltip={({ payload, label }) => (
                                <div className="chart-tooltip">
                                    <p className="chart-tooltip__label">{label}</p>
                                    <div className="chart-tooltip__item">
                                        <span className="chart-tooltip__dot" style={{ background: '#10B981' }} />
                                        <span className="chart-tooltip__name">Revenue</span>
                                        <span className="chart-tooltip__value">{formatCurrency(payload[0]?.value)}</span>
                                    </div>
                                </div>
                            )}
                        />
                        <TitledCard
                            title="Recent hosts"
                            end={<Link href={route('admin.hosts.index')} className="admin-view-all-link">See all</Link>}
                        >
                            <Rows
                                empty="No hosts yet"
                                rows={hosts.map((host) => ({
                                    id: host.id,
                                    title: host.name,
                                    sub: `${host.email} · ${host.properties_count} ${host.properties_count === 1 ? 'property' : 'properties'}`,
                                    end: <StatusBadge status={host.status} />,
                                    href: route('admin.hosts.show', host.id),
                                }))}
                            />
                        </TitledCard>
                        <TitledCard title="Sign-ups Waiting" text={`${stats.pendingApprovals} waiting for an account, ${stats.totalSignups} sign-ups in all.`}
                            end={<Link href={route('admin.registrations.index', { stage: 'waiting' })} className="admin-view-all-link">See all</Link>}
                        >
                            <Rows
                                empty="Nobody waiting"
                                rows={recentRegistrations.map((reg) => ({
                                    id: reg.id,
                                    title: [reg.first_name, reg.last_name].filter(Boolean).join(' ') || 'Call-back request',
                                    sub: [reg.property_count && `${reg.property_count} ${reg.property_count === 1 ? 'property' : 'properties'}`, sentence(reg.property_type)].filter(Boolean).join(' · '),
                                    end: formatDay(reg.created_at),
                                }))}
                            />
                        </TitledCard>
                    </motion.div>
                )}

                {activeView === 'revenue' && (
                    <div className="admin-full-width">
                        <motion.div variants={item} className="admin-chart-row">
                            <ChartCard
                                data={analytics.revenue}
                                type="area"
                                dataKeys={['revenue']}
                                colors={['#10B981']}
                                title="Revenue Trend"
                                subtitle="Monthly M-Pesa revenue"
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
                            <ChartCard
                                data={analytics.transactionStatus}
                                type="pie"
                                dataKeys={['value']}
                                colors={['#10B981', '#F59E0B', '#EF4444']}
                                title="Transaction Status"
                                subtitle="M-Pesa breakdown"
                                height={320}
                                xAxisKey="name"
                                showLegend
                            />
                            <ChartCard
                                data={analytics.planMix}
                                type="pie"
                                dataKeys={['value']}
                                colors={['#9CA3AF', BRAND_COLORS.primary, BRAND_COLORS.dark]}
                                title="Active plans"
                                subtitle="Paid subscriptions by plan"
                                height={300}
                                xAxisKey="name"
                                showLegend
                            />
                        </motion.div>
                    </div>
                )}

                {activeView === 'growth' && (
                    <div className="admin-full-width">
                        <motion.div variants={item} className="admin-chart-row">
                            <ChartCard
                                data={analytics.guests}
                                type="bar"
                                dataKeys={['guests']}
                                colors={[BRAND_COLORS.primary]}
                                title="Guest Growth"
                                subtitle="Monthly new guests"
                                height={300}
                            />
                            <ChartCard
                                data={analytics.properties}
                                type="bar"
                                dataKeys={['properties']}
                                colors={['#3B82F6']}
                                title="Property Growth"
                                subtitle="Monthly new properties"
                                height={300}
                            />
                        </motion.div>
                        <motion.div variants={item}>
                            <ChartCard
                                data={analytics.dailyGuests}
                                type="area"
                                dataKeys={['guests']}
                                colors={['#8B5CF6']}
                                title="Daily Guest Connections"
                                subtitle="Last 14 days"
                                height={280}
                            />
                        </motion.div>
                    </div>
                )}

                {activeView === 'registrations' && (
                    <div className="admin-full-width">
                        <motion.div variants={item} className="admin-chart-row">
                            {Object.entries(analytics.funnels || {}).map(([audience, stages]) => (
                                <ChartCard
                                    key={audience}
                                    data={stages}
                                    type="bar"
                                    dataKeys={['value']}
                                    colors={[audience === 'business' ? BRAND_COLORS.dark : BRAND_COLORS.primary]}
                                    title={audience === 'business' ? 'Business funnel' : 'Host funnel'}
                                    subtitle="Last 30 days: click → sign-up → account → paying"
                                    height={300}
                                />
                            ))}
                        </motion.div>
                        <motion.div variants={item} className="admin-chart-row">
                            <ChartCard
                                data={analytics.signupsByType}
                                type="bar"
                                dataKeys={['host', 'business']}
                                colors={[BRAND_COLORS.primary, BRAND_COLORS.dark]}
                                title="Sign-ups by type"
                                subtitle="Hosts and business owners, monthly"
                                height={300}
                                stacked
                                showLegend
                            />
                            <ChartCard
                                data={analytics.referralSources}
                                type="pie"
                                dataKeys={['value']}
                                colors={[BRAND_COLORS.primary, '#3B82F6', '#10B981', '#EF4444', '#8B5CF6', '#EC4899']}
                                title="Referral Sources"
                                subtitle="Where signups come from"
                                height={300}
                                xAxisKey="name"
                                showLegend
                            />
                        </motion.div>
                        <motion.div variants={item}>
                            <ChartCard
                                data={analytics.propertyTypes}
                                type="pie"
                                dataKeys={['value']}
                                colors={['#10B981', '#3B82F6', '#F59E0B', '#EF4444']}
                                title="Property Types"
                                subtitle="Registration breakdown"
                                height={280}
                                xAxisKey="name"
                                showLegend
                            />
                        </motion.div>
                    </div>
                )}
            </motion.div>
        </PageShell>
    );
}
