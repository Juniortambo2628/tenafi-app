import React, { useState } from 'react';
import { ArrowLeft, FileText, PencilLine, ScrollText } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import Facts, { TitledCard } from '@/Components/Dashboard/Facts';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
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
    const [view, setView] = useState('content');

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
            <ViewSwitcher
                label="Policy"
                views={[
                    { id: 'content', label: 'What it says', icon: ScrollText },
                    { id: 'about', label: 'About it', icon: FileText },
                ]}
                value={view}
                onChange={setView}
            />
            {view === 'about' && <TitledCard title="About it" end={<StatusBadge status={policy.is_published ? 'published' : 'draft'} />}>
                <Facts items={[
                    ['Type', typeLabels[policy.type] ?? 'Other'],
                    ['Version', `v${policy.version}`],
                    ['Effective date', day(policy.effective_date, 'Not set')],
                    ['Last reviewed', `${day(policy.last_reviewed_at, 'Never')}${policy.last_reviewed_by ? ` by ${policy.last_reviewed_by}` : ''}`],
                ]} />
            </TitledCard>}
            {view === 'content' && <TitledCard title="What it says">
                <div className="rich-text text-sm leading-relaxed text-body" dangerouslySetInnerHTML={{ __html: policy.content }} />
            </TitledCard>}
        </PageShell>
    );
}
