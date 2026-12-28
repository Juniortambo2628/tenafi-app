import React, { useEffect, useRef, useState } from 'react';
import { Link, usePage, router } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import PageShell from '@/Layouts/PageShell';
import { CircleOff, CreditCard, Gauge, Receipt, RotateCcw, Smartphone } from 'lucide-react';
import './Billing.css';
import Facts, { Rows, TitledCard } from '@/Components/Dashboard/Facts';
import PillButton from '@/Components/Dashboard/PillButton';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import InputError from '@/Components/InputError';
import { useConfirm } from '@/hooks/useConfirm';
import { FormField, TextInput } from '@/Components/Forms/FormPrimitives';

const kes = (n) => `KES ${Number(n || 0).toLocaleString('en-KE')}`;

const formatDate = (value) => new Date(value).toLocaleDateString('en-KE', { day: 'numeric', month: 'short', year: 'numeric' });

// What the date beside the plan is.
const ENDS = { paid: 'Paid until', grace: 'Works until', free_months: 'Free until' };

/** Where the account stands, in a sentence. */
function standing({ state, cancelled, ends_at, grace_ends, free_months, next }) {
    if (cancelled && ends_at && state !== 'free') return `You’ve cancelled. Everything works until ${formatDate(grace_ends ?? next?.until ?? ends_at)}, then you move to Free.`;

    return {
        waiting: `Your ${free_months} free months start on the day your TenaFi device is installed.`,
        free_months: `Your free months run until ${ends_at && formatDate(ends_at)}. Choose a plan any time before then: it starts when they end.`,
        paid: ends_at ? `Paid until ${formatDate(ends_at)}. We’ll remind you a week before and the day before.` : 'Set up for you by TenaFi.',
        grace: `Your plan ended on ${ends_at && formatDate(ends_at)}. Everything works until ${grace_ends && formatDate(grace_ends)}, then you move to Free.`,
        free: 'Your WiFi page, your guest list and your dashboard. Choose a plan to send campaigns and review requests.',
    }[state];
}

/**
 * Plan picker + payment. Every price shown comes from the server's quote
 * (PlanPricing); changing the selection reloads just the quote.
 */
