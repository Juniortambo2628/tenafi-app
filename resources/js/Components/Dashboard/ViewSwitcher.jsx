import React from 'react';
import { labelCase } from '@okjt/ui';
import { usePageBar, useOnPageBar } from './PageBar';
import { useTerms } from './Terms';
import './ViewSwitcher.css';

/**
 * A page's parts: views = [{ id, label, icon, count?, badge? }]. On a page they are
 * the side panel (chips on a phone); inside a dialog, a row of tabs.
 */
export default function ViewSwitcher({ views, value, onChange, label = 'Sections' }) {
    const t = useTerms();
    const onPage = usePageBar();
    useOnPageBar(
        'panel',
        { title: label, items: views, activeId: value, onChange },
        JSON.stringify([label, value, views.map((v) => [v.id, v.label, v.count, v.badge])]),
    );
    if (onPage) return null;

    return (
        <div className="view-switcher" role="tablist" aria-label={label}>
            {views.map((view) => (
                <button
                    key={view.id}
                    type="button"
                    role="tab"
                    aria-selected={value === view.id}
                    onClick={() => onChange(view.id)}
                    className={`view-switcher__tab ${value === view.id ? 'view-switcher__tab--active' : ''}`}
                >
                    {view.icon}
                    {labelCase(t(view.label))}
                </button>
            ))}
        </div>
    );
}
