import React, { useState } from 'react';
import { useForm, router, usePage } from '@inertiajs/react';
import { CardTitle, FormGrid } from '@okjt/dashboard';
import '@/Components/Dashboard/Facts.css';
import './Edit.css';
import GlassCard from '@/Components/Dashboard/GlassCard';
import PillButton from '@/Components/Dashboard/PillButton';
import PageShell from '@/Layouts/PageShell';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
import { ArrowLeft, Cake, MapPin, Save, Sparkles, Star, Store, BadgeCheck, DoorOpen } from 'lucide-react';
import { T, useTerms } from '@/Components/Dashboard/Terms';
import { FormActions } from '@/Components/Forms/FormPrimitives';
import { TemplateThumb } from '@/Components/Properties/SplashEditor';
import { normalizeTemplate } from '@/Components/Properties/splashTemplates';
import { BRAND_COLORS } from '@/constants';
import { useConfirm } from '@/hooks/useConfirm';

// Which part a field is in, to open it when the server turns it down.
const PARTS = {
    review_requests_enabled: 'reviews', review_url: 'reviews', review_request_delay_hours: 'reviews', review_message: 'reviews', review_request_channel: 'reviews',
    offers: 'homepage', events: 'homepage', birthday_offer: 'birthday',
    staff_ssid: 'staff', staff_email_domain: 'staff', visitor_log: 'visitors',
};

