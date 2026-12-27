import React from 'react';
import { useForm, router } from '@inertiajs/react';
import PageShell from '@/Layouts/PageShell';
import GlassCard from '@/Components/Dashboard/GlassCard';
import PillButton from '@/Components/Dashboard/PillButton';
import { FormField, TextInput, TextArea, Select, CheckboxField, FormActions } from '@/Components/Forms/FormPrimitives';
import { safeRoute } from '@/lib/route';
import ContentField from '@/Components/CMS/ContentField';
import './CreateEdit.css';

export default function PolicyCreate() {
    const { data, setData, post, processing, errors } = useForm({
        title: '',
        description: '',
        content: '',
        type: 'privacy_policy',
        is_published: false,
        version: '1.0',
        effective_date: '',
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('admin.policies.store'));
    };

    return (
        <PageShell
            title="Create Policy"
            breadcrumbs={[
                { label: 'Policies', href: safeRoute('admin.policies.index') },
                { label: 'Create' },
            ]}
            rootRoute="admin.dashboard"
        >
            <div className="policy-create-edit">
                <form onSubmit={handleSubmit}>
                    <GlassCard padding="p-6">
                        <div className="policy-create-edit__card-inner">
                            <div className="space-y-6">
                                <FormField label="Title" error={errors.title}>
                                    <TextInput
                                        value={data.title}
                                        onChange={(e) => setData('title', e.target.value)}
                                        placeholder="e.g., Privacy Policy"
                                    />
                                </FormField>

                                <FormField label="Description" error={errors.description}>
                                    <TextArea
                                        value={data.description}
                                        onChange={(e) => setData('description', e.target.value)}
                                        placeholder="Brief description of this policy..."
                                        rows={2}
                                    />
                                </FormField>

                                <div className="grid gap-6 sm:grid-cols-2">
                                    <FormField label="Type" error={errors.type}>
                                        <Select
                                            value={data.type}
                                            onChange={(e) => setData('type', e.target.value)}
                                        >
                                            <option value="privacy_policy">Privacy Policy</option>
                                            <option value="terms_of_service">Terms of Service</option>
                                            <option value="cookie_policy">Cookie Policy</option>
                                            <option value="refund_policy">Refund Policy</option>
                                            <option value="acceptable_use">Acceptable Use</option>
                                            <option value="data_processing">Data Processing</option>
                                            <option value="other">Other</option>
                                        </Select>
                                    </FormField>

                                    <FormField label="Version" error={errors.version}>
                                        <TextInput
                                            value={data.version}
                                            onChange={(e) => setData('version', e.target.value)}
                                            placeholder="1.0"
                                        />
                                    </FormField>
                                </div>

                                <div className="grid gap-6 sm:grid-cols-2">
                                    <FormField label="Effective Date" error={errors.effective_date}>
                                        <TextInput
                                            type="date"
                                            value={data.effective_date}
                                            onChange={(e) => setData('effective_date', e.target.value)}
                                        />
                                    </FormField>

                                    <div className="flex items-end pb-2">
                                        <CheckboxField
                                            label="Publish immediately"
                                            checked={data.is_published}
                                            onChange={() => setData('is_published', !data.is_published)}
                                        />
                                    </div>
                                </div>

                                <FormField label="Content" error={errors.content}>
                                    <ContentField
                                        type="richtext"
                                        value={data.content}
                                        onChange={(val) => setData('content', val)}
                                        placeholder="Write your policy content here..."
                                    />
                                </FormField>
                            </div>
                        </div>
                    </GlassCard>

                    <FormActions>
                        <PillButton
                            variant="ghost"
                            onClick={() => router.visit(safeRoute('admin.policies.index'))}
                        >
                            Cancel
                        </PillButton>
                        <PillButton
                            variant="primary"
                            type="submit"
                            processing={processing}
                        >
                            Create Policy
                        </PillButton>
                    </FormActions>
                </form>
            </div>
        </PageShell>
    );
}
