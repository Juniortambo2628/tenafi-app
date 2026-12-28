import React from 'react';
import { useForm } from '@inertiajs/react';
import { notify } from '@/Components/Toast';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { TitledCard } from '@/Components/Dashboard/Facts';
import { useParts } from '@/hooks/useParts';
import PageShell from '@/Layouts/PageShell';
import PillButton from '@/Components/Dashboard/PillButton';
import { ChevronLeft, Shield, User } from 'lucide-react';
import { FormField, TextInput, FormActions } from '@/Components/Forms/FormPrimitives';
import PlaceSelect from '@/Components/Forms/PlaceSelect';
import './Create.css';

const ROLES = [
    { value: 'host', label: 'Host', description: 'Can manage properties, guests, and marketing' },
    { value: 'business', label: 'Business owner', description: 'A café, salon, shop or company with several sites: customers, reviews and marketing' },
    { value: 'event', label: 'Events', description: 'A venue or event organiser: attendees, venues and follow-ups' },
    { value: 'admin', label: 'Admin', description: 'Full platform access and management' },
    { value: 'staff', label: 'Staff', description: 'Sees guests and orders at the property they work at, and marks orders done' },
    { value: 'guest', label: 'Guest', description: 'Basic guest portal access' },
];

export default function CreateUser({ places }) {
    const { data, setData, post, processing, errors } = useForm({
        first_name: '',
        last_name: '',
        email: '',
        phone: '',
        role: 'host',
        property_id: '',
    });

    const { part, setPart, wrong } = useParts({ person: ['first_name', 'last_name', 'email', 'phone'], role: ['role', 'property_id'] }, errors);

    const submit = (e) => {
        e.preventDefault();
        post(route('admin.users.store'), {
            onError: (errs) => {
                const first = Object.values(errs)[0];
                notify.error(Array.isArray(first) ? first[0] : 'Failed to create user.');
            },
        });
    };

    const breadcrumbs = [
        { label: 'Users', href: route('admin.users.index') },
        { label: 'Create User' },
    ];

    return (
        <PageShell
            headTitle="Create User"
                title="Create New User"
                subtitle="They get a link to set their password, by email, WhatsApp or SMS. It works for 7 days."
                breadcrumbs={breadcrumbs}
                rootRoute="admin.dashboard"
                actions={[
                    { label: 'Back', variant: 'ghost', icon: <ChevronLeft size={16} />, href: route('admin.users.index') },
                ]}
        >

            <ViewSwitcher
                label="New user"
                views={[
                    { id: 'person', label: 'Who they are', icon: User, badge: wrong('person') },
                    { id: 'role', label: 'What they can do', icon: Shield, badge: wrong('role') },
                ]}
                value={part}
                onChange={setPart}
            />

            <form onSubmit={submit}>
                {part === 'person' && (
                    <TitledCard title="Who they are">
                        <div className="space-y-6">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <FormField label="First Name" error={errors.first_name} required>
                                    <TextInput
                                        value={data.first_name}
                                        onChange={(e) => setData('first_name', e.target.value)}
                                        placeholder="John"
                                        autoFocus
                                    />
                                </FormField>

                                <FormField label="Last Name" error={errors.last_name}>
                                    <TextInput
                                        value={data.last_name}
                                        onChange={(e) => setData('last_name', e.target.value)}
                                        placeholder="Doe"
                                    />
                                </FormField>
                            </div>

                            <FormField label="Email Address" error={errors.email} required={!data.phone}>
                                <TextInput
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    placeholder="john@example.com"
                                />
                            </FormField>

                            <FormField label="Phone Number" error={errors.phone} hint="For someone without an email. They sign in with the number.">
                                <TextInput
                                    type="tel"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                    placeholder="0712 345 678"
                                />
                            </FormField>
                        </div>
                    </TitledCard>
                )}
                {part === 'role' && (
                    <TitledCard title="What they can do" text="You can change it later.">
                        <div className="create-user-roles">
                            {ROLES.map((role) => (
                                <label
                                    key={role.value}
                                    className={`create-user-role ${data.role === role.value ? 'create-user-role--active' : ''}`}
                                >
                                    <input
                                        type="radio"
                                        name="role"
                                        value={role.value}
                                        checked={data.role === role.value}
                                        onChange={(e) => setData('role', e.target.value)}
                                        className="sr-only"
                                    />
                                    <div className="create-user-role-content">
                                        <span className="create-user-role-label">{role.label}</span>
                                        <span className="create-user-role-desc">{role.description}</span>
                                    </div>
                                </label>
                            ))}
                        </div>
                        {data.role === 'staff' && (
                            <div className="mt-6">
                                <PlaceSelect places={places} value={data.property_id} onChange={(id) => setData('property_id', id)} error={errors.property_id} />
                            </div>
                        )}
                        {errors.role && <p className="input-error mt-1.5">{errors.role}</p>}
                    </TitledCard>
                )}
                <FormActions>
                    <PillButton variant="primary" type="submit" processing={processing}>
                        Create User & Send Invitation
                    </PillButton>
                </FormActions>
            </form>
        </PageShell>
    );
}
