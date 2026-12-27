import React from 'react';
import { BarChart3, Settings, ShieldCheck } from 'lucide-react';
import { DetailDialog } from '@okjt/site';

const TYPES = [
    {
        id: 'essential',
        icon: ShieldCheck,
        label: 'Essential Cookies',
        text: 'Necessary for the platform to function. These include session management, CSRF protection, and authentication tokens.',
        cookies: ['XSRF-TOKEN', 'tena_session'],
    },
    {
        id: 'analytics',
        icon: BarChart3,
        label: 'Analytics Cookies',
        text: 'Help us understand how users interact with the platform so we can improve the experience.',
        cookies: ['_ga', '_gid'],
    },
    {
        id: 'preferences',
        icon: Settings,
        label: 'Preference Cookies',
        text: 'Used to remember your settings, such as theme preferences or dashboard sidebar state.',
        cookies: ['sidebar_state', 'theme_preference'],
    },
];

/** What each cookie is for, a kind at a time (the kit's two-sided dialog). */
export default function CookieDetailsModal({ isOpen, onClose }) {
    return (
        <DetailDialog
            open={isOpen}
            onClose={onClose}
            eyebrow="Cookie usage"
            title="Cookie Directory"
            items={TYPES.map(({ id, icon, label, text, cookies }) => ({
                id,
                icon,
                label,
                title: label,
                content: (
                    <>
                        <p>{text}</p>
                        <ul className="mt-4 flex flex-wrap gap-2">
                            {cookies.map((name) => (
                                <li key={name} className="rounded-full border border-line-strong px-3 py-1 font-mono text-xs text-ink">{name}</li>
                            ))}
                        </ul>
                        <p className="mt-6 text-sm text-soft">You can manage these cookies in your browser settings at any time.</p>
                    </>
                ),
            }))}
        />
    );
}
