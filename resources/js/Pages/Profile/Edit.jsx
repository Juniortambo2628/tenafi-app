import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Fingerprint, KeyRound, ShieldCheck, Trash2, User } from 'lucide-react';
import PageShell from '@/Layouts/PageShell';
import DeleteUserForm from './Partials/DeleteUserForm';
import UpdatePasswordForm from './Partials/UpdatePasswordForm';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm';
import TwoFactorAuthenticationForm from './Partials/TwoFactorAuthenticationForm';
import PasskeyManagementForm from './Partials/PasskeyManagementForm';
import GlassCard from '@/Components/Dashboard/GlassCard';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';

const VIEWS = [
    { id: 'details', label: 'Your details', icon: <User size={14} /> },
    { id: 'password', label: 'Password', icon: <KeyRound size={14} /> },
    { id: 'two-factor', label: 'Two-factor sign-in', icon: <ShieldCheck size={14} /> },
    { id: 'passkeys', label: 'Passkeys', icon: <Fingerprint size={14} /> },
    { id: 'delete', label: 'Close account', icon: <Trash2 size={14} /> },
];

export default function Edit({
    mustVerifyEmail,
    status,
    twoFactorEnabled,
    twoFactorRequired,
    twoFactorSecret,
    twoFactorQrCodeUrl,
    twoFactorRecoveryCodes,
    userEmail,
    avatarUrl,
    phoneNumber,
    passkeys = [],
    closing,
}) {
    // A link may open one part: /profile?view=two-factor.
    const asked = new URLSearchParams(usePage().url.split('?')[1]).get('view');
    const [view, setView] = useState(VIEWS.some(({ id }) => id === asked) ? asked : 'details');

    return (
        <PageShell
            title="Your Account"
            headTitle="Account Settings"
            breadcrumbs={[
                { label: 'Settings', href: '#' },
                { label: 'Profile' },
            ]}
        >
            <ViewSwitcher label="Your account" views={VIEWS} value={view} onChange={setView} />

            <GlassCard>
                {view === 'details' && (
                    <UpdateProfileInformationForm mustVerifyEmail={mustVerifyEmail} status={status} avatarUrl={avatarUrl} phoneNumber={phoneNumber} />
                )}
                {view === 'password' && <UpdatePasswordForm />}
                {view === 'two-factor' && (
                    <TwoFactorAuthenticationForm
                        enabled={twoFactorEnabled}
                        required={twoFactorRequired}
                        secret={twoFactorSecret}
                        qrCodeUrl={twoFactorQrCodeUrl}
                        recoveryCodes={twoFactorRecoveryCodes}
                        userEmail={userEmail}
                    />
                )}
                {view === 'passkeys' && <PasskeyManagementForm passkeys={passkeys} />}
                {view === 'delete' && <DeleteUserForm closing={closing} />}
            </GlassCard>
        </PageShell>
    );
}