export default function Billing({ paystackPublicKey, billingLive, account, mpesaTransactions, plans, cycles, volumeDiscounts, quote }) {
    const { auth } = usePage().props;
    const [selection, setSelection] = useState({
        plan: quote.plan,
        units: quote.units,
        cycle: quote.cycle,
    });
    const [view, setView] = useState(billingLive ? 'now' : 'plan');
    const firstRender = useRef(true);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const timer = setTimeout(() => {
            router.reload({ only: ['quote'], data: selection, preserveState: true, preserveScroll: true, replace: true });
        }, 250);
        return () => clearTimeout(timer);
    }, [selection]);

    const update = (key, value) => setSelection((s) => ({ ...s, [key]: value }));
    const { confirm, ConfirmDialogEl } = useConfirm();
    const until = account.next?.until ?? account.ends_at;
    const isActive = ['paid', 'grace', 'free_months'].includes(account.state);

    const cancel = async () => {
        const ok = await confirm({
            title: 'Cancel your plan?',
            message: account.state === 'grace'
                ? 'You move to Free now. Your WiFi page and guest list stay. Campaigns, review requests and extras stop.'
                : `Everything works until ${until ? formatDate(until) : 'your plan ends'}. Then you move to Free: your WiFi page and guest list stay, and campaigns, review requests and extras stop. Time already paid for isn’t refunded.`,
            confirmLabel: 'End My Plan',
            variant: 'danger',
        });
        if (ok) router.post(route('host.billing.cancel'), {}, { preserveScroll: true });
    };
    const discountTiers = Object.entries(volumeDiscounts).sort(([a], [b]) => a - b)
        .map(([units, percent]) => `${percent}% off from ${units} units`).join(', ');

    const views = [
        { id: 'now', label: 'Your plan', icon: <Gauge size={14} /> },
        { id: 'plan', label: isActive ? 'Renew or change' : 'Choose a plan', icon: <CreditCard size={14} /> },
        { id: 'payments', label: 'Recent payments', icon: <Receipt size={14} />, count: mpesaTransactions.length || undefined },
    ];

    return (
        <PageShell
            headTitle="Billing"
            title="Billing & Subscription"
            subtitle="One price per unit, per month. Pay by M-Pesa or card."
            breadcrumbs={[{ label: 'Billing' }]}
            stats={billingLive ? [
                { label: 'Current plan', value: account.plan },
                account.ends_at && account.state !== 'free' && { label: ENDS[account.state], value: formatDate(account.grace_ends ?? account.ends_at) },
            ].filter(Boolean) : []}
            actions={[
                isActive && !account.cancelled && { label: 'Cancel plan', variant: 'danger', icon: <CircleOff size={16} />, onClick: cancel },
                isActive && account.cancelled && { label: 'Keep plan', variant: 'primary', icon: <RotateCcw size={16} />, onClick: () => router.post(route('host.billing.keep'), {}, { preserveScroll: true }) },
            ].filter(Boolean)}
        >
            <ViewSwitcher label="Billing" views={billingLive ? views : views.filter((v) => v.id !== 'now')} value={view} onChange={setView} />

            {view === 'now' && (
                <TitledCard title={`You’re on ${account.plan}`} text={standing(account)}>
                    <Facts items={[
                        ['WhatsApp and SMS messages this month', account.messages.limit === 0 ? 'Not on this plan' : account.messages.limit === null ? `${account.messages.sent.toLocaleString()} sent, no limit` : `${account.messages.sent.toLocaleString()} of ${account.messages.limit.toLocaleString()}`],
                        ['Units', account.paid_units ? `${account.places} in use, ${account.paid_units} paid for` : account.places],
                        account.next && ['After your free months', `${account.next.plan}, paid until ${formatDate(account.next.until)}`],
                    ]} />
                </TitledCard>
            )}

            {view === 'plan' && (
                <>
                    {auth.eventBilling && auth.account?.type === 'event' && account.state !== 'paid' && (
                        <p className="host-billing-event-note">
                            Running a one-off event instead? Skip the plan and pay per event: <Link href={route('host.events.index')} className="font-semibold underline">set up your event</Link> and request a quote from its page.
                        </p>
                    )}

                    <div className="host-billing-columns">
                        <TitledCard title={isActive ? 'Renew or change plan' : 'Choose your plan'} text="Nothing is charged by itself: you pay when you choose to.">
                            <div className="host-billing-plans" role="radiogroup" aria-label="Plan">
                                {plans.map((plan) => (
                                    <Choice key={plan.id} on={selection.plan === plan.id} onClick={() => update('plan', plan.id)}>
                                        <span>{plan.name}</span>
                                        <b>{kes(plan.price)}</b>
                                        <small>per unit / month</small>
                                        <small>{plan.messages} {plan.channels.includes('whatsapp') ? 'WhatsApp or SMS' : 'SMS'} messages a month per unit</small>
                                    </Choice>
                                ))}
                            </div>

                            <div className="host-billing-selection-grid">
                                <FormField label="Units (rentals or locations)" hint={account.places > 1 ? `You have ${account.places}. ${discountTiers}` : discountTiers}>
                                    <TextInput type="number" min={account.places} max="1000" value={selection.units} onChange={(e) => update('units', parseInt(e.target.value, 10) || 1)} />
                                </FormField>
                            </div>

                            <div className="host-billing-plans" role="radiogroup" aria-label="How often you pay">
                                {cycles.map((cycle) => (
                                    <Choice key={cycle.id} on={selection.cycle === cycle.id} onClick={() => update('cycle', cycle.id)}>
                                        <span>{cycle.label}</span>
                                        <small>
                                            {[cycle.discount > 0 && `${cycle.discount}% off`, cycle.free_months > 0 && `${cycle.free_months} months free`].filter(Boolean).join(' · ') || 'Standard price'}
                                        </small>
                                    </Choice>
                                ))}
                            </div>
                        </TitledCard>

                        <TitledCard title={billingLive ? 'Due now' : 'What it will cost'}>
                            <QuoteSummary quote={quote} live={billingLive} />
                            <PaymentPanel quote={quote} selection={selection} user={auth.user} paystackPublicKey={paystackPublicKey} billingLive={billingLive} waiting={account.state === 'waiting'} freeMonths={account.free_months} />
                        </TitledCard>
                    </div>
                </>
            )}

            {view === 'payments' && (
                <TitledCard title="Recent payments">
                    <Rows
                        empty="No payments yet"
                        rows={mpesaTransactions.map((tx) => ({
                            id: tx.id,
                            title: kes(tx.Amount),
                            sub: `${formatDate(tx.created_at)}${tx.meta ? (tx.meta.type === 'event' ? ` · Event: ${tx.meta.event_name}` : ` · ${tx.meta.plan_name}, ${tx.meta.months} mo`) : ''}`,
                            end: <StatusBadge status={tx.Status} />,
                        }))}
                    />
                </TitledCard>
            )}
            {ConfirmDialogEl}
        </PageShell>
    );
}

