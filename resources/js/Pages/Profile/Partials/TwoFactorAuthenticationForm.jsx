import React, { useEffect, useState } from 'react';
import { Copy, Check } from 'lucide-react';
import { router } from '@inertiajs/react';
import { CardTitle } from '@okjt/dashboard';
import { motion } from 'framer-motion';
import { notify } from '@/Components/Toast';
import '@/Components/Dashboard/Facts.css';
import PillButton from '@/Components/Dashboard/PillButton';
import { SwitchField } from '@/Components/Forms/FormPrimitives';
import './TwoFactorAuthenticationForm.css';

export default function TwoFactorAuthenticationForm({
    className = '',
    enabled = false,
    required = false,
    secret = null,
    qrCodeUrl = null,
    recoveryCodes = null,
}) {
    const [showConfirm, setShowConfirm] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [code, setCode] = useState('');
    const [showRecovery, setShowRecovery] = useState(false);
    const [copied, setCopied] = useState(false);

    const toggle2FA = () => {
        if (!enabled) {
            setShowConfirm(true);
        } else {
            setProcessing(true);
            router.post(route('profile.two-factor.disable'), {}, {
                preserveScroll: true,
                onFinish: () => setProcessing(false),
                onSuccess: () => notify.success('Two-factor authentication disabled'),
                onError: () => notify.error('Failed to disable two-factor authentication'),
            });
        }
    };

    const confirmSetup = () => {
        if (code.length !== 6) {
            notify.error('Please enter a 6-digit verification code.');
            return;
        }
        setProcessing(true);
        // A wrong code keeps the set-up open; what's wrong is said by app.jsx.
        router.post(route('profile.two-factor.confirm'), { code }, {
            preserveScroll: true,
            onFinish: () => {
                setProcessing(false);
                setCode('');
            },
            onSuccess: () => {
                setShowConfirm(false);
                setShowRecovery(true);
                notify.success('Two-factor sign-in is on. Save your recovery codes.');
            },
        });
    };

    const copyRecoveryCodes = () => {
        if (recoveryCodes) {
            navigator.clipboard.writeText(recoveryCodes.join('\n'));
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        }
    };

    // The code is drawn here, in the browser: the secret in it never goes to another site.
    const [qrImage, setQrImage] = useState(null);
    useEffect(() => {
        if (!showConfirm || !qrCodeUrl) return undefined;
        let live = true;
        import('qrcode').then((QRCode) => QRCode.toDataURL(qrCodeUrl, { width: 320, margin: 0 }))
            .then((image) => { if (live) setQrImage(image); })
            .catch(() => {});
        return () => { live = false; };
    }, [showConfirm, qrCodeUrl]);

    return (
        <section className={className}>
            <header className="card-head">
                <div>
                    <CardTitle className="card-head__title">Two-Factor Sign-in</CardTitle>
                    <p className="card-head__text">A code from your phone as well as your password when you sign in.</p>
                </div>
            </header>

            <div className="twofa-content">
                {required && enabled ? (
                    <p className="card-head__text">It’s on. Admins need it, so it can’t be turned off.</p>
                ) : (
                    <SwitchField
                        label={enabled ? 'On' : 'Off'}
                        description={enabled ? 'Your account asks for a code when you sign in.' : required ? 'Admins need it. Turn it on to carry on.' : 'Turn it on to make your account safer.'}
                        checked={enabled}
                        onChange={() => { if (!processing) toggle2FA(); }}
                    />
                )}

                {showConfirm && secret && (
                    <motion.div
                        initial={{ opacity: 0, y: 10 }}
                        animate={{ opacity: 1, y: 0 }}
                        className="twofa-setup-card"
                    >
                        <div className="twofa-setup-header">
                            <h3 className="twofa-setup-title">Set It Up</h3>
                            <p className="twofa-setup-desc">Scan this QR code with your authenticator app.</p>
                        </div>

                        {qrImage && (
                            <div className="twofa-qr-container">
                                <img src={qrImage} alt="QR code for your authenticator app" className="h-40 w-40" />
                            </div>
                        )}

                        <div className="twofa-manual-secret">
                            <p className="twofa-manual-label">Or enter this key manually:</p>
                            <code className="twofa-manual-code">{secret}</code>
                        </div>

                        <div className="twofa-verification">
                            <div className="twofa-verification-field">
                                <label htmlFor="twofa-code" className="form-field__label">Verification Code</label>
                                <input
                                    id="twofa-code"
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    type="text"
                                    placeholder="000 000"
                                    value={code}
                                    onChange={(e) => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))}
                                    className="form-input text-center text-xl tracking-[0.3em]"
                                    autoFocus
                                />
                            </div>

                            <div className="twofa-setup-actions">
                                <PillButton variant="ghost" onClick={() => { setShowConfirm(false); setCode(''); }}>Cancel</PillButton>
                                <PillButton onClick={confirmSetup} processing={processing} disabled={code.length !== 6}>Verify and Turn On</PillButton>
                            </div>
                        </div>
                    </motion.div>
                )}

                {enabled && recoveryCodes && (
                    <div className="twofa-recovery-section">
                        <button
                            onClick={() => setShowRecovery(!showRecovery)}
                            className="twofa-recovery-toggle"
                        >
                            {showRecovery ? 'Hide' : 'Show'} Recovery Codes
                        </button>
                        {showRecovery && (
                            <motion.div
                                initial={{ opacity: 0, height: 0 }}
                                animate={{ opacity: 1, height: 'auto' }}
                                className="twofa-recovery-card"
                            >
                                <div className="twofa-recovery-header">
                                    <p className="twofa-recovery-desc">
                                        Save these somewhere safe. If you lose your phone, one of them signs you in instead of the code. Each works once.
                                    </p>
                                    <button onClick={copyRecoveryCodes} className="twofa-recovery-copy">
                                        {copied ? <Check size={14} /> : <Copy size={14} />}
                                        {copied ? 'Copied' : 'Copy'}
                                    </button>
                                </div>
                                <div className="twofa-recovery-grid">
                                    {recoveryCodes.map((rc, i) => (
                                        <code key={i} className="twofa-recovery-code">{rc}</code>
                                    ))}
                                </div>
                            </motion.div>
                        )}
                    </div>
                )}
            </div>
        </section>
    );
}
