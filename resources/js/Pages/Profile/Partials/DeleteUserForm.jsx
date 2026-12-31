import PillButton from '@/Components/Dashboard/PillButton';
import InputError from '@/Components/InputError';
import GlassModal from '@/Components/GlassModal';
import { whatGoes } from '@/lib/closing';
import { useForm } from '@inertiajs/react';
import { CardTitle } from '@okjt/dashboard';
import { AlertTriangle, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import '@/Components/Dashboard/Facts.css';

export default function DeleteUserForm({ closing, className = '' }) {
    const goes = whatGoes(closing);
    const blocked = closing.blockers.length > 0;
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
                    <CardTitle className="card-head__title">Close Your Account</CardTitle>
                    <p className="card-head__text">{goes
                        ? `This deletes ${goes} for good. Download your guest list first if you want to keep it.`
                        : 'This deletes your account for good.'}
                        {closing.keeps && ' Records of what was paid stay, with your name and the number that paid.'}
                    </p>
                </div>
            </header>

            {blocked && (
                <div className="mb-6 text-sm">
                    <p>You can’t close it yet:</p>
                    <ul className="mt-2 list-disc pl-5">{closing.blockers.map((reason) => <li key={reason}>{reason}</li>)}</ul>
                </div>
            )}

            <PillButton variant="danger" icon={<Trash2 size={16} />} onClick={confirmUserDeletion} disabled={blocked}>
                Close Account
            </PillButton>

            <GlassModal
                isOpen={confirmingUserDeletion}
                onClose={closeModal}
                title="Close your account?"
                maxWidth="lg"
                footer={(
                    <>
                        <PillButton variant="ghost" onClick={closeModal}>
                            Cancel
                        </PillButton>
                        <PillButton variant="danger" type="submit" form="delete-account" icon={<AlertTriangle size={16} />} disabled={processing}>
                            Close Account
                        </PillButton>
                    </>
                )}
            >
                <form id="delete-account" onSubmit={deleteUser}>
                    <p className="mb-6 text-sm leading-relaxed">
                        {goes ? `${goes[0].toUpperCase()}${goes.slice(1)} will be deleted. ` : ''}This can’t be undone. Enter your password to confirm.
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
