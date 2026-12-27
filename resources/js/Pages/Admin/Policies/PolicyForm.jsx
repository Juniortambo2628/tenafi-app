import React from 'react';
import { router } from '@inertiajs/react';
import { FileText, ScrollText } from 'lucide-react';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { TitledCard } from '@/Components/Dashboard/Facts';
import PillButton from '@/Components/Dashboard/PillButton';
import ContentField from '@/Components/CMS/ContentField';
import { FormField, TextInput, TextArea, Select, SwitchField, FormActions } from '@/Components/Forms/FormPrimitives';
import { useParts } from '@/hooks/useParts';
import { safeRoute } from '@/lib/route';

const PARTS = {
    about: ['title', 'description', 'type', 'version', 'effective_date', 'is_published'],
    content: ['content'],
};

/** A policy's form, new or saved: what it is, then what it says. `form` is the page's useForm. */
export default function PolicyForm({ form, onSubmit, saveLabel, publishLabel }) {
    const { data, setData, processing, errors } = form;
    const { part, setPart, wrong } = useParts(PARTS, errors);

    return (
        <>
            <ViewSwitcher
                label="Policy"
                views={[
                    { id: 'about', label: 'About it', icon: FileText, badge: wrong('about') },
                    { id: 'content', label: 'What it says', icon: ScrollText, badge: wrong('content') },
                ]}
                value={part}
                onChange={setPart}
            />
            <form onSubmit={(e) => { e.preventDefault(); onSubmit(); }}>
                {part === 'about' && (
                    <TitledCard title="About it" text="How it is listed, and when it applies from.">
                        <div className="space-y-6">
                            <FormField label="Title" error={errors.title}>
                                <TextInput value={data.title} onChange={(e) => setData('title', e.target.value)} placeholder="e.g., Privacy Policy" />
                            </FormField>
                            <FormField label="Description" error={errors.description}>
                                <TextArea value={data.description} onChange={(e) => setData('description', e.target.value)} placeholder="Brief description of this policy..." rows={2} />
                            </FormField>
                            <div className="grid gap-6 sm:grid-cols-3">
                                <FormField label="Type" error={errors.type}>
                                    <Select value={data.type} onChange={(e) => setData('type', e.target.value)}>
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
                                    <TextInput value={data.version} onChange={(e) => setData('version', e.target.value)} placeholder="1.0" />
                                </FormField>
                                <FormField label="Effective date" error={errors.effective_date}>
                                    <TextInput type="date" value={data.effective_date} onChange={(e) => setData('effective_date', e.target.value)} />
                                </FormField>
                            </div>
                            <SwitchField label={publishLabel} description="Off keeps it a draft that only admins see." checked={data.is_published} onChange={() => setData('is_published', !data.is_published)} />
                        </div>
                    </TitledCard>
                )}
                {part === 'content' && (
                    <TitledCard title="What it says">
                        <FormField label="Content" error={errors.content}>
                            <ContentField type="richtext" value={data.content} onChange={(val) => setData('content', val)} placeholder="Write your policy content here..." />
                        </FormField>
                    </TitledCard>
                )}
                <FormActions>
                    <PillButton variant="ghost" onClick={() => router.visit(safeRoute('admin.policies.index'))}>Cancel</PillButton>
                    <PillButton variant="primary" type="submit" processing={processing}>{saveLabel}</PillButton>
                </FormActions>
            </form>
        </>
    );
}
