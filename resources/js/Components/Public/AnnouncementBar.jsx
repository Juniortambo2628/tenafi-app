import React from 'react';
import { getText, isTruthy } from '@/lib/cms';
import { usePublic } from './PublicContext';
import './AnnouncementBar.css';

/**
 * The thin bar above the header (Site-wide → Announcement bar). Shown on the
 * pages listed in "pages" (all when empty).
 */
export default function AnnouncementBar() {
    const { site, page } = usePublic();
    const bar = site.announcement;
    if (!bar || !isTruthy(getText(bar, 'enabled', '0'))) return null;

    const pages = getText(bar, 'pages').split(',').map(p => p.trim()).filter(Boolean);
    if (pages.length && !pages.includes(page?.slug)) return null;

    const text = getText(bar, 'text');
    const label = getText(bar, 'link_label');
    if (!text) return null;

    return (
        <div className="announcement-bar" role="region" aria-label="Announcement">
            <p>{text}</p>
            {label && <a href={getText(bar, 'link_href', '#')}>{label} →</a>}
        </div>
    );
}
