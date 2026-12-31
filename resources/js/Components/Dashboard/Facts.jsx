import React from 'react';
import { Link } from '@inertiajs/react';
import { CardTitle } from '@okjt/dashboard';
import GlassCard from './GlassCard';
import { useTerms } from './Terms';
import './Facts.css';

/** A card with a heading, a line of explanation and something at its right (a link, a button). */
export function TitledCard({ title, text, end, children, className = '' }) {
    const t = useTerms();

    return (
        <GlassCard className={className}>
            <div className="card-head">
                <div>
                    <CardTitle className="card-head__title">{t(title)}</CardTitle>
                    {text && <p className="card-head__text">{t(text)}</p>}
                </div>
                {end}
            </div>
            {children}
        </GlassCard>
    );
}

/** What is known about one thing: items = [[label, value], …], two beside each other where they fit. */
export default function Facts({ items }) {
    const t = useTerms();

    return (
        <dl className="facts">
            {items.filter(Boolean).map(([label, value]) => (
                <div key={label} className="facts__item">
                    <dt>{t(label)}</dt>
                    <dd>{value === null || value === undefined || value === '' ? '—' : value}</dd>
                </div>
            ))}
        </dl>
    );
}

/** A short list: rows = [{ id, title, sub, end, href }], or the `empty` line. */
export function Rows({ rows, empty }) {
    if (!rows.length) return <p className="rows__empty">{empty}</p>;

    return (
        <ul className="rows">
            {rows.map(({ id, title, sub, end, href }) => {
                const body = (
                    <>
                        <span className="rows__text"><b>{title}</b>{sub && <small>{sub}</small>}</span>
                        {end !== undefined && <span className="rows__end">{end}</span>}
                    </>
                );
                return <li key={id}>{href ? <Link href={href} className="rows__row rows__row--link">{body}</Link> : <div className="rows__row">{body}</div>}</li>;
            })}
        </ul>
    );
}
