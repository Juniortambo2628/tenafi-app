import React from 'react';
import { ArrowLeft, PencilLine } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import { safeRoute } from '@/lib/route';

const typeLabels = {
    privacy_policy: 'Privacy Policy',
    terms_of_service: 'Terms of Service',
    cookie_policy: 'Cookie Policy',
    refund_policy: 'Refund Policy',
    acceptable_use: 'Acceptable Use',
    data_processing: 'Data Processing',
    other: 'Other',
};

const day = (value, none) => (value ? new Date(value).toLocaleDateString() : none);

export default function PolicyShow({ policy }) {
    return (
        <PageShell
            title={policy.title}
            subtitle={policy.description || undefined}
            breadcrumbs={[{ label: 'Policies', href: safeRoute('admin.policies.index') }, { label: policy.title }]}
            rootRoute="admin.dashboard"
            actions={[
                { label: 'Back', icon: ArrowLeft, href: safeRoute('admin.policies.index') },
                { label: 'Edit', icon: PencilLine, href: route('admin.policies.edit', policy.slug), variant: 'primary' },
            ]}
        >
            <TitledCard title="About this policy" end={<StatusBadge status={policy.is_published ? 'published' : 'draft'} />}>
                <Facts items={[
                    ['Type', typeLabels[policy.type] ?? 'Other'],
                    ['Version', `v${policy.version}`],
                    ['Effective date', day(policy.effective_date, 'Not set')],
                    ['Last reviewed', `${day(policy.last_reviewed_at, 'Never')}${policy.last_reviewed_by ? ` by ${policy.last_reviewed_by}` : ''}`],
                ]} />
            </TitledCard>
            <TitledCard title="What it says">
                <div className="rich-text text-sm leading-relaxed text-body" dangerouslySetInnerHTML={{ __html: policy.content }} />
            </TitledCard>
        </PageShell>
    );
}
