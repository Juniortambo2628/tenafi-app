import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { motion } from 'framer-motion';
import { Shield, ArrowRight, ChevronLeft } from 'lucide-react';
import './TwoFactorChallenge.css';
import BrandLogo from '@/Components/BrandLogo';

export default function TwoFactorChallenge({ email }) {
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        code: '',
    });

    // Without their phone: one of the recovery codes they saved instead.
    const [recovery, setRecovery] = useState(false);
    const ready = recovery ? data.code.replace(/[\s-]/g, '').length === 10 : data.code.length === 6;

    const submit = (e) => {
        e.preventDefault();
        post(route('two-factor.verify'));
    };

    return (
        <main className="twofa-root">
            <Head title="Two-Factor Authentication" />

            {/* Return to Login */}
            <Link
                href={route('login')}
                className="twofa-back-link"
            >
                <ChevronLeft size={14} />
                Back to Sign In
            </Link>

            {/* Left Column: 2FA Form */}
            <div className="twofa-left">
                <div className="twofa-left-inner">
                    {/* Logo & Header */}
                    <div className="twofa-logo-section">
                        <div className="twofa-logo-icon">
                            <Shield size={24} className="text-white" />
                        </div>
                        <div className="twofa-title-area">
                            <h1 className="twofa-title">Verify it's you</h1>
                            <p className="twofa-subtitle">
                                {recovery
                                    ? 'Enter one of the recovery codes you saved when you turned on two-factor sign-in. Each works once.'
                                    : 'Enter the 6-digit code from your authenticator app to complete sign in.'}
                            </p>
                        </div>
                    </div>

                    {email && (
                        <div className="twofa-email-box">
                            <p className="twofa-email-label">Signing in as</p>
                            <p className="twofa-email-value">{email}</p>
                        </div>
                    )}

                    <form onSubmit={submit} className="twofa-form">
                        <div className="twofa-field-group">
                            <label htmlFor="twofa-code" className="twofa-label">{recovery ? 'Recovery Code' : 'Verification Code'}</label>
                            <input
                                key={recovery ? 'recovery' : 'app'}
                                id="twofa-code"
                                type="text"
                                inputMode={recovery ? 'text' : 'numeric'}
                                maxLength={recovery ? 20 : 6}
                                value={data.code}
                                onChange={(e) => setData('code', recovery ? e.target.value.toUpperCase() : e.target.value.replace(/\D/g, '').slice(0, 6))}
                                className={`twofa-input ${recovery ? 'is-recovery' : ''}`}
                                placeholder={recovery ? '' : '000000'}
                                autoFocus
                                autoComplete={recovery ? 'off' : 'one-time-code'}
                            />
                            {errors.code && <p className="twofa-error">{errors.code}</p>}
                        </div>

                        <button
                            type="submit"
                            disabled={processing || !ready}
                            className="twofa-submit"
                        >
                            <div className="twofa-submit-inner">
                                {processing ? 'Verifying...' : 'Verify & Continue'}
                                <ArrowRight size={16} />
                            </div>
                        </button>

                        <p className="twofa-help-text">
                            {recovery ? 'Have your phone?' : 'Don’t have your phone?'}{' '}
                            <button type="button" className="twofa-help-link" onClick={() => { setRecovery(!recovery); setData('code', ''); clearErrors(); }}>
                                {recovery ? 'Use the app’s code' : 'Use a recovery code'}
                            </button>
                        </p>
                    </form>
                </div>
            </div>

            {/* Right Column: Hero Image */}
            <div className="twofa-right">
                <div className="twofa-right-inner">
                    <img
                        src="https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?auto=format&fit=crop&q=80&w=2000"
                        alt="Security First"
                        className="twofa-right-img"
                    />
                    <div className="twofa-right-gradient" />

                    <div className="twofa-right-bottom">
                        <BrandLogo variant="footer" className="twofa-right-logo" />
                        <h2 className="twofa-right-title">Extra secure.</h2>
                        <p className="twofa-right-desc">
                            Two-factor authentication adds an extra layer of protection to ensure only you can access your account.
                        </p>
                    </div>
                </div>
            </div>
        </main>
    );
}
