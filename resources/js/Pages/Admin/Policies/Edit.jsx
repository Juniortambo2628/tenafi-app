import React from 'react';
import { useForm } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import { safeRoute } from '@/lib/route';
import PolicyForm from './PolicyForm';

export default function PolicyEdit({ policy }) {
    const form = useForm({
        title: policy.title || '',
        description: policy.description || '',
        content: policy.content || '',
        type: policy.type || 'privacy_policy',
        is_published: policy.is_published || false,
        version: policy.version || '1.0',
        effective_date: policy.effective_date ? policy.effective_date.split('T')[0] : '',
    });

    const submit = () => form.put(route('admin.policies.update', policy.slug));

    return (
        <PageShell
            title={policy.title}
            headTitle={`Edit ${policy.title}`}
            subtitle={`Last reviewed: ${policy.last_reviewed_at ? new Date(policy.last_reviewed_at).toLocaleDateString() : 'never'}${policy.last_reviewed_by ? ` by ${policy.last_reviewed_by}` : ''}`}
            breadcrumbs={[
                { label: 'Policies', href: safeRoute('admin.policies.index') },
                { label: policy.title },
            ]}
            rootRoute="admin.dashboard"
        >
            <PolicyForm form={form} onSubmit={submit} saveLabel="Update Policy" publishLabel="Published" />
        </PageShell>
    );
}
