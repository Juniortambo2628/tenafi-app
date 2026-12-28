import React, { useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { ErasureRequestForm } from '@okjt/site';
import PublicLayout from '@/Layouts/PublicLayout';
import { SectionWrapper, SectionHeader } from '@/Components/Welcome/layouts';
import './Policy.css';
import './DeleteMyDetails.css';

// What goes and what stays is App\Privacy\PersonEraser. TODO(legal review): these words.
const GOES = [
    'Your name, email, phone and birthday at every place where you used the WiFi',
    'Your visits in a reception’s visitor log, and your staff WiFi sign-ins',
    'Any form you sent us, like a sign-up or a call-back request',
    'Your guest account, if you have one',
];
const STAYS = [
    'The record of an extra you ordered, without your name or number.',
    'Our nightly backups, for up to 14 days. Then they’re replaced.',
    'What a place keeps outside TenaFi, like its booking system. Ask the place too.',
];

/**
 * "Delete my details" (/delete-my-details), for anyone, without an account:
 * the kit's form. The email we send comes back here to ask "is it you?".
 */
export default function DeleteMyDetails({ page, confirm, days, site = {}, seo = {} }) {
    const form = useRef(null);
    // The answer takes the form's place, which is taller: bring it into view.
    const send = async (values) => {
        try {
            return (await window.axios.post('/api/delete-my-details', values)).data;
        } finally {
            setTimeout(() => form.current?.scrollIntoView({ block: 'start' }), 50);
        }
    };

    return (
        <PublicLayout site={site} page={page} seo={seo} joinHref="/#paths" hasSections={false}>
            <SectionWrapper bg="white" padding="lg" className="policy-page">
                {confirm ? <Confirm {...confirm} /> : (
                    <>
                        <SectionHeader
                            title="Delete My Details"
                            subtitle={`Tell us the email or phone number you gave. We delete your details within ${days} days, and you don’t need an account to ask.`}
                        />
                        <div className="delete-details">
                            <div ref={form} className="delete-details__form">
                                <ErasureRequestForm
                                    submit={send}
                                    labels={{
                                        either: 'Give the email or phone number you used. If you used both, give both.',
                                        details: 'Anything that helps us find you, like the place you visited (optional)',
                                        send: 'Delete My Details',
                                    }}
                                />
                            </div>
                            <div className="delete-details__lists">
                                <h2>What Goes</h2>
                                <ul>{GOES.map((line) => <li key={line}>{line}</li>)}</ul>
                                <h2>What Stays</h2>
                                <ul>{STAYS.map((line) => <li key={line}>{line}</li>)}</ul>
                                <p>Do you run a place with TenaFi? Sign in and close your account from Settings instead.</p>
                            </div>
                        </div>
                    </>
                )}
            </SectionWrapper>
        </PublicLayout>
    );
}

/** The email's link: nothing is confirmed until the button is pressed. */
function Confirm({ action, done, due }) {
    const [sending, setSending] = useState(false);

    if (done) {
        return (
            <SectionHeader
                title={due ? 'Thank You, It’s Confirmed' : 'This Request Is Finished'}
                subtitle={due ? `We’ll delete your details by ${due}, and email you when it’s done.` : 'We’ve emailed you how it ended.'}
            />
        );
    }

    return (
        <div className="delete-details__confirm">
            <SectionHeader title="Delete Your Details?" subtitle="Press the button to tell us it’s you. We then delete everything we hold for your email address. This can’t be undone." />
            <button
                type="button"
                disabled={sending}
                className="delete-details__button"
                onClick={() => router.post(action, {}, { onStart: () => setSending(true), onFinish: () => setSending(false) })}
            >
                {sending ? 'One moment…' : 'Yes, Delete My Details'}
            </button>
        </div>
    );
}
