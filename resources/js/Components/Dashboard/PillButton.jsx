import React from 'react';
import { Link } from '@inertiajs/react';
import { Button } from '@okjt/ui';

// The kit's two buttons: filled (the main one) and outlined (the rest).
const VARIANTS = { primary: 'secondary', secondary: 'secondary', ghost: 'primary', white: 'primary', danger: 'danger' };

/** A dashboard button. With href it is a link (prefetched on hover). */
export default function PillButton({
    children,
    onClick,
    href,
    variant = 'primary',
    className = '',
    disabled = false,
    processing = false,
    // Without a click handler a pill button can only be a form submit, so
    // default to that; an explicit `type` still wins.
    type = onClick ? 'button' : 'submit',
    // The id of the form it sends, when it sits outside that form (a dialog's footer).
    form = undefined,
    icon = null,
    // A page outside the dashboard, opened in a new tab.
    external = false,
}) {
    const own = { variant: VARIANTS[variant], className, onClick };
    const content = <>{icon}{children}</>;

    if (external) return <Button as="a" href={href} target="_blank" rel="noopener noreferrer" {...own}>{content}</Button>;
    return href
        ? <Button as={Link} href={href} prefetch {...own}>{content}</Button>
        : <Button type={type} form={form} disabled={disabled || processing} aria-busy={processing || undefined} {...own}>{content}</Button>;
}
