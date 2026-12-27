import React from 'react';
import {
    AreaChart, Area,
    BarChart, Bar,
    LineChart, Line,
    PieChart, Pie, Cell,
    XAxis, YAxis, CartesianGrid, Tooltip, Legend,
} from 'recharts';
import ResponsiveContainer from './MeasuredChart';
import { sentence } from '@/lib/words';
import { BRAND_COLORS } from '@/constants';

const DEFAULT_COLORS = ['#10B981', BRAND_COLORS.primary, '#3B82F6', '#EF4444', '#8B5CF6', '#EC4899'];

// currentColor is the card's quiet text (ChartCard.css), so charts read in light and dark.
const TICK = { fontSize: 12, fill: 'currentColor' };

// Series in the brand's near-black vanish on a dark card, so they use the page's text colour.
const onCard = (color) => (color === BRAND_COLORS.dark ? 'var(--color-ink)' : color);

const compact = new Intl.NumberFormat('en-KE', { notation: 'compact', maximumFractionDigits: 1 });
const short = (value) => (typeof value === 'number' ? compact.format(value) : value);

function CustomTooltip({ active, payload, label, formatTooltip }) {
    if (!active || !payload?.length) return null;

    if (formatTooltip) {
        return formatTooltip({ active, payload, label });
    }

    return (
        <div className="chart-tooltip">
            <p className="chart-tooltip__label">{label}</p>
            {payload.map((entry, i) => (
                <div key={i} className="chart-tooltip__item">
                    <span className="chart-tooltip__dot" style={{ background: entry.color }} />
                    <span className="chart-tooltip__name">{sentence(entry.name)}</span>
                    <span className="chart-tooltip__value">{typeof entry.value === 'number' ? entry.value.toLocaleString() : entry.value}</span>
                </div>
            ))}
        </div>
    );
}

export default function ChartInner({
    data,
    type,
    dataKeys,
    colors,
    gradientId,
    xAxisKey,
    stacked,
    showLegend,
    showGrid,
    showDots,
    formatTooltip,
}) {
    const colorPalette = (colors.length > 0 ? colors : DEFAULT_COLORS).map(onCard);

    const commonProps = {
        data,
        margin: { top: 5, right: 10, left: 0, bottom: 0 },
    };

    const axisProps = {
        xAxis: <XAxis dataKey={xAxisKey} axisLine={false} tickLine={false} tick={TICK} />,
        yAxis: <YAxis axisLine={false} tickLine={false} tick={TICK} width={44} allowDecimals={false} tickFormatter={short} />,
        grid: showGrid ? <CartesianGrid strokeDasharray="3 3" stroke="currentColor" strokeOpacity={0.15} vertical={false} /> : null,
        tooltip: <Tooltip content={<CustomTooltip formatTooltip={formatTooltip} />} />,
        legend: showLegend ? <Legend wrapperStyle={{ fontSize: 12 }} formatter={(name) => <span className="text-body">{sentence(name)}</span>} /> : null,
    };

    if (type === 'bar') {
        return (
            <ResponsiveContainer width="100%" height="100%">
                <BarChart {...commonProps}>
                    {axisProps.grid}
                    {axisProps.xAxis}
                    {axisProps.yAxis}
                    {axisProps.tooltip}
                    {axisProps.legend}
                    {dataKeys.map((key, i) => (
                        <Bar
                            key={key}
                            dataKey={key}
                            fill={colorPalette[i % colorPalette.length]}
                            radius={[4, 4, 0, 0]}
                            stackId={stacked ? 'stack' : undefined}
                        />
                    ))}
                </BarChart>
            </ResponsiveContainer>
        );
    }

    if (type === 'line') {
        return (
            <ResponsiveContainer width="100%" height="100%">
                <LineChart {...commonProps}>
                    {axisProps.grid}
                    {axisProps.xAxis}
                    {axisProps.yAxis}
                    {axisProps.tooltip}
                    {axisProps.legend}
                    {dataKeys.map((key, i) => (
                        <Line
                            key={key}
                            type="monotone"
                            dataKey={key}
                            stroke={colorPalette[i % colorPalette.length]}
                            strokeWidth={2}
                            dot={showDots ? { r: 3, fill: colorPalette[i % colorPalette.length] } : false}
                            activeDot={showDots ? { r: 5 } : undefined}
                        />
                    ))}
                </LineChart>
            </ResponsiveContainer>
        );
    }

    if (type === 'pie') {
        return (
            <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                    <Pie
                        data={data}
                        cx="50%"
                        cy="50%"
                        innerRadius={50}
                        outerRadius={80}
                        paddingAngle={3}
                        dataKey={dataKeys[0]}
                        nameKey={xAxisKey}
                    >
                        {data.map((entry, i) => (
                            <Cell key={i} fill={colorPalette[i % colorPalette.length]} />
                        ))}
                    </Pie>
                    {axisProps.tooltip}
                    {axisProps.legend}
                </PieChart>
            </ResponsiveContainer>
        );
    }

    // Default: area chart
    return (
        <ResponsiveContainer width="100%" height="100%">
            <AreaChart {...commonProps}>
                <defs>
                    {dataKeys.map((key, i) => (
                        <linearGradient key={key} id={`${gradientId}-${key}`} x1="0" y1="0" x2="0" y2="1">
                            <stop offset="5%" stopColor={colorPalette[i % colorPalette.length]} stopOpacity={0.3} />
                            <stop offset="95%" stopColor={colorPalette[i % colorPalette.length]} stopOpacity={0} />
                        </linearGradient>
                    ))}
                </defs>
                {axisProps.grid}
                {axisProps.xAxis}
                {axisProps.yAxis}
                {axisProps.tooltip}
                {axisProps.legend}
                {dataKeys.map((key, i) => (
                    <Area
                        key={key}
                        type="monotone"
                        dataKey={key}
                        stroke={colorPalette[i % colorPalette.length]}
                        fill={`url(#${gradientId}-${key})`}
                        strokeWidth={2}
                        stackId={stacked ? 'stack' : undefined}
                    />
                ))}
            </AreaChart>
        </ResponsiveContainer>
    );
}
