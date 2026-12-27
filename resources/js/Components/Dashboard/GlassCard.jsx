import React from 'react';
import './GlassCard.css';

const PADDING = { 'p-4': 'glass-card--p4', 'p-5': 'glass-card--p5', 'p-6': 'glass-card--p5', 'p-8': 'glass-card--p5', 'p-0': 'glass-card--p0' };

/** A dashboard card: the kit's glass (bg-surface), an edge and no shadow. */
export default function GlassCard({ children, className = '', padding = 'p-6' }) {
    return (
        <div className={`glass-card bg-surface ${PADDING[padding.split(' ')[0]] ?? PADDING['p-6']} ${className}`}>
            {children}
        </div>
    );
}
