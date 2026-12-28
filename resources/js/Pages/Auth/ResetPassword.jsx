import React from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { motion } from 'framer-motion';
import { Lock, ArrowRight, Eye, EyeOff, ChevronLeft } from 'lucide-react';
import AuthHero from '@/Components/Auth/AuthHero';
import './ResetPassword.css';
import BrandLogo from '@/Components/BrandLogo';

/**
 * Also the invite page (InvitationController): with `invitation`, the
 * form posts to the signed invite URL and signs the new user in.
 */
export default function ResetPassword({ token, email, invitation = null }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        token: token,
        email: email,
        password: '',
        password_confirmation: '',
    });

    const welcome = invitation && !invitation.returning;
    const [showPassword, setShowPassword] = React.useState(false);

    const submit = (e) => {
        e.preventDefault();
        post(invitation ? invitation.action : route('password.store'), {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <main className="reset-root">
            <Head title={welcome ? 'Welcome to TenaFi' : 'Reset Password'} />

            {/* Return to Login */}
            <Link
                href={route('login')}
                className="reset-back-link"
            >
                <ChevronLeft size={14} />
                Back to Sign In
            </Link>

            {/* Left Column: Form */}
            <div className="reset-left">
                <div className="reset-left-inner">
                    {/* Logo & Header */}
                    <div className="reset-logo-section">
                        <BrandLogo className="reset-logo-img" />
                        <div className="reset-title-area">
                            <h1 className="reset-title">{welcome ? `Welcome, ${invitation.name}` : 'New Password'}</h1>
                            <p className="reset-subtitle">
                                {welcome
                                    ? 'Your TenaFi account is ready. Choose a password to sign in.'
                                    : 'Choose a new password. One you don’t use anywhere else.'}
                            </p>
                        </div>
                    </div>

                    <form onSubmit={submit} className="reset-form">
                        {/* Email (Hidden or Read-only usually in Laravel Breeze, but we'll show it as read-only) */}
                        <div className="reset-field-group-readonly">
                            <label htmlFor="reset-email" className="reset-label">{invitation ? 'You sign in with' : 'Email Address'}</label>
                            <input
                                id="reset-email"
                                type="text"
                                value={data.email}
                                readOnly
                                className="reset-input-readonly"
                            />
                        </div>

                        <div className="reset-field-group">
                            <label htmlFor="reset-password" className="reset-label">New Password</label>
                            <div className="reset-input-group">
                                <div className="reset-input-icon">
                                    <Lock size={16} />
                                </div>
                                <input
                                    id="reset-password"
                                    type={showPassword ? 'text' : 'password'}
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    className="reset-input"
                                    autoComplete="new-password"
                                    autoFocus
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword(!showPassword)}
                                    className="reset-password-toggle"
                                    aria-label={showPassword ? 'Hide the password' : 'Show the password'}
                                >
                                    {showPassword ? <EyeOff size={16} /> : <Eye size={16} />}
                                </button>
                            </div>
                            {errors.password && <p className="reset-error">{errors.password}</p>}
                        </div>

                        <div className="reset-field-group">
                            <label htmlFor="reset-password-confirmation" className="reset-label">Confirm Password</label>
                            <div className="reset-input-group">
                                <div className="reset-input-icon">
                                    <Lock size={16} />
                                </div>
                                <input
                                    id="reset-password-confirmation"
                                    type="password"
                                    value={data.password_confirmation}
                                    onChange={(e) => setData('password_confirmation', e.target.value)}
                                    className="reset-input-confirm"
                                    autoComplete="new-password"
                                />
                            </div>
                            {errors.password_confirmation && <p className="reset-error">{errors.password_confirmation}</p>}
                        </div>

                        <button
                            type="submit"
                            disabled={processing}
                            className="reset-submit"
                        >
                            <div className="reset-submit-inner">
                                {invitation ? 'Set password & sign in' : 'Reset Password'}
                                <ArrowRight size={16} />
                            </div>
                        </button>
                    </form>
                </div>
            </div>

            {/* Right Column: Hero Image */}
            <AuthHero />
        </main>
    );
}
