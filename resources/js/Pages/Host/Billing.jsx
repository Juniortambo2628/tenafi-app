import React, { useEffect, useRef, useState } from 'react';
import { Link, usePage, router } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import PageShell from '@/Layouts/PageShell';
import { CreditCard, Receipt, Smartphone } from 'lucide-react';
import './Billing.css';
import { Rows, TitledCard } from '@/Components/Dashboard/Facts';
import PillButton from '@/Components/Dashboard/PillButton';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { FormField, TextInput } from '@/Components/Forms/FormPrimitives';

const kes = (n) => `KES ${Number(n || 0).toLocaleString('en-KE')}`;

const formatDate = (value) => new Date(value).toLocaleDateString('en-KE', { day: 'numeric', month: 'short', year: 'numeric' });

/**
 * Plan picker + payment. Every price shown comes from the server's quote
 * (PlanPricing); changing the selection reloads just the quote.
 */
export default function Billing({ paystackPublicKey, billingLive, subscription, mpesaTransactions, plans, cycles, volumeDiscounts, extraDevicePrice, currentQuote, quote }) {
    const { auth } = usePage().props;
    const [selection, setSelection] = useState({
        plan: quote.plan,
        units: quote.units,
        extra_devices: quote.extra_devices,
        cycle: quote.cycle,
    });
    const [view, setView] = useState('plan');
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
    const paidThrough = subscription?.ends_at;
    const isActive = paidThrough && new Date(paidThrough) > new Date();
    const discountTiers = Object.entries(volumeDiscounts).sort(([a], [b]) => a - b)
        .map(([units, percent]) => `${percent}% off from ${units} units`).join(', ');

    const views = [
        { id: 'plan', label: 'Plan and payment', icon: <CreditCard size={14} /> },
        { id: 'payments', label: 'Recent payments', icon: <Receipt size={14} />, count: mpesaTransactions.length || undefined },
    ];

    return (
        <PageShell
            headTitle="Billing"
            title="Billing & Subscription"
            subtitle="One price per unit. Everything included. Pay by M-Pesa or card."
            breadcrumbs={[{ label: 'Billing' }]}
            stats={[
                { label: 'Current plan', value: currentQuote ? currentQuote.plan_name : 'No plan yet' },
                currentQuote && { label: currentQuote.cycle_label, value: `${currentQuote.units} unit${currentQuote.units > 1 ? 's' : ''}` },
                paidThrough && { label: isActive ? 'Paid through' : 'Expired', value: formatDate(paidThrough) },
            ].filter(Boolean)}
        >
            <ViewSwitcher label="Billing" views={views} value={view} onChange={setView} />

            {view === 'plan' && (
                <>
                    {auth.eventBilling && auth.account?.type === 'event' && !isActive && (
                        <p className="host-billing-event-note">
                            Running a one-off event instead? Skip the plan and pay per event: <Link href={route('host.events.index')} className="font-semibold underline">set up your event</Link> and request a quote from its page.
                        </p>
                    )}

                    <div className="host-billing-columns">
                        <TitledCard title={isActive ? 'Renew or change plan' : 'Choose your plan'}>
                            <div className="host-billing-plans" role="radiogroup" aria-label="Plan">
                                {plans.map((plan) => (
                                    <Choice key={plan.id} on={selection.plan === plan.id} onClick={() => update('plan', plan.id)}>
                                        <span>{plan.name}</span>
                                        <b>{kes(plan.price)}</b>
                                        <small>per unit / month</small>
                                    </Choice>
                                ))}
                            </div>

                            <div className="host-billing-selection-grid">
                                <FormField label="Units (rentals or locations)" hint={discountTiers}>
                                    <TextInput type="number" min="1" max="1000" value={selection.units} onChange={(e) => update('units', Math.max(1, parseInt(e.target.value, 10) || 1))} />
                                </FormField>
                                <FormField label="Extra devices at the same site" hint={`${kes(extraDevicePrice)} a month each`}>
                                    <TextInput type="number" min="0" max="100" value={selection.extra_devices} onChange={(e) => update('extra_devices', Math.max(0, parseInt(e.target.value, 10) || 0))} />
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

                        <TitledCard title="Due now">
                            <QuoteSummary quote={quote} />
                            <PaymentPanel quote={quote} selection={selection} user={auth.user} paystackPublicKey={paystackPublicKey} billingLive={billingLive} />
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
        </PageShell>
    );
}

/** One of a few to choose from (a plan, how often to pay). */
function Choice({ on, onClick, children }) {
    return <button type="button" role="radio" aria-checked={on} onClick={onClick} className={`host-billing-choice ${on ? 'is-selected' : ''}`}>{children}</button>;
}

function QuoteSummary({ quote }) {
    const units = `${quote.units} unit${quote.units > 1 ? 's' : ''}`;

    return (
        <dl className="host-billing-summary">
            <div><dt>{quote.plan_name} × {units}</dt><dd>{kes(quote.unit_price * quote.units)}/mo</dd></div>
            {quote.volume_discount > 0 && <div><dt>Multi-unit discount</dt><dd>−{quote.volume_discount}%</dd></div>}
            {quote.extra_devices > 0 && <div><dt>Extra devices × {quote.extra_devices}</dt><dd>{kes(quote.extra_devices_total)}/mo</dd></div>}
            <div><dt>Monthly</dt><dd>{kes(quote.monthly_total)}</dd></div>
            {quote.cycle_discount > 0 && <div><dt>{quote.cycle_label} discount</dt><dd>−{quote.cycle_discount}%</dd></div>}
            {quote.free_months > 0 && <div><dt>Months free</dt><dd>{quote.free_months}</dd></div>}
            <div className="host-billing-summary-total">
                <dt>Due now for {quote.months} month{quote.months > 1 ? 's' : ''}</dt>
                <dd>{kes(quote.total)}</dd>
            </div>
        </dl>
    );
}

function PaymentPanel({ quote, selection, user, paystackPublicKey, billingLive }) {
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

    return (
        <div className="host-billing-pay">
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

            {!billingLive && (
                <PillButton variant="ghost" processing={processing} onClick={() => post(route('host.billing.simulate'), {})} className="mt-3 w-full">
                    Simulate a payment (billing is off)
                </PillButton>
            )}
        </div>
    );
}
