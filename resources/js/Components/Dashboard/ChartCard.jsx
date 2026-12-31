import React, { Suspense, lazy } from 'react';
import { CardTitle } from '@okjt/dashboard';
import { T, useTerms } from './Terms';
import './ChartCard.css';

const LazyChart = lazy(() => import('./ChartInner'));

function ChartFallback() {
    return (
        <div className="chart-card__skeleton">
            <div className="chart-card__skeleton-bar" />
            <div className="chart-card__skeleton-area" />
        </div>
    );
}

export default function ChartCard({
    data = [],
    type = 'area',
    dataKeys = ['value'],
    colors = ['#10B981'],
    title,
    subtitle,
    gradientId,
    className = '',
    height = 280,
    xAxisKey = 'name',
    stacked = false,
    showLegend = false,
    showGrid = true,
    showDots = false,
    formatTooltip,
}) {
    const t = useTerms();

    return (
        <div className={`chart-card bg-surface ${className}`}>
            {(title || subtitle) && (
                <div className="chart-card__header">
                    {title && <CardTitle className="chart-card__title">{t(title)}</CardTitle>}
                    {subtitle && <p className="chart-card__subtitle"><T>{subtitle}</T></p>}
                </div>
            )}
            <div className="chart-card__body" style={height === 'fill' ? undefined : { height, minHeight: height }}>
                <Suspense fallback={<ChartFallback />}>
                    {data.length > 0 ? (
                        <LazyChart
                            data={data}
                            type={type}
                            dataKeys={dataKeys}
                            colors={colors}
                            gradientId={gradientId || `grad-${title?.replace(/\s/g, '-') || 'default'}`}
                            xAxisKey={xAxisKey}
                            stacked={stacked}
                            showLegend={showLegend}
                            showGrid={showGrid}
                            showDots={showDots}
                            formatTooltip={formatTooltip}
                        />
                    ) : (
                        <div className="chart-card__empty">No data available</div>
                    )}
                </Suspense>
            </div>
        </div>
    );
}
