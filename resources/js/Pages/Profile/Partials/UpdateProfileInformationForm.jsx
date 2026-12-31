import React, { useRef, useState } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Transition } from '@headlessui/react';
import { Camera } from 'lucide-react';
import { CardTitle, FormGrid } from '@okjt/dashboard';
import PillButton from '@/Components/Dashboard/PillButton';
import { notify } from '@/Components/Toast';
import { FormField, TextInput, FormActions, FormSuccess } from '@/Components/Forms/FormPrimitives';
import '@/Components/Dashboard/Facts.css';
import './UpdateProfileInformationForm.css';

export default function UpdateProfileInformation({
    mustVerifyEmail,
    status,
    avatarUrl,
    phoneNumber,
    className = '',
}) {
    const user = usePage().props.auth.user;
    const fileInputRef = useRef(null);

    const { data, setData, patch, post, errors, processing, recentlySuccessful } =
        useForm({
            first_name: user.first_name,
            last_name: user.last_name,
            email: user.email || '',
            phone_number: phoneNumber || '',
            avatar: null,
        });

    const [previewUrl, setPreviewUrl] = useState(avatarUrl);

    const handleAvatarChange = (e) => {
        const file = e.target.files[0];
        if (file) {
            setData('avatar', file);
            setPreviewUrl(URL.createObjectURL(file));
        }
    };

    const submit = (e) => {
        e.preventDefault();
        patch(route('profile.update'), {
            forceFormData: true,
            onSuccess: () => {
                notify.success('Profile updated successfully.');
            },
            onError: (errors) => {
                const first = Object.values(errors)[0];
                const msg = Array.isArray(first) ? first[0] : (typeof first === 'string' ? first : 'Failed to update profile.');
                notify.error(msg);
            },
        });
    };

    const initials = ((data.first_name?.[0] || '') + (data.last_name?.[0] || '')).toUpperCase();

    return (
        <section className={className}>
            <header className="card-head">
                <div>
                    <CardTitle className="card-head__title">Your Details</CardTitle>
                    <p className="card-head__text">Your name and how to reach you.</p>
                </div>
            </header>

            <form onSubmit={submit} className="space-y-6">
                <div className="profile-avatar-section">
                    <button
                        type="button"
                        onClick={() => fileInputRef.current?.click()}
                        className="profile-avatar-btn"
                    >
                        {previewUrl ? (
                            <img src={previewUrl} alt="Avatar" className="profile-avatar-img" />
                        ) : (
                            <span className="profile-avatar-initials">{initials}</span>
                        )}
                        <span className="profile-avatar-overlay">
                            <Camera size={18} />
                        </span>
                    </button>
                    <input
                        ref={fileInputRef}
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        onChange={handleAvatarChange}
                        className="hidden"
                    />
                    {errors.avatar && <p className="text-red-500 text-xs mt-1">{errors.avatar}</p>}
                </div>

                <FormGrid columns={2}>
                    <FormField label="First Name" error={errors.first_name} required>
                        <TextInput
                            id="first_name"
                            value={data.first_name}
                            onChange={(e) => setData('first_name', e.target.value)}
                            required
                            autoComplete="given-name"
                        />
                    </FormField>

                    <FormField label="Last Name" error={errors.last_name}>
                        <TextInput
                            id="last_name"
                            value={data.last_name}
                            onChange={(e) => setData('last_name', e.target.value)}
                            autoComplete="family-name"
                        />
                    </FormField>

                <FormField label="Phone Number" error={errors.phone_number} hint="You can sign in with this too.">
                    <TextInput
                        id="phone_number"
                        type="tel"
                        value={data.phone_number}
                        onChange={(e) => setData('phone_number', e.target.value)}
                        placeholder="0712 345 678"
                        autoComplete="tel"
                    />
                </FormField>

                <FormField label="Email Address" error={errors.email} required={!data.phone_number}>
                    <TextInput
                        id="email"
                        type="email"
                        value={data.email}
                        onChange={(e) => setData('email', e.target.value)}
                        required={!data.phone_number}
                        autoComplete="username"
                    />
                </FormField>
                </FormGrid>

                {mustVerifyEmail && user.email && user.email_verified_at === null && (
                    <div className="profile-form__notice">
                        <p className="profile-form__notice-text">
                            Your email address is unverified.
                            <button
                                onClick={() => post(route('verification.send'))}
                                className="profile-form__notice-link"
                            >
                                Click here to re-send the verification email.
                            </button>
                        </p>

                        {status === 'verification-link-sent' && (
                            <div className="profile-form__notice-success">
                                Verification link sent.
                            </div>
                        )}
                    </div>
                )}

                <FormActions>
                    <PillButton variant="primary" processing={processing}>
                        Update Profile
                    </PillButton>

                    <Transition
                        show={recentlySuccessful}
                        enter="transition ease-in-out"
                        enterFrom="opacity-0"
                        leave="transition ease-in-out"
                        leaveTo="opacity-0"
                    >
                        <FormSuccess />
                    </Transition>
                </FormActions>
            </form>
        </section>
    );
}
