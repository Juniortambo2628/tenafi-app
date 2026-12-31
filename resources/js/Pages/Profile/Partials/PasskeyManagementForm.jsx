import React, { useState } from 'react';
import { Passkeys } from '@laravel/passkeys';
import { router } from '@inertiajs/react';
import { CardTitle } from '@okjt/dashboard';
import { Plus, Trash2 } from 'lucide-react';
import { notify } from '@/Components/Toast';
import '@/Components/Dashboard/Facts.css';
import PillButton from '@/Components/Dashboard/PillButton';
import { csrfHeaders } from '@/Support/csrf';
import { useConfirm } from '@/hooks/useConfirm';
import { formatDay } from '@/lib/dates';

export default function PasskeyManagementForm({ className = '', passkeys = [] }) {
    const { confirm, ConfirmDialogEl } = useConfirm();
    const [registering, setRegistering] = useState(false);

    const registerPasskey = async () => {
        setRegistering(true);
        try {
            const name = prompt('Enter a name for this passkey (e.g. "My Laptop", "Phone"):');
            if (!name) {
                setRegistering(false);
                return;
            }

            await Passkeys.register({ name });
            notify.success('Passkey registered successfully.');
            router.reload({ only: ['passkeys'] });
        } catch (e) {
            console.error('Passkey registration error:', e);
            notify.error(e?.message || 'Failed to register passkey.');
        } finally {
            setRegistering(false);
        }
    };

    const deletePasskey = async (passkeyId) => {
        const ok = await confirm({
            title: 'Delete Passkey',
            message: 'Delete this passkey? This cannot be undone.',
            confirmLabel: 'Delete',
            variant: 'danger',
        });
        if (!ok) return;

        try {
            const response = await fetch(route('passkey.destroy', { passkey: passkeyId }), {
                method: 'DELETE',
                headers: {
                    ...csrfHeaders(),
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            });

            if (response.ok) {
                notify.success('Passkey deleted.');
                router.reload({ only: ['passkeys'] });
            } else {
                notify.error('Failed to delete passkey.');
            }
        } catch (e) {
            notify.error('Failed to delete passkey.');
        }
    };

    return (
        <section className={className}>
            <header className="card-head">
                <div>
                    <CardTitle className="card-head__title">Passkeys</CardTitle>
                    <p className="card-head__text">Sign in without a password, with your fingerprint, face, a security key or your device's screen lock.</p>
                </div>
            </header>

            {passkeys.length > 0 && (
                <ul className="rows">
                    {passkeys.map((pk) => (
                        <li key={pk.id} className="rows__row">
                            <span className="rows__text">
                                <b>{pk.name || 'Passkey'}</b>
                                <small>Added {formatDay(pk.created_at)}</small>
                            </span>
                            <PillButton variant="danger" icon={<Trash2 size={14} />} onClick={() => deletePasskey(pk.id)} aria-label={`Delete ${pk.name || 'passkey'}`}>Delete</PillButton>
                        </li>
                    ))}
                </ul>
            )}
            {passkeys.length === 0 && <p className="rows__empty">No passkeys yet.</p>}
            <div className="mt-4">
                <PillButton onClick={registerPasskey} processing={registering} icon={<Plus size={16} />}>Add New Passkey</PillButton>
            </div>
            {ConfirmDialogEl}
        </section>
    );
}