export default function PropertyEdit({ property, reviewDefaults = {}, reviewStats = {}, reviewEmails = null, reviewChannelNow = 'whatsapp', venueUrl = null, staffWifiEnabled = false, visitorLogEnabled = false, asksBirthday = false }) {
    const { confirm, ConfirmDialogEl } = useConfirm();
    const t = useTerms();
    // Occupancy alerts are for rentals only.
    const { account } = usePage().props.auth || {};
    const isRentals = !account || account.type === 'host';
    const { data, setData, post, processing, errors, isDirty } = useForm({
        name: property.name || '',
        address: property.address || '',
        wifi_ssid: property.wifi_ssid || '',
        occupancy_threshold: property.occupancy_threshold || 20,
        review_requests_enabled: !!property.review_requests_enabled,
        review_url: property.review_url || '',
        review_request_delay_hours: property.review_request_delay_hours || 24,
        review_message: property.review_message || '',
        review_request_channel: property.review_request_channel || 'whatsapp',
        offers: property.offers || '',
        events: property.events || '',
        birthday_offer: property.birthday_offer || '',
        staff_ssid: property.staff_ssid || '',
        staff_email_domain: property.staff_email_domain || '',
        visitor_log: !!property.visitor_log,
        _method: 'patch',
    });

    // A thank-you and review request to every guest not yet asked (the saved settings).
    const askEveryone = async () => {
        const ok = await confirm({
            title: 'Ask everyone so far',
            message: `Send a thank-you and review request to ${reviewEmails.waiting} ${reviewEmails.waiting === 1 ? 'guest' : 'guests'} now? Each guest is only ever asked once.`,
            confirmLabel: 'Send now',
        });
        if (ok) router.post(route('host.properties.review-requests', property.id), {}, { preserveScroll: true });
    };

    const submit = (e) => {
        e.preventDefault();
        post(route('host.properties.update', property.id), {
            forceFormData: true,
            onError: (wrong) => setView(PARTS[Object.keys(wrong)[0]] ?? 'basics'),
        });
    };

    // One form in parts: Save keeps them all, and a part with something to fix opens.
    const sections = [
        { id: 'basics', label: 'Details', icon: <MapPin size={14} /> },
        { id: 'splash', label: 'Splash page', icon: <Sparkles size={14} /> },
        { id: 'reviews', label: 'Review requests', icon: <Star size={14} /> },
        venueUrl && { id: 'homepage', label: 'Customer homepage', icon: <Store size={14} /> },
        account?.type !== 'event' && { id: 'birthday', label: 'Birthday treat', icon: <Cake size={14} /> },
        staffWifiEnabled && !isRentals && { id: 'staff', label: 'Staff WiFi', icon: <BadgeCheck size={14} /> },
        visitorLogEnabled && !isRentals && { id: 'visitors', label: 'Visitor log', icon: <DoorOpen size={14} /> },
    ].filter(Boolean);
    const [view, setView] = useState('basics');

    const breadcrumbs = [
        { label: 'WiFi Access', href: route('host.properties.index') },
        { label: property.name, href: route('host.properties.show', property.id) },
        { label: 'Edit' },
    ];

    return (
        <PageShell
            headTitle={`Edit ${property.name}`}
                title={property.name}
                breadcrumbs={breadcrumbs}
                actions={[
                    { label: 'Cancel', icon: <ArrowLeft size={16} />, href: route('host.properties.show', property.id) },
                ]}
        >

            <ViewSwitcher label="Settings" views={sections} value={view} onChange={setView} />

            <form onSubmit={submit}>
                <GlassCard padding="p-6">
                    {view === 'basics' && (
                        <div className="host-properties-edit-section">
                            <div>
                                <CardTitle className="card-head__title">{`${t('Property')} details`}</CardTitle>
                                <p className="card-head__text">Its name, address and WiFi network.</p>
                            </div>
                            <div>
                                <label htmlFor="f-property-name" className="form-field__label"><T>Property Name</T></label>
                                <input id="f-property-name"
                                    type="text"
                                    className="form-input"
                                    value={data.name}
                                    onChange={e => setData('name', e.target.value)}
                                />
                                {errors.name && <p className="input-error mt-1.5">{errors.name}</p>}
                            </div>

                            <div>
                                <label htmlFor="f-address" className="form-field__label">Address</label>
                                <textarea id="f-address"
                                    rows="2"
                                    className="form-textarea"
                                    value={data.address}
                                    onChange={e => setData('address', e.target.value)}
                                />
                            </div>

                            <div className="host-properties-edit-grid">
                                <div>
                                    <label htmlFor="f-wifi-ssid" className="form-field__label">WiFi SSID</label>
                                    <input id="f-wifi-ssid"
                                        type="text"
                                        className="form-input"
                                        value={data.wifi_ssid}
                                        onChange={e => setData('wifi_ssid', e.target.value)}
                                    />
                                </div>
                                {isRentals && <div>
                                    <label htmlFor="f-occupancy-limit" className="form-field__label">Occupancy Limit</label>
                                    <input id="f-occupancy-limit"
                                        type="number"
                                        className="form-input"
                                        value={data.occupancy_threshold}
                                        onChange={e => setData('occupancy_threshold', e.target.value)}
                                    />
                                </div>}
                            </div>
                        </div>
                    )}

                    {view === 'splash' && (
                        <div className="host-properties-edit-section">
                            <div>
                                <CardTitle className="card-head__title">Guest Splash Page</CardTitle>
                                <p className="card-head__text">What people see when they join the WiFi.</p>
                            </div>
                            <div className="host-properties-edit-splash">
                                <TemplateThumb template={normalizeTemplate(property.branding_json?.template)} accent={property.branding_json?.accent || BRAND_COLORS.primary} />
                                <div>
                                    <p className="host-properties-edit-section-title"><Sparkles size={14} /> Guest splash page</p>
                                    <p className="host-properties-edit-hint">
                                        Template, photos, welcome note, house rules, emergency numbers, local picks, reviews, offers and cross-sell cards, with a live preview.
                                    </p>
                                </div>
                                <PillButton variant="primary" onClick={() => router.get(route('host.properties.splash', property.id))}>Open Splash Studio</PillButton>
                            </div>
                        </div>
                    )}

                    {view === 'reviews' && (
                        <div className="host-properties-edit-section">
                            <div>
                                <CardTitle className="card-head__title">Thank-You and Review Request</CardTitle>
                                <p className="card-head__text">{reviewEmails
                                ? "After check-out (or a guest's last WiFi visit), TenaFi thanks them the way you choose below and links to your review page."
                                : "After check-out (or a guest's last WiFi visit), TenaFi thanks them on WhatsApp, or by SMS if WhatsApp can't reach them, and links to your review page."}{' '}
                            Each guest is asked once.
                            {reviewStats.requested > 0 && ` So far: ${reviewStats.requested} asked, ${reviewStats.clicked} opened the link.`}</p>
                                {reviewChannelNow !== 'whatsapp' && property.review_request_channel !== 'email' && !(reviewChannelNow === 'both') && (
                                    <p className="card-head__text mt-2" role="status">
                                        <strong>WhatsApp and SMS aren’t set up yet.</strong>{' '}
                                        {reviewChannelNow === 'email'
                                            ? 'Until they are, guests with an email address are asked by email, and nobody else is.'
                                            : 'Until they are, no guest is asked.'}
                                    </p>
                                )}
                            </div>
                            <label className="host-properties-edit-toggle">
                                <input
                                    type="checkbox"
                                    checked={data.review_requests_enabled}
                                    onChange={e => setData('review_requests_enabled', e.target.checked)}
                                />
                                <span>Send review requests automatically</span>
                            </label>

                            <FormGrid>
                            <div>
                                <label htmlFor="f-google-review-link" className="form-field__label">Google review link</label>
                                <input id="f-google-review-link"
                                    type="url"
                                    className="form-input"
                                    placeholder="https://g.page/r/..."
                                    value={data.review_url}
                                    onChange={e => setData('review_url', e.target.value)}
                                />
                                {errors.review_url && <p className="input-error mt-1.5">{errors.review_url}</p>}
                            </div>

                            <div>
                                <label htmlFor="f-send-after-hours" className="form-field__label">Send after (hours)</label>
                                <input id="f-send-after-hours"
                                    type="number"
                                    min="1"
                                    max="168"
                                    className="form-input"
                                    value={data.review_request_delay_hours}
                                    onChange={e => setData('review_request_delay_hours', e.target.value)}
                                />
                                {errors.review_request_delay_hours && <p className="input-error mt-1.5">{errors.review_request_delay_hours}</p>}
                            </div>

                            {reviewEmails && (
                                    <div>
                                        <label className="form-field__label" htmlFor="review_request_channel">Send by</label>
                                        <select
                                            id="review_request_channel"
                                            className="form-input"
                                            value={data.review_request_channel}
                                            onChange={e => setData('review_request_channel', e.target.value)}
                                        >
                                            <option value="whatsapp">WhatsApp (SMS if WhatsApp can't reach them)</option>
                                            <option value="email">Email, in your name, logo and colour</option>
                                            <option value="both">Email if they gave one, otherwise WhatsApp</option>
                                        </select>
                                        <p className="host-properties-edit-hint">
                                            By email, your message (without the link) sits under your logo, and the link becomes a “Leave a Google review” button.
                                        </p>
                                        {errors.review_request_channel && <p className="input-error mt-1.5">{errors.review_request_channel}</p>}
                                    </div>
                            )}

                            <div>
                                <label htmlFor="f-message" className="form-field__label">Message</label>
                                <textarea id="f-message"
                                    rows="3"
                                    className="form-textarea"
                                    placeholder={reviewDefaults.message}
                                    value={data.review_message}
                                    onChange={e => setData('review_message', e.target.value)}
                                />
                                <p className="host-properties-edit-hint">
                                    Leave empty to use the message shown. Placeholders: {'{guest_name}'}, {'{property_name}'}, {'{review_link}'}.
                                </p>
                                {errors.review_message && <p className="input-error mt-1.5">{errors.review_message}</p>}
                            </div>
                            </FormGrid>

                            {reviewEmails?.canSend && (
                                <div className="host-properties-edit-ask">
                                    <p className="host-properties-edit-hint">
                                        {reviewEmails.waiting > 0
                                            ? <>{reviewEmails.waiting} {reviewEmails.waiting === 1 ? 'guest has' : 'guests have'} not been asked yet, including people who came before review requests were on.</>
                                            : 'Everyone who can be asked has been asked.'}
                                        {isDirty && ' Save your changes first.'}
                                    </p>
                                    <PillButton
                                        variant="secondary"
                                        onClick={askEveryone}
                                        disabled={!reviewEmails.waiting || isDirty || !property.review_url}
                                    >
                                        Ask everyone so far
                                    </PillButton>
                                </div>
                            )}
                        </div>
                    )}

                    {view === 'homepage' && venueUrl && (
                        <div className="host-properties-edit-section">
                            <div>
                                <CardTitle className="card-head__title">Customer Homepage</CardTitle>
                                <p className="card-head__text">Customers see this right after connecting: your menu (active amenities), offers and events.{' '}
                            <a href={venueUrl} target="_blank" rel="noopener" className="underline">Preview it</a>.</p>
                            </div>
                            {[
                                ['offers', 'Offers', 'One per line, e.g. 2-for-1 cappuccinos before 10am'],
                                ['events', 'Events', 'One per line, e.g. Live music, Friday 7pm'],
                            ].map(([key, label, placeholder]) => (
                                <div key={key}>
                                    <label htmlFor="f-field" className="form-field__label">{label}</label>
                                    <textarea id="f-field"
                                        rows="3"
                                        className="form-textarea"
                                        placeholder={placeholder}
                                        value={data[key]}
                                        onChange={e => setData(key, e.target.value)}
                                    />
                                    {errors[key] && <p className="input-error mt-1.5">{errors[key]}</p>}
                                </div>
                            ))}
                        </div>
                    )}

                    {view === 'birthday' && (
                        <div className="host-properties-edit-section">
                            <div>
                                <CardTitle className="card-head__title">Birthday treat</CardTitle>
                                <p className="card-head__text">Sent once a year, on the morning of their birthday, to {t('guests')} who gave their birthday and said yes to offers. By WhatsApp or SMS, or by email if those can’t reach them.</p>
                            </div>
                            <div>
                                <label htmlFor="f-birthday-offer" className="form-field__label">Message</label>
                                <textarea id="f-birthday-offer"
                                    rows="3"
                                    className="form-textarea"
                                    placeholder={isRentals
                                        ? 'Happy birthday {guest_name}! Enjoy 10% off your next stay at {property_name}, any time this year.'
                                        : 'Happy birthday {guest_name}! Show this for a free slice of cake at {property_name} this week.'}
                                    value={data.birthday_offer}
                                    onChange={e => setData('birthday_offer', e.target.value)}
                                />
                                {errors.birthday_offer && <p className="input-error mt-1.5">{errors.birthday_offer}</p>}
                            </div>
                            <p className="host-properties-edit-hint">
                                Leave it empty to turn birthday treats off. {data.birthday_offer && !asksBirthday && <strong>Your WiFi page doesn’t ask for a birthday yet: switch it on in the Splash Studio, under Sign-up form. </strong>}
                                Part of the Growth plan.
                            </p>
                        </div>
                    )}

                    {view === 'staff' && staffWifiEnabled && !isRentals && (
                        <div className="host-properties-edit-section">
                            <div>
                                <CardTitle className="card-head__title">Staff WiFi</CardTitle>
                                <p className="card-head__text">If your team has its own network here, name it below. People joining it see a short staff sign-in (name and work email or staff ID) instead of the customer page, and never get marketing messages.</p>
                            </div>
                            <div className="host-properties-edit-grid">
                                <div>
                                    <label htmlFor="f-staff-network-name-ssid" className="form-field__label">Staff network name (SSID)</label>
                                    <input id="f-staff-network-name-ssid"
                                        type="text"
                                        className="form-input"
                                        placeholder="e.g. Acme-Staff"
                                        value={data.staff_ssid}
                                        onChange={e => setData('staff_ssid', e.target.value)}
                                    />
                                    {errors.staff_ssid && <p className="input-error mt-1.5">{errors.staff_ssid}</p>}
                                </div>
                                <div>
                                    <label htmlFor="f-work-email-domain-optional" className="form-field__label">Work email domain (optional)</label>
                                    <input id="f-work-email-domain-optional"
                                        type="text"
                                        className="form-input"
                                        placeholder="e.g. acme.co.ke"
                                        value={data.staff_email_domain}
                                        onChange={e => setData('staff_email_domain', e.target.value)}
                                    />
                                    {errors.staff_email_domain && <p className="input-error mt-1.5">{errors.staff_email_domain}</p>}
                                </div>
                            </div>
                            <p className="host-properties-edit-hint">
                                With a domain set, only addresses ending in it can sign in to the staff network.
                            </p>
                        </div>
                    )}

                    {view === 'visitors' && visitorLogEnabled && !isRentals && (
                        <div className="host-properties-edit-section">
                            <div>
                                <CardTitle className="card-head__title">Reception Visitor Log</CardTitle>
                                <p className="card-head__text">Visitors who sign in to the WiFi here are also asked who they're here to see, and each visit goes in your visitor log (Visitors in the menu), where reception can add walk-ins and sign people out.</p>
                            </div>
                            <label className="host-properties-edit-toggle">
                                <input
                                    type="checkbox"
                                    checked={data.visitor_log}
                                    onChange={e => setData('visitor_log', e.target.checked)}
                                />
                                <span>Keep a visitor log at this site</span>
                            </label>
                        </div>
                    )}

                    <FormActions>
                        <PillButton icon={<Save size={16} />} disabled={processing}>Save Changes</PillButton>
                    </FormActions>
                </GlassCard>
            </form>
            {ConfirmDialogEl}
        </PageShell>
    );
}
