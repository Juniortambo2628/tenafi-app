import React from 'react';
import { useForm } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import { safeRoute } from '@/lib/route';
import PolicyForm from './PolicyForm';

export default function PolicyCreate() {
    const form = useForm({
        title: '',
        description: '',
        content: '',
        type: 'privacy_policy',
        is_published: false,
        version: '1.0',
        effective_date: '',
    });

    const submit = () => form.post(route('admin.policies.store'));

    return (
        <PageShell
            title="Create Policy"
            breadcrumbs={[
                { label: 'Policies', href: safeRoute('admin.policies.index') },
                { label: 'Create' },
            ]}
            rootRoute="admin.dashboard"
        >
            <PolicyForm form={form} onSubmit={submit} saveLabel="Create Policy" publishLabel="Publish immediately" />
        </PageShell>
    );
}
