import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Banknote, HandCoins, KeyRound, Link2, ShoppingBag } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import CopyValue from '@/Components/Dashboard/CopyValue';
import DataTable, { Stack } from '@/Components/Dashboard/DataTable';
import PillButton from '@/Components/Dashboard/PillButton';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { FormField, TextInput, Select, SwitchField, FormActions } from '@/Components/Forms/FormPrimitives';
import { notify } from '@/Components/Toast';
import { useConfirm } from '@/hooks/useConfirm';
import { useParts } from '@/hooks/useParts';

const kes = (n) => `KES ${Number(n || 0).toLocaleString('en-KE')}`;

const PARTS = {
    paybill: ['env', 'account_type', 'shortcode', 'consumer_key', 'consumer_secret', 'passkey'],
    extras: ['extras_enabled', 'extras_fee_percent'],
};

/**
 * TenaFi's M-Pesa paybill: used for host subscriptions and guest extras.
 * Secrets are write-only (blank keeps the stored value).
 */
export default function Mpesa({ settings, configured, isPlaceholder, callbacks, payouts = [] }) {
    const { confirm, ConfirmDialogEl } = useConfirm();
    const { data, setData, post, processing, errors } = useForm({
        env: settings.env || 'sandbox',
        account_type: settings.account_type || 'paybill',
        shortcode: settings.shortcode || '',
        consumer_key: settings.consumer_key || '',
        consumer_secret: '',
        passkey: '',
        extras_enabled: settings.extras_enabled ?? true,
        extras_fee_percent: settings.extras_fee_percent ?? 0,
    });
    const { part, setPart, wrong } = useParts(PARTS, errors);

    const save = () => post(route('admin.mpesa.update'), {
        preserveScroll: true,
        onSuccess: () => notify.success('M-Pesa settings saved.'),
        onError: () => notify.error('Could not save settings. Check the fields.'),
    });

    const settle = async (payout) => {
        const ok = await confirm({
            title: 'Mark as Paid Out',
            message: `Mark ${kes(payout.owed)} to ${payout.host} as paid out?`,
            confirmLabel: 'Mark Paid',
            variant: 'warning',
        });
        if (!ok) return;
        router.post(route('admin.mpesa.settle', payout.host_id), {}, { preserveScroll: true });
    };

    const live = settings.env === 'production';
    const status = configured
        ? { label: live ? 'Live' : 'Sandbox', tone: live ? 'success' : 'warning', text: `Payments go to ${settings.account_type} ${settings.shortcode}${live ? '' : ' on the sandbox, so no real money moves'}.` }
        : { label: 'Not set up', tone: 'warning', text: isPlaceholder
            ? "Placeholders only (Safaricom's sandbox paybill). Add TenaFi's paybill and Daraja API keys to take payments. Until then, guest extras are paid at the property."
            : 'Add the Daraja consumer key and secret to start taking payments.' };

    const saveRow = (
        <FormActions>
            <PillButton variant="primary" type="submit" disabled={processing}>{processing ? 'Saving…' : 'Save settings'}</PillButton>
        </FormActions>
    );

    return (
        <PageShell
            title="M-Pesa"
            subtitle="TenaFi's paybill for host subscriptions and guest extras"
            breadcrumbs={[{ label: 'M-Pesa', href: route('admin.mpesa.edit') }]}
            rootRoute="admin.dashboard"
            stats={[
                { label: 'M-Pesa', value: status.label },
                { label: 'Hosts to pay', value: payouts.length },
                { label: 'Owed to hosts', value: kes(payouts.reduce((sum, p) => sum + p.owed, 0)) },
            ]}
        >
            <ViewSwitcher
                label="M-Pesa"
                views={[
                    { id: 'paybill', label: 'Paybill and keys', icon: KeyRound, badge: wrong('paybill') },
                    { id: 'extras', label: 'Guest extras', icon: ShoppingBag, badge: wrong('extras') },
                    { id: 'payouts', label: 'Host payouts', icon: HandCoins, count: payouts.length || undefined },
                    { id: 'callbacks', label: 'Callback addresses', icon: Link2 },
                ]}
                value={part}
                onChange={setPart}
            />

            {part === 'paybill' && (
                <TitledCard title="Lipa na M-Pesa" text={status.text} end={<StatusBadge status={status.label} tone={status.tone} />}>
                    <form onSubmit={(e) => { e.preventDefault(); save(); }} className="grid gap-x-5 gap-y-6 sm:grid-cols-2">
                        <FormField label="Environment" error={errors.env}>
                            <Select value={data.env} onChange={(e) => setData('env', e.target.value)}>
                                <option value="sandbox">Sandbox (testing)</option>
                                <option value="production">Production (real money)</option>
                            </Select>
                        </FormField>
                        <FormField label="Account type" error={errors.account_type}>
                            <Select value={data.account_type} onChange={(e) => setData('account_type', e.target.value)}>
                                <option value="paybill">Paybill</option>
                                <option value="till">Till (Buy Goods)</option>
                            </Select>
                        </FormField>
                        <FormField label={data.account_type === 'till' ? 'Till number' : 'Paybill number'} error={errors.shortcode}>
                            <TextInput value={data.shortcode} onChange={(e) => setData('shortcode', e.target.value)} placeholder="174379" />
                        </FormField>
                        <FormField label="Consumer key" hint="From the Safaricom Daraja portal (developer.safaricom.co.ke)." error={errors.consumer_key}>
                            <TextInput value={data.consumer_key} onChange={(e) => setData('consumer_key', e.target.value)} autoComplete="off" />
                        </FormField>
                        <FormField label="Consumer secret" error={errors.consumer_secret}>
                            <TextInput type="password" value={data.consumer_secret} onChange={(e) => setData('consumer_secret', e.target.value)} autoComplete="new-password"
                                placeholder={settings.has_secret ? '•••••••• (blank keeps the saved one)' : 'Daraja consumer secret'} />
                        </FormField>
                        <FormField label="Lipa na M-Pesa passkey" error={errors.passkey}>
                            <TextInput type="password" value={data.passkey} onChange={(e) => setData('passkey', e.target.value)} autoComplete="new-password"
                                placeholder={settings.has_custom_passkey ? '•••••••• (blank keeps the saved one)' : 'Sandbox passkey in use'} />
                        </FormField>
                        {saveRow}
                    </form>
                </TitledCard>
            )}

            {part === 'extras' && (
                <TitledCard title="Guest extras" text="Late checkout, cleaning, welcome packs and anything else hosts offer.">
                    <form onSubmit={(e) => { e.preventDefault(); save(); }} className="space-y-6">
                        <SwitchField label="Guests pay for extras by M-Pesa" description="Off, they pay at the property."
                            checked={data.extras_enabled} onChange={() => setData('extras_enabled', !data.extras_enabled)} />
                        <FormField label="TenaFi fee on extras (%)" hint="Taken off what the host is owed." error={errors.extras_fee_percent}>
                            <TextInput type="number" value={data.extras_fee_percent} onChange={(e) => setData('extras_fee_percent', e.target.value)} />
                        </FormField>
                        {saveRow}
                    </form>
                </TitledCard>
            )}

            {part === 'payouts' && (
                <DataTable
                    title="Host payouts"
                    data={payouts}
                    getRowId={(p) => p.host_id}
                    columns={[
                        { id: 'host', header: 'Host', accessorFn: (p) => p.host, cell: ({ row: { original: p } }) => <Stack title={p.host} sub={p.phone} /> },
                        { id: 'orders', header: 'Orders', accessorFn: (p) => p.orders, meta: { align: 'right' } },
                        { id: 'gross', header: 'Paid by guests', accessorFn: (p) => p.gross, cell: ({ getValue }) => kes(getValue()), meta: { align: 'right' } },
                        { id: 'fee', header: 'TenaFi fee', accessorFn: (p) => p.fee, cell: ({ getValue }) => kes(getValue()), meta: { align: 'right' } },
                        { id: 'owed', header: 'Owed', accessorFn: (p) => p.owed, cell: ({ getValue }) => kes(getValue()), meta: { align: 'right', phone: true } },
                    ]}
                    rowActions={[{ key: 'settle', label: 'Mark paid out', icon: Banknote, variant: 'main', onClick: settle }]}
                    searchPlaceholder="Search hosts..."
                    emptyIcon={HandCoins}
                    emptyMessage="Nothing owed right now. When guests pay for extras on TenaFi's paybill, what each host is owed shows here."
                />
            )}

            {part === 'callbacks' && (
                <TitledCard title="Callback addresses" text="TenaFi sends these with every payment request; the server must be reachable from the internet.">
                    <Facts items={[
                        ['Subscriptions', <CopyValue value={callbacks.subscriptions} />],
                        ['Guest extras', <CopyValue value={callbacks.extras} />],
                    ]} />
                </TitledCard>
            )}
            {ConfirmDialogEl}
        </PageShell>
    );
}
