import PillButton from '@/Components/Dashboard/PillButton';
import InputError from '@/Components/InputError';
import GlassModal from '@/Components/GlassModal';
import { useForm } from '@inertiajs/react';
import { AlertTriangle, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import '@/Components/Dashboard/Facts.css';

export default function DeleteUserForm({ className = '' }) {
    const [confirmingUserDeletion, setConfirmingUserDeletion] = useState(false);
    const passwordInput = useRef(null);

    const {
        data,
        setData,
        delete: destroy,
        processing,
        reset,
        errors,
        clearErrors,
    } = useForm({
        password: '',
    });

    const confirmUserDeletion = () => {
        setConfirmingUserDeletion(true);
    };

    const deleteUser = (e) => {
        e.preventDefault();

        destroy(route('profile.destroy'), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
            onError: () => passwordInput.current?.focus(),
            onFinish: () => reset(),
        });
    };

    const closeModal = () => {
        setConfirmingUserDeletion(false);
        clearErrors();
        reset();
    };

    return (
        <section className={`delete-form-section ${className}`}>
            <header className="card-head">
                <div>
                    <h2 className="card-head__title">Delete Account</h2>
                    <p className="card-head__text">Once your account is deleted, everything in it is gone for good.</p>
                </div>
            </header>

            <PillButton variant="danger" icon={<Trash2 size={16} />} onClick={confirmUserDeletion}>
                Delete Account
            </PillButton>

            <GlassModal
                isOpen={confirmingUserDeletion}
                onClose={closeModal}
                title="Are you sure?"
                maxWidth="lg"
                footer={(
                    <>
                        <PillButton variant="ghost" onClick={closeModal}>
                            Cancel
                        </PillButton>
                        <PillButton variant="danger" type="submit" form="delete-account" icon={<AlertTriangle size={16} />} disabled={processing}>
                            Confirm Delete
                        </PillButton>
                    </>
                )}
            >
                <form id="delete-account" onSubmit={deleteUser}>
                    <p className="mb-6 text-sm leading-relaxed">
                        Once your account is deleted, all of its resources and data will be permanently deleted. Please enter your password to confirm.
                    </p>

                    <label htmlFor="password" className="form-field__label">Confirm Password</label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        ref={passwordInput}
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        className="form-input"
                        placeholder="Type your password..."
                    />
                    <InputError message={errors.password} className="mt-2" />
                </form>
            </GlassModal>
        </section>
    );
}
