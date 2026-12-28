import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, Clock } from 'lucide-react';
import AuthHero from '@/Components/Auth/AuthHero';
import BrandLogo from '@/Components/BrandLogo';
import PillButton from '@/Components/Dashboard/PillButton';
import './VerifyEmail.css';

/** For someone with a login but no account behind it yet. */
export default function NotSetUp({ name }) {
    return (
        <main className="verify-root">
            <Head title="Almost There" />

            <Link href="/" className="verify-back-link">
                <ChevronLeft size={14} />
                Return to Home
            </Link>

            <div className="verify-left">
                <div className="verify-left-inner">
                    <div className="verify-logo-section">
                        <BrandLogo className="verify-logo-img" />
                    </div>
                    <div className="verify-icon-wrapper">
                        <Clock size={32} className="verify-icon" />
                    </div>
                    <div className="verify-title-area">
                        <h1 className="verify-title">Almost there{name ? `, ${name}` : ''}</h1>
                        <p className="verify-subtitle">
                            Your login works, but there’s no account behind it yet. If you’ve signed up, we’ll be in touch to set it up.
                            If you haven’t, tell us about your place.
                        </p>
                    </div>
                    <div className="verify-form">
                        <PillButton variant="primary" href="/hosts#join" className="w-full">Tell Us About Your Place</PillButton>
                        <Link href={route('logout')} method="post" as="button" className="verify-logout-link">Sign out</Link>
                    </div>
                </div>
            </div>

            <AuthHero />
        </main>
    );
}
