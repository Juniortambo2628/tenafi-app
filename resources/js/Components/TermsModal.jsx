import React from 'react';
import { Database, Info, ShieldCheck } from 'lucide-react';
import { DetailDialog } from '@okjt/site';

const PARTS = [
    {
        id: 'responsibilities',
        icon: ShieldCheck,
        label: 'User Responsibilities',
        text: 'As a TenaFi host, you are responsible for maintaining the accuracy of your property data and guest communications. Dashboards must be used in compliance with local laws.',
    },
    {
        id: 'data',
        icon: Database,
        label: 'What we collect',
        text: 'We collect property details, guest contact information (encrypted), and transaction logs to power your analytics and automate your hosting workflow. We do not sell your data.',
    },
    {
        id: 'subscription',
        icon: Info,
        label: 'Subscription Terms',
        text: 'Billing is processed via M-Pesa or Paystack. Subscriptions can be canceled at any time from the billing portal. Refunds are subject to our 14-day policy.',
    },
];

/** The terms in short, a part at a time (the kit's two-sided dialog). */
export default function TermsModal({ isOpen, onClose }) {
    return (
        <DetailDialog
            open={isOpen}
            onClose={onClose}
            eyebrow="Policy & transparency"
            title="Terms of Service"
            items={PARTS.map(({ id, icon, label, text }) => ({
                id,
                icon,
                label,
                title: label,
                content: (
                    <>
                        <p>{text}</p>
                        <p className="mt-6 text-sm text-soft">
                            By using TenaFi, you agree to our full Terms and Conditions. This summary is intended to provide clarity on our core pillars of operation. Last updated: February 10, 2026.
                        </p>
                    </>
                ),
            }))}
        />
    );
}
