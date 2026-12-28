import React, { useState } from 'react';
import { ArrowLeft, CreditCard, Hash, User } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { formatDayTime } from '@/lib/dates';

export default function PaymentShow({ transaction }) {
    const [view, setView] = useState('payment');
    const name = transaction.MpesaReceiptNumber || transaction.id;

    return (
        <PageShell
            title="Transaction Details"
            headTitle={`Transaction ${name}`}
            breadcrumbs={[
                { label: 'Payments', href: route('admin.payments.index') },
                { label: String(name) },
            ]}
            rootRoute="admin.dashboard"
            actions={[{ label: 'Back', icon: ArrowLeft, href: route('admin.payments.index') }]}
        >
            <ViewSwitcher
                label="Transaction"
                views={[
                    { id: 'payment', label: 'Payment', icon: <CreditCard size={14} /> },
                    { id: 'user', label: 'User', icon: <User size={14} /> },
                    { id: 'mpesa', label: 'M-Pesa details', icon: <Hash size={14} /> },
                ]}
                value={view}
                onChange={setView}
            />

            {view === 'payment' && (
                <TitledCard title="Payment">
                    <Facts items={[
                        ['Receipt number', transaction.MpesaReceiptNumber || 'N/A'],
                        ['Status', <StatusBadge status={transaction.Status} />],
                        ['Amount', `KES ${Number(transaction.Amount).toLocaleString()}`],
                        ['Date and time', formatDayTime(transaction.created_at)],
                    ]} />
                </TitledCard>
            )}

            {view === 'user' && (
                <TitledCard title="User">
                    <Facts items={[
                        ['Name', transaction.user?.name || 'Unknown'],
                        ['Email', transaction.user?.email],
                        ['Phone', transaction.PhoneNumber],
                        ['User ID', `#${transaction.user_id}`],
                    ]} />
                </TitledCard>
            )}

            {view === 'mpesa' && (
                <TitledCard title="M-Pesa details">
                    <Facts items={[
                        ['Merchant request ID', transaction.MerchantRequestID],
                        ['Checkout request ID', transaction.CheckoutRequestID],
                        ['Result description', transaction.ResultDesc || 'N/A'],
                        ['Transaction ID', transaction.id],
                    ]} />
                </TitledCard>
            )}
        </PageShell>
    );
}
