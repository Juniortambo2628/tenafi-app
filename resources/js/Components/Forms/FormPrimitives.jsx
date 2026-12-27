import React, { Children, cloneElement, isValidElement, useId, useRef } from 'react';
import { router } from '@inertiajs/react';
import InputError from '@/Components/InputError';
import { Save, X } from 'lucide-react';
import PillButton from '@/Components/Dashboard/PillButton';
import { textOf, useOneForm, useOnPageBar } from '@/Components/Dashboard/PageBar';
import './FormPrimitives.css';

export function FormField({ label, error, children, hint, required }) {
    // The label belongs to its field: pressing it, or a screen reader, finds the input.
    const made = useId();
    const only = isValidElement(children) && children.type !== 'div' ? children : null;
    const id = only?.props.id ?? made;

    return (
        <div className="form-field">
            {label && (
                <label className="form-field__label" htmlFor={only ? id : undefined}>
                    {label}
                    {required && <span className="form-field__label-required">*</span>}
                </label>
            )}
            {only ? cloneElement(only, { id }) : children}
            {hint && !error && <p className="form-field__hint">{hint}</p>}
            <InputError className="mt-2" message={error} />
        </div>
    );
}

export function TextInput({ id, value, onChange, type = 'text', required, autoComplete, placeholder, className = '' }) {
    return (
        <input
            id={id}
            type={type}
            value={value}
            onChange={onChange}
            required={required}
            autoComplete={autoComplete}
            placeholder={placeholder}
            className={`form-input ${className}`}
        />
    );
}

export function TextArea({ id, value, onChange, required, placeholder, rows = 4, className = '' }) {
    return (
        <textarea
            id={id}
            value={value}
            onChange={onChange}
            required={required}
            placeholder={placeholder}
            rows={rows}
            className={`form-textarea ${className}`}
        />
    );
}

export function Select({ id, value, onChange, required, children, className = '', ...rest }) {
    return (
        <select
            {...rest}
            id={id}
            value={value}
            onChange={onChange}
            required={required}
            className={`form-select ${className}`}
        >
            {children}
        </select>
    );
}

/** A setting that is on or off, with what it does under its name. */
export function SwitchField({ label, description, checked, onChange }) {
    return (
        <label className="form-toggle">
            <span className="form-toggle__label">
                <span className="form-toggle__title">{label}</span>
                {description && <span className="form-toggle__description">{description}</span>}
            </span>
            <input type="checkbox" role="switch" className="form-toggle__input" checked={!!checked} onChange={onChange} />
            <span className="form-toggle__switch" aria-hidden="true" />
        </label>
    );
}

export function CheckboxField({ label, checked, onChange }) {
    // A real (visually hidden) checkbox inside the label: clicking the label's
    // text ticks it, and it can be reached with Tab and ticked with Space.
    return (
        <label className="form-checkbox">
            <input
                type="checkbox"
                className="form-checkbox__input"
                checked={!!checked}
                onChange={onChange}
            />
            <span
                aria-hidden="true"
                className={`form-checkbox__box ${checked ? 'form-checkbox__box--checked' : 'form-checkbox__box--unchecked'}`}
            >
                {checked && (
                    <svg className="form-checkbox__icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth="4" d="M5 13l4 4L19 7" />
                    </svg>
                )}
            </span>
            <span className="form-checkbox__label">{label}</span>
        </label>
    );
}

/**
 * A form's buttons. On a page with one form they are on the floating bar,
 * where every page's actions are; in a dialog, or on a page with several
 * forms, they stay at the form's end.
 */
export function FormActions({ children }) {
    const place = useRef(null);
    const items = Children.toArray(children);
    const isButton = (item) => isValidElement(item) && item.type === PillButton;
    const buttons = items.filter(isButton);
    const actions = buttons.map(({ props }, index) => ({
        id: `form-${index}`,
        label: textOf(props.children),
        // On a phone the bar shows icons only, so every button has one.
        icon: props.icon ?? (props.variant === 'ghost' ? <X size={16} /> : <Save size={16} />),
        variant: props.variant === 'danger' ? 'danger' : (props.variant ?? 'primary') === 'primary' ? 'secondary' : 'primary',
        disabled: props.disabled || props.processing,
        onClick: props.onClick
            ?? (props.href ? () => router.visit(props.href) : () => place.current?.closest('form')?.requestSubmit()),
    }));
    const onPage = useOnPageBar('form', { actions }, JSON.stringify(actions.map((a) => [a.label, !!a.disabled])));
    const oneForm = useOneForm();
    const onBar = onPage && oneForm;
    const shown = onBar ? items.filter((item) => !isButton(item)) : items;

    return (
        <div ref={place} className={`form-actions ${shown.length ? '' : 'form-actions--bar'}`}>
            {shown}
        </div>
    );
}

export function FormSuccess({ show, message = 'Saved successfully.' }) {
    return (
        <span className={`form-success ${show ? 'form-success--visible' : ''}`}>
            {message}
        </span>
    );
}
