import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { motion } from 'framer-motion';
import {
    User,
    Mail,
    Lock,
    ArrowRight,
    Eye,
    EyeOff,
    ChevronLeft,
    Shield
} from 'lucide-react';
import CookiesConsent from '@/Components/CookiesConsent';
import TermsModal from '@/Components/TermsModal';
import AuthHero from '@/Components/Auth/AuthHero';
import './Register.css';
import BrandLogo from '@/Components/BrandLogo';

/** Making a login from the link in a property transfer email. */
export default function Register({ action, email, property }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        first_name: '',
        last_name: '',
        password: '',
        password_confirmation: '',
    });

    const [showPassword, setShowPassword] = useState(false);
    const [showTerms, setShowTerms] = useState(false);

    const submit = (e) => {
        e.preventDefault();
        post(action, {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    const toggleTerms = () => setShowTerms(true);

    return (
        <main className="register-root">
            <Head title="Create Account" />

            {/* Return to Home */}
            <Link
                href="/"
                className="register-back-link"
            >
                <ChevronLeft size={14} />
                Return to Home
            </Link>

            {/* Left Column: Register Form */}
            <div className="register-left">
                <div className="register-left-inner">
                    {/* Logo & Header */}
                    <div className="register-logo-section">
                        <BrandLogo className="register-logo-img" />
                        <div className="register-title-area">
                            <h1 className="register-title">Set up your account</h1>
                            <p className="register-subtitle">{property} is being handed to you. Choose a password, then accept or decline it.</p>
                        </div>
                    </div>

                    <form onSubmit={submit} className="register-form">
                        <div className="register-name-grid">
                            <div className="register-field-group">
                                <label htmlFor="register-first-name" className="register-label">First Name</label>
                                <div className="register-input-group">
                                    <div className="register-input-icon">
                                        <User size={16} />
                                    </div>
                                    <input
                                        id="register-first-name"
                                        type="text"
                                        value={data.first_name}
                                        onChange={(e) => setData('first_name', e.target.value)}
                                        className="register-input"
                                        placeholder="e.g. Jane"
                                        required
                                    />
                                </div>
                                {errors.first_name && <p className="register-error">{errors.first_name}</p>}
                            </div>
                            <div className="register-field-group">
                                <label htmlFor="register-last-name" className="register-label">Last Name</label>
                                <input
                                    id="register-last-name"
                                    type="text"
                                    value={data.last_name}
                                    onChange={(e) => setData('last_name', e.target.value)}
                                    className="register-input-no-icon"
                                    placeholder="e.g. Doe"
                                />
                                {errors.last_name && <p className="register-error">{errors.last_name}</p>}
                            </div>
                        </div>

                        <div className="register-field-group">
                            <label htmlFor="register-email" className="register-label">You Sign In With</label>
                            <div className="register-input-group">
                                <div className="register-input-icon">
                                    <Mail size={16} />
                                </div>
                                <input
                                    id="register-email"
                                    type="email"
                                    value={email}
                                    readOnly
                                    className="register-input"
                                />
                            </div>
                        </div>

                        <div className="register-field-group">
                            <label htmlFor="register-password" className="register-label">Password</label>
                            <div className="register-input-group">
                                <div className="register-input-icon">
                                    <Lock size={16} />
                                </div>
                                <input
                                    id="register-password"
                                    type={showPassword ? 'text' : 'password'}
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    className="register-input-password"
                                    required
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword(!showPassword)}
                                    className="register-password-toggle"
                                    aria-label={showPassword ? 'Hide the password' : 'Show the password'}
                                >
                                    {showPassword ? <EyeOff size={16} /> : <Eye size={16} />}
                                </button>
                            </div>
                        </div>

                        <div className="register-field-group">
                            <label htmlFor="register-password-confirmation" className="register-label">Confirm Password</label>
                            <input
                                id="register-password-confirmation"
                                type="password"
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                                className="register-input-confirm"
                                required
                            />
                        </div>
                        {errors.password && <p className="register-error">{errors.password}</p>}

                        <button
                            type="submit"
                            disabled={processing}
                            className="register-submit"
                        >
                            <div className="register-submit-inner">
                                Create Account
                                <ArrowRight size={16} />
                            </div>
                        </button>

                        <div className="register-bottom">
                            <p className="register-bottom-text">
                                Already a member? <Link href={route('login')} className="register-bottom-link">Sign in</Link>
                            </p>
                            <button
                                type="button"
                                onClick={toggleTerms}
                                className="register-terms-btn"
                            >
                                <Shield size={10} />
                                Privacy & Terms
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            {/* Right Column: Hero Image (Same as Login for consistency) */}
            <AuthHero />

            <TermsModal isOpen={showTerms} onClose={() => setShowTerms(false)} />
            <CookiesConsent />
        </main>
    );
}
