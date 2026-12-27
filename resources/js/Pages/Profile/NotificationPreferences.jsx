import React from 'react';
import PageShell from '@/Layouts/PageShell';
import { useForm } from '@inertiajs/react';
import { TitledCard } from '@/Components/Dashboard/Facts';
import { CheckboxField } from '@/Components/Forms/FormPrimitives';
import { Save } from 'lucide-react';
import './NotificationPreferences.css';

export default function NotificationPreferences({ preferences }) {
    const { data, setData, put, processing } = useForm({
        preferences: Object.values(preferences).map(p => ({
            category: p.category,
            email_enabled: p.email_enabled,
            dashboard_enabled: p.dashboard_enabled,
        })),
    });

    const categoryLabels = {
        system: { name: 'System Updates', desc: 'Platform maintenance, new features, and security alerts' },
        user: { name: 'User Activity', desc: 'Guest check-ins, profile changes, and account activity' },
        registration: { name: 'Registrations', desc: 'New waitlist signups and registration approvals' },
        export: { name: 'Exports', desc: 'Data export completion and report generation' },
    };

    const togglePref = (category, field) => {
        const updated = data.preferences.map(p => {
            if (p.category === category) {
                return { ...p, [field]: !p[field] };
            }
            return p;
        });
        setData('preferences', updated);
    };

    const submit = () => {
        put(route('profile.notifications.update'));
    };

    return (
        <PageShell
            title="Notification Preferences"
            headTitle="Notifications"
            breadcrumbs={[
                { label: 'Profile', href: route('profile.edit') },
                { label: 'Notifications' },
            ]}
            actions={[
                { label: processing ? 'Saving...' : 'Save Preferences', variant: 'primary', onClick: submit, disabled: processing, icon: Save },
            ]}
        >
            <TitledCard title="Channel settings" text="Choose how you receive notifications.">
                <div className="notifications-page__list">
                    {data.preferences.map((pref) => (
                        <fieldset key={pref.category} className="notifications-page__item">
                            <legend>{categoryLabels[pref.category]?.name || pref.category}</legend>
                            <p>{categoryLabels[pref.category]?.desc}</p>
                            <div className="notifications-page__channels">
                                <CheckboxField label="Email" checked={pref.email_enabled} onChange={() => togglePref(pref.category, 'email_enabled')} />
                                <CheckboxField label="Dashboard" checked={pref.dashboard_enabled} onChange={() => togglePref(pref.category, 'dashboard_enabled')} />
                            </div>
                        </fieldset>
                    ))}
                </div>
            </TitledCard>
        </PageShell>
    );
}