/** One of a few to choose from (a plan, how often to pay). */
function Choice({ on, onClick, children }) {
    return <button type="button" role="radio" aria-checked={on} onClick={onClick} className={`host-billing-choice ${on ? 'is-selected' : ''}`}>{children}</button>;
}

function QuoteSummary({ quote, live }) {
    const units = `${quote.units} unit${quote.units > 1 ? 's' : ''}`;

    return (
        <dl className="host-billing-summary">
            <div><dt>{quote.plan_name} × {units}</dt><dd>{kes(quote.unit_price * quote.units)}/mo</dd></div>
            {quote.volume_discount > 0 && <div><dt>Multi-unit discount</dt><dd>−{quote.volume_discount}%</dd></div>}
            <div><dt>Monthly</dt><dd>{kes(quote.monthly_total)}</dd></div>
            {quote.cycle_discount > 0 && <div><dt>{quote.cycle_label} discount</dt><dd>−{quote.cycle_discount}%</dd></div>}
            {quote.free_months > 0 && <div><dt>Months free</dt><dd>{quote.free_months}</dd></div>}
            <div className="host-billing-summary-total">
                <dt>For {quote.months} month{quote.months > 1 ? 's' : ''}</dt>
                <dd>{kes(quote.total)}</dd>
            </div>
            {live && <div><dt>If you pay today</dt><dd>{formatDate(quote.starts_at)} to {formatDate(quote.ends_at)}</dd></div>}
        </dl>
    );
}

function PaymentPanel({ quote, selection, user, paystackPublicKey, billingLive, waiting, freeMonths }) {
    const [method, setMethod] = useState('mpesa');
    const [phone, setPhone] = useState(user.phone_number || '');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState({});
    const cardAvailable = !!paystackPublicKey;

    const post = (url, data, onSuccess) => {
        setProcessing(true);
        router.post(url, { ...selection, ...data }, {
            preserveScroll: true,
            onError: setErrors,
            onSuccess: () => { setErrors({}); onSuccess?.(); },
            onFinish: () => setProcessing(false),
        });
    };

    const payCard = () => {
        if (!window.PaystackPop) {
            notify.error('Card payments are still loading. Please try again.');
            return;
        }
        setProcessing(true);
        window.PaystackPop.setup({
            key: paystackPublicKey,
            email: user.email,
            amount: quote.total * 100,
            currency: quote.currency,
            ref: `TENAFI_${Date.now()}_${Math.random().toString(36).slice(2, 11)}`,
            metadata: { user_id: user.id, plan: quote.plan, units: quote.units, cycle: quote.cycle },
            callback: (response) => post(route('host.billing.paystack'), { reference: response.reference }),
            onClose: () => setProcessing(false),
        }).openIframe();
    };

    if (!billingLive) {
        return (
            <div className="host-billing-pay">
                <p className="text-sm text-soft">Billing isn’t on yet, so there’s nothing to pay.</p>
                {user.role === 'admin' && (
                    <PillButton variant="ghost" processing={processing} onClick={() => post(route('host.billing.simulate'), {})} className="mt-3 w-full">
                        Try a practice payment
                    </PillButton>
                )}
            </div>
        );
    }

    if (waiting) {
        return (
            <div className="host-billing-pay">
                <p className="text-sm text-soft">Your {freeMonths} free months start on the day your TenaFi device is installed, so there’s nothing to pay yet.</p>
            </div>
        );
    }

    return (
        <div className="host-billing-pay">
            <InputError message={errors.units} className="mb-4" />
            {cardAvailable && (
                <div className="host-billing-plans" role="radiogroup" aria-label="Payment method">
                    <Choice on={method === 'mpesa'} onClick={() => setMethod('mpesa')}><span>M-Pesa</span></Choice>
                    <Choice on={method === 'card'} onClick={() => setMethod('card')}><span>Card</span></Choice>
                </div>
            )}

            {method === 'mpesa' ? (
                <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); post(route('host.billing.mpesa'), { phone_number: phone }); }}>
                    <FormField label="M-Pesa number" error={errors.phone_number} hint="You'll get an M-Pesa prompt on your phone">
                        <TextInput id="mpesa-phone" type="tel" value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="0712 345 678" />
                    </FormField>
                    <PillButton processing={processing} icon={<Smartphone size={16} />} className="w-full">Pay {kes(quote.total)}</PillButton>
                </form>
            ) : (
                <div className="space-y-4">
                    <p className="text-sm text-soft">Pay securely by debit or credit card. Secured by Paystack.</p>
                    <PillButton processing={processing} onClick={payCard} icon={<CreditCard size={16} />} className="w-full">Pay {kes(quote.total)}</PillButton>
                </div>
            )}
        </div>
    );
}
