import React, { useState } from 'react';
import PageShell from '@/Layouts/PageShell';
import { useForm } from '@inertiajs/react';
import { TitledCard } from '@/Components/Dashboard/Facts';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { SwitchField } from '@/Components/Forms/FormPrimitives';
import { LayoutDashboard, Mail, Save } from 'lucide-react';

export default function NotificationPreferences({ preferences }) {
    const { data, setData, put, processing } = useForm({
        preferences: Object.values(preferences).map(p => ({
            category: p.category,
            email_enabled: p.email_enabled,
            dashboard_enabled: p.dashboard_enabled,
        })),
    });

    const [channel, setChannel] = useState('email_enabled');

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
            <ViewSwitcher
                label="How you hear"
                views={[
                    { id: 'email_enabled', label: 'By email', icon: Mail },
                    { id: 'dashboard_enabled', label: 'On the dashboard', icon: LayoutDashboard },
                ]}
                value={channel}
                onChange={setChannel}
            />
            <TitledCard
                title={channel === 'email_enabled' ? 'By email' : 'On the dashboard'}
                text={channel === 'email_enabled' ? 'What TenaFi emails you about.' : 'What shows under the bell when you are signed in.'}
            >
                <div className="space-y-3">
                    {data.preferences.map((pref) => (
                        <SwitchField
                            key={`${channel}-${pref.category}`}
                            label={categoryLabels[pref.category]?.name || pref.category}
                            description={categoryLabels[pref.category]?.desc}
                            checked={pref[channel]}
                            onChange={() => togglePref(pref.category, channel)}
                        />
                    ))}
                </div>
            </TitledCard>
        </PageShell>
    );
}
