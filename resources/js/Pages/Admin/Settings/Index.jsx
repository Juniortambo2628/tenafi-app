import React, { useState, useEffect, useCallback, lazy, Suspense } from 'react';
import { Link, useForm, router } from '@inertiajs/react';
import { FormGrid, FormSections } from '@okjt/dashboard';
import PageShell from '@/Layouts/PageShell';
import CardTabs from '@/Components/Dashboard/CardTabs';
import Facts, { Rows, TitledCard } from '@/Components/Dashboard/Facts';
import StatusBadge from '@/Components/Dashboard/StatusBadge';
import ViewSwitcher from '@/Components/Dashboard/ViewSwitcher';
const EmailPreview = lazy(() => import('@/Components/Admin/EmailPreview'));
import GlassModal from '@/Components/GlassModal';
import { FormField, TextInput, Select, SwitchField } from '@/Components/Forms/FormPrimitives';
import { Eye, FileText, Globe, Mail, Palette, Save, Send, Settings, Shield, ShieldCheck, ToggleRight, UserPlus } from 'lucide-react';
import { notify } from '@/Components/Toast';
import { safeRoute } from '@/lib/route';
import { useConfirm } from '@/hooks/useConfirm';
import EmailTemplateEditor from '@/Components/Admin/EmailTemplateEditor';
import './Index.css';
import BrandAssets from '@/Components/Admin/BrandAssets';
import { BRAND_COLORS } from '@/constants';

function debounce(func, wait) {
    let timeout;
    return (...args) => {
        clearTimeout(timeout);
        timeout = setTimeout(() => func(...args), wait);
    };
}

const EMAIL_TEMPLATES = [
    {
        id: 'welcome',
        name: 'Welcome',
        subjectKey: 'welcome_email_subject',
        headingKey: 'welcome_email_heading',
        bodyKey: 'welcome_email_body',
        subjectPlaceholder: 'Welcome to TenaFi',
        headingPlaceholder: 'Welcome home, {name}.',
        bodyPlaceholder: 'Customize the welcome message...',
        variables: [
            { key: 'First Name', label: 'First Name', description: 'Recipient first name' },
            { key: 'Last Name', label: 'Last Name', description: 'Recipient last name' },
            { key: 'Email', label: 'Email', description: 'Recipient email' },
            { key: 'Business Name', label: 'Business Name', description: 'Your business name' },
            { key: 'Login URL', label: 'Login URL', description: 'Link to login page' },
        ],
    },
    {
        id: 'receipt',
        name: 'Payment Receipt',
        headingKey: 'receipt_email_heading',
        bodyKey: 'receipt_email_body',
        headingPlaceholder: 'Payment Received.',
        bodyPlaceholder: 'Customize the receipt message...',
        variables: [
            { key: 'Name', label: 'Name', description: 'Recipient name' },
            { key: 'Amount', label: 'Amount', description: 'Payment amount' },
            { key: 'Transaction ID', label: 'Transaction ID', description: 'Transaction reference' },
            { key: 'Date', label: 'Date', description: 'Payment date' },
            { key: 'Plan Name', label: 'Plan Name', description: 'Subscription plan' },
            { key: 'Business Name', label: 'Business Name', description: 'Your business name' },
        ],
    },
    {
        id: 'reset',
        name: 'Password Reset',
        headingKey: 'forgot_password_email_heading',
        bodyKey: 'forgot_password_email_body',
        headingPlaceholder: 'Reset Request.',
        bodyPlaceholder: 'Customize the reset instructions...',
        variables: [
            { key: 'Name', label: 'Name', description: 'Recipient name' },
            { key: 'Reset URL', label: 'Reset URL', description: 'Password reset link' },
            { key: 'Business Name', label: 'Business Name', description: 'Your business name' },
        ],
    },
    {
        id: 'waitlist_confirmation',
        name: 'Waitlist Confirmation',
        subjectKey: 'waitlist_confirmation_subject',
        headingKey: 'waitlist_confirmation_heading',
        bodyKey: 'waitlist_confirmation_body',
        subjectPlaceholder: "You're on the TenaFi waitlist!",
        headingPlaceholder: "You're on the list!",
        bodyPlaceholder: 'Customize the confirmation message...',
        variables: [
            { key: 'First Name', label: 'First Name', description: 'Recipient first name' },
            { key: 'Last Name', label: 'Last Name', description: 'Recipient last name' },
            { key: 'Email', label: 'Email', description: 'Recipient email' },
            { key: 'Property Type', label: 'Property Type', description: 'Their property type' },
            { key: 'Units', label: 'Units', description: 'Number of units' },
            { key: 'Primary Platform', label: 'Primary Platform', description: 'Their booking platform' },
            { key: 'Biggest Challenge', label: 'Biggest Challenge', description: 'Their biggest challenge' },
            { key: 'Business Name', label: 'Business Name', description: 'Your business name' },
        ],
    },
    {
        id: 'contact_enquiry',
        name: 'Contact Enquiry',
        headingKey: 'contact_enquiry_heading',
        bodyKey: 'contact_enquiry_body',
        headingPlaceholder: 'New contact enquiry',
        bodyPlaceholder: 'Leave blank to use the default layout, or write a custom body...',
        variables: [
            { key: 'Name', label: 'Sender Name', description: 'Name from the form' },
            { key: 'Email', label: 'Sender Email', description: 'Reply-to address' },
            { key: 'Subject', label: 'Subject', description: 'Subject line the sender chose' },
            { key: 'Message', label: 'Message', description: 'The visitor message' },
            { key: 'Business Name', label: 'Business Name', description: 'Your business name' },
        ],
    },
];

const VIEWS = [
    { id: 'general', label: 'General', icon: <Settings size={16} /> },
    { id: 'signups', label: 'Sign-ups', icon: <UserPlus size={16} /> },
    { id: 'public', label: 'Public pages', icon: <Globe size={16} /> },
    { id: 'features', label: 'Features', icon: <ToggleRight size={16} /> },
    { id: 'billing', label: 'Billing', icon: <Shield size={16} /> },
    { id: 'admins', label: 'Admin sign-in', icon: <ShieldCheck size={16} /> },
    { id: 'logos', label: 'Logos and colours', icon: <Palette size={16} /> },
    { id: 'templates', label: 'Email templates', icon: <Mail size={16} /> },
    { id: 'test', label: 'Preview and test', icon: <Send size={16} /> },
];

// The switches: what each turns on, said next to it (App\Models\Setting keys).
const SWITCHES = {
    site: [
        { key: 'maintenance_mode', title: 'Maintenance Mode', text: 'Closes the public site and the host, staff and guest pages with a “back soon” page. Admins can still sign in at /login and use everything. WiFi sign-in, M-Pesa results and unsubscribe links keep working.' },
    ],
    signups: [
        { key: 'signup_welcome_email_enabled', title: 'New sign-up email', text: "People who sign up on /hosts or /business get “Welcome to TenaFi.” instead of “You're on the list!”. Send yourself the “Welcome to TenaFi (new sign-up email)” test (Branding → Preview & Test) first." },
    ],
    public: [
        { key: 'v2_live', title: 'V2 design on the live site', text: '/, /hosts, /business and /events show the v2 pages (/v2 links redirect there). Untick to bring back the previous design.' },
        { key: 'v2_pages_enabled', title: 'V2 public pages', text: 'Open the new design at /v2 to everyone (admins can always preview it). Never shown to search engines.' },
        { key: 'pricing_page_enabled', title: 'Pricing page', text: "Show /pricing (TenaFi Lite, Pro and Outdoor, and the two ways to pay) to everyone, and link to it from each page's pricing. Admins can always preview it. Prices are edited in Public Pages → Devices & pricing." },
        { key: 'v2_dark_mode_enabled', title: 'Dark mode on the public pages', text: 'A light/dark switch in the top bar of /, /hosts, /business, /events and /pricing, and dark pages for visitors whose phone or computer is set to dark. Admins can always try it. The dashboard keeps its own setting.' },
        { key: 'demo_enabled', title: 'Live demo', text: '/demo and the homepage “Try it yourself” section (nothing visitors type is saved)' },
        { key: 'callbacks_enabled', title: '“Get a call back” form on the homepage', text: 'Leads go to Sign-ups, with the usual alerts' },
    ],
    accounts: [
        { key: 'event_accounts_enabled', title: 'Event accounts', text: "Event enquiries become event accounts (attendees and venues) instead of business accounts. Also removes the site's “Coming soon” badges on the event features (sponsors, extra question, attendee lists)" },
        { key: 'teams_enabled', title: 'Teams', text: 'Account owners can invite managers and staff, each with their own login and sites' },
        { key: 'property_transfers_enabled', title: 'Property transfers', text: 'Owners can hand a property, with its WiFi page, devices and guest list, to another TenaFi account (Properties → Transfers). The recipient accepts, the hand-over follows a 48-hour cooling-off in which the owner can still cancel (Admin → Transfers to hold one), and the guests get a short note naming the new owner, who can message them after 14 days.' },
    ],
    money: [
        { key: 'event_billing_enabled', title: 'Pay per event', text: "Event organisers without a plan ask for a quote (Admin → Event quotes), then pay it by M-Pesa or card to switch the event's WiFi page on" },
        { key: 'device_financing_enabled', title: 'Device register', text: 'Admin → Devices lists every TenaFi device paid for monthly, with its instalments, payments and status (recorded by hand for now)' },
    ],
    sites: [
        { key: 'staff_wifi_enabled', title: 'Staff WiFi', text: "A site's staff network gets a staff sign-in (name and staff ID or work email), kept out of customer lists and campaigns" },
        { key: 'wifi_qr_enabled', title: 'WiFi QR code', text: "Each site's page gets a printable “scan to join the WiFi” QR code for rooms, tables and reception" },
        { key: 'visitor_log_enabled', title: 'Visitor log', text: "A site's WiFi sign-in asks who the visitor is here to see, and reception gets a dated visitor log with sign-out" },
        { key: 'review_emails_enabled', title: 'Review emails', text: 'A site can send its thank-you and Google review request as an email in its own name, logo and colour, and ask everyone captured so far in one go' },
        { key: 'address_map_enabled', title: 'Address map', text: 'The Add/Edit property form gets a map to search for the address or drop a pin (OpenStreetMap). The address is filled in for the host and the pin is saved with the property.' },
    ],
};

export default function Index({ settings, logos = [], billing, adminTwoFactor }) {
    const { confirm, ConfirmDialogEl } = useConfirm();
    const [activeTab, setActiveTab] = useState('general');
    const [autoSaveStatus, setAutoSaveStatus] = useState('idle');
    const [testEmail, setTestEmail] = useState('');
    const [testTemplate, setTestTemplate] = useState('welcome');
    const [showPreview, setShowPreview] = useState(false);
    const [selectedTemplate, setSelectedTemplate] = useState('welcome');

    const flattened = Object.values(settings).flat().reduce((acc, curr) => {
        acc[curr.key] = curr.value;
        return acc;
    }, {});

    const { data, setData, post, processing } = useForm({
        settings: {
            site_name: flattened.site_name || 'TenaFi',
            maintenance_mode: flattened.maintenance_mode || '0',
            support_email: flattened.support_email || 'support@tena.com',
            signup_alert_emails: flattened.signup_alert_emails || '',
            signup_alert_webhook_url: flattened.signup_alert_webhook_url || '',
            kes_per_usd: flattened.kes_per_usd ?? '129',
            callbacks_enabled: flattened.callbacks_enabled || '0',
            demo_enabled: flattened.demo_enabled || '0',
            v2_pages_enabled: flattened.v2_pages_enabled || '0',
            v2_live: flattened.v2_live ?? '1',
            pricing_page_enabled: flattened.pricing_page_enabled || '0',
            v2_dark_mode_enabled: flattened.v2_dark_mode_enabled || '0',
            event_accounts_enabled: flattened.event_accounts_enabled || '0',
            teams_enabled: flattened.teams_enabled || '0',
            staff_wifi_enabled: flattened.staff_wifi_enabled || '0',
            wifi_qr_enabled: flattened.wifi_qr_enabled || '0',
            visitor_log_enabled: flattened.visitor_log_enabled || '0',
            review_emails_enabled: flattened.review_emails_enabled || '0',
            address_map_enabled: flattened.address_map_enabled || '0',
            event_billing_enabled: flattened.event_billing_enabled || '0',
            device_financing_enabled: flattened.device_financing_enabled || '0',
            property_transfers_enabled: flattened.property_transfers_enabled || '0',
            signup_welcome_email_enabled: flattened.signup_welcome_email_enabled || '0',
            email_primary_color: flattened.email_primary_color || '#000000',
            email_accent_color: flattened.email_accent_color || BRAND_COLORS.primary,
            business_address: flattened.business_address || 'Nairobi, Kenya',
            welcome_email_heading: flattened.welcome_email_heading || '',
            welcome_email_body: flattened.welcome_email_body || '',
            welcome_email_subject: flattened.welcome_email_subject || '',
            receipt_email_heading: flattened.receipt_email_heading || '',
            receipt_email_body: flattened.receipt_email_body || '',
            forgot_password_email_heading: flattened.forgot_password_email_heading || '',
            forgot_password_email_body: flattened.forgot_password_email_body || '',
            waitlist_confirmation_subject: flattened.waitlist_confirmation_subject || '',
            waitlist_confirmation_heading: flattened.waitlist_confirmation_heading || '',
            waitlist_confirmation_body: flattened.waitlist_confirmation_body || '',
            contact_enquiry_heading: flattened.contact_enquiry_heading || '',
            contact_enquiry_body: flattened.contact_enquiry_body || '',
        }
    });

    const updateSetting = (key, value) => {
        setData('settings', { ...data.settings, [key]: value });
    };

    // The emails' colours and wording save as they're changed; the rest waits for Save.
    const savesItself = ['logos', 'templates'].includes(activeTab);

    const debouncedSave = useCallback(
        debounce(() => {
            setAutoSaveStatus('saving');
            post(route('admin.settings.update'), {
                preserveScroll: true,
                onSuccess: () => setAutoSaveStatus('saved'),
                onError: (errors) => {
                    setAutoSaveStatus('error');
                    notify.error(Object.values(errors)[0] || 'Settings could not be saved.');
                },
            });
        }, 2000),
        []
    );

    useEffect(() => {
        if (savesItself) {
            debouncedSave();
        }
    }, [data.settings, debouncedSave, savesItself]);

    const switches = (group) => (
        <FormGrid columns={2} className="settings-page__switches">
            {SWITCHES[group].map(({ key, title, text }) => (
                <div key={key} data-wide={text.length > 200 || undefined}>
                    <SwitchField
                        label={title}
                        description={text}
                        checked={data.settings[key] === '1'}
                        onChange={() => updateSetting(key, data.settings[key] === '1' ? '0' : '1')}
                    />
                </div>
            ))}
        </FormGrid>
    );

    const sendTestEmail = () => {
        if (!testEmail) {
            notify.error('Enter an email address to test.');
            return;
        }
        router.post(safeRoute('admin.notifications.test'), {
            email: testEmail,
            template: testTemplate,
        }, {
            onSuccess: () => notify.success('Test email sent successfully.'),
            onError: () => notify.error('Failed to send test email.'),
        });
    };

    const handleSave = () => {
        setAutoSaveStatus('saving');
        post(route('admin.settings.update'), {
            preserveScroll: true,
            onSuccess: () => setAutoSaveStatus('saved'),
            onError: (errors) => {
                setAutoSaveStatus('error');
                notify.error(Object.values(errors)[0] || 'Settings could not be saved.');
            },
        });
    };

    const switchBilling = async () => {
        const hosts = `${billing.without_plan} ${billing.without_plan === 1 ? 'host has' : 'hosts have'}`;
        const ok = await confirm(billing.on
            ? { title: 'Turn Billing Off?', message: 'Every host can use everything again without paying, with no limits. Plans already paid for stay as they are.', confirmLabel: 'Turn Off', variant: 'warning' }
            : { title: 'Turn Billing On?', message: `${hosts} no paid plan. Their free months of Basic start now and we email them, or on the day their device is installed. After that they pay or move to Free. Limits on messages, campaigns and extras apply straight away.${billing.practice ? ` Practice payments (${billing.practice}) and the plans they gave are cleared.` : ''}`, confirmLabel: 'Turn On', variant: 'danger' });
        if (ok) router.post(route('admin.settings.billing'), { on: !billing.on, without_plan: billing.without_plan }, { preserveScroll: true });
    };

    const without = adminTwoFactor.admins.filter((admin) => !admin.on).length;
    const switchAdminTwoFactor = async () => {
        const ok = await confirm(adminTwoFactor.on
            ? { title: 'Stop Requiring It?', message: 'Admins can turn two-factor sign-in off again. Anyone who has it keeps it.', confirmLabel: 'Stop Requiring It', variant: 'warning' }
            : { title: 'Require Two-Factor Sign-in?', message: without ? `${without} ${without === 1 ? 'admin hasn’t' : 'admins haven’t'} set it up. They can’t use the dashboard until they do, starting now. Tell them first, and that they need an authenticator app.` : 'Every admin already has it. From now on it can’t be turned off, and a new admin sets it up before anything else.', confirmLabel: 'Require It', variant: 'warning' });
        if (ok) router.post(route('admin.settings.admin-two-factor'), { on: !adminTwoFactor.on }, { preserveScroll: true });
    };

    const activeTemplateConfig = EMAIL_TEMPLATES.find(t => t.id === selectedTemplate);

    return (
        <PageShell
            title="Global Settings"
            subtitle="Configure platform-wide variables and branding"
            headTitle="Settings"
            breadcrumbs={[{ label: 'Settings', href: route('admin.settings.index') }]}
            rootRoute="admin.dashboard"
            actions={[
                { label: 'Policies and terms', icon: FileText, href: safeRoute('admin.policies.index') },
                activeTab === 'test' && { label: 'Preview emails', icon: Eye, onClick: () => setShowPreview(true) },
                activeTab === 'test'
                    ? { label: 'Send test', icon: Send, onClick: sendTestEmail, variant: 'primary' }
                    : activeTab === 'billing'
                    ? { label: billing.on ? 'Turn billing off' : 'Turn billing on', icon: Shield, disabled: !billing.on && Boolean(billing.blocked), onClick: switchBilling, variant: 'primary' }
                    : activeTab === 'admins'
                    ? { label: adminTwoFactor.on ? 'Stop requiring it' : 'Require two-factor', icon: ShieldCheck, disabled: !adminTwoFactor.on && !adminTwoFactor.ready, onClick: switchAdminTwoFactor, variant: 'primary' }
                    : { label: processing ? 'Saving...' : 'Save settings', icon: Save, disabled: processing, onClick: handleSave, variant: 'primary' },
            ]}
        >
            <ViewSwitcher label="Settings" views={VIEWS} value={activeTab} onChange={setActiveTab} />

            {activeTab === 'general' && (
                <TitledCard title="Platform identity" text="General information and status.">
                    <FormGrid>
                        <FormField label="Site Name">
                            <TextInput
                                value={data.settings.site_name}
                                onChange={(e) => updateSetting('site_name', e.target.value)}
                            />
                        </FormField>

                        <FormField label="Support Email">
                            <TextInput
                                type="email"
                                value={data.settings.support_email}
                                onChange={(e) => updateSetting('support_email', e.target.value)}
                            />
                        </FormField>

                        <FormField label="Shillings per US dollar" hint="Every “(about $X)” on the pricing is worked out from this, rounded to the nearest dollar. Prices themselves stay in KES.">
                            <TextInput
                                type="number"
                                min="1"
                                step="0.01"
                                value={data.settings.kes_per_usd}
                                onChange={(e) => updateSetting('kes_per_usd', e.target.value)}
                            />
                        </FormField>
                        <div data-wide>{switches('site')}</div>
                    </FormGrid>
                </TitledCard>
            )}

            {activeTab === 'signups' && (
                <TitledCard title="Sign-ups" text="Who hears about them, and the free trial counter.">
                    <FormGrid columns={2}>
                        <FormField label="Sign-up alert emails" hint="Comma-separated. Every new host/business sign-up is emailed here. Empty = support email.">
                            <TextInput
                                value={data.settings.signup_alert_emails}
                                placeholder="glen@tena-fi.com, ops@tena-fi.com"
                                onChange={(e) => updateSetting('signup_alert_emails', e.target.value)}
                            />
                        </FormField>

                        <FormField label="Sign-up alert webhook (optional)" hint="Receives a JSON POST per sign-up. Connect it to Zapier / Make / Twilio to forward alerts to WhatsApp.">
                            <TextInput
                                type="url"
                                value={data.settings.signup_alert_webhook_url}
                                placeholder="https://hooks.zapier.com/..."
                                onChange={(e) => updateSetting('signup_alert_webhook_url', e.target.value)}
                            />
                        </FormField>

                        <div data-wide>{switches('signups')}</div>
                    </FormGrid>
                </TitledCard>
            )}

            {activeTab === 'public' && <TitledCard title="Public pages">{switches('public')}</TitledCard>}
            {activeTab === 'features' && (
                <TitledCard title="Features" text="New features start switched off.">
                    <FormSections next={false} label="Features" sections={[
                        { id: 'accounts', label: 'Accounts', content: switches('accounts') },
                        { id: 'money', label: 'Payments', content: switches('money') },
                        { id: 'sites', label: 'Sites and guests', content: switches('sites') },
                    ]} />
                </TitledCard>
            )}

            {activeTab === 'billing' && (
                <TitledCard
                    title="Paid plans"
                    text={billing.on ? 'Free months, plans and their limits apply.' : 'Every host can use everything, and nobody can be charged.'}
                    end={<StatusBadge status={billing.on ? 'On' : 'Off'} tone={billing.on ? 'success' : 'warning'} />}
                >
                    <Facts items={[
                        [billing.on ? 'Hosts without a paid plan' : 'Hosts without a paid plan, who would start their free months', billing.without_plan],
                        !billing.on && ['Practice payments, cleared when billing starts', billing.practice],
                    ].filter(Boolean)} />
                    {!billing.on && <p className="settings-page__hint">{billing.blocked || 'Saving payment keys never turns this on. Only “Turn billing on” does.'}</p>}
                </TitledCard>
            )}

            {activeTab === 'admins' && (
                <TitledCard
                    title="Two-factor sign-in for admins"
                    text={adminTwoFactor.on ? 'Every admin needs a code from their phone as well as their password.' : 'Each admin chooses whether to use it.'}
                    end={<StatusBadge status={adminTwoFactor.on ? 'Required' : 'Optional'} tone={adminTwoFactor.on ? 'success' : 'warning'} />}
                >
                    <Rows rows={adminTwoFactor.admins.map((admin) => ({ id: admin.id, title: admin.name, sub: admin.email, end: <StatusBadge status={admin.on ? 'Set up' : 'Not set up'} tone={admin.on ? 'success' : 'warning'} /> }))} />
                    {!adminTwoFactor.on && (
                        <p className="settings-page__hint">
                            {adminTwoFactor.ready
                                ? 'Once required, an admin without it can only open the page that sets it up.'
                                : <>Set it up on <Link href={route('profile.edit', { view: 'two-factor' })} className="underline">your own account</Link> first, so you can’t shut yourself out.</>}
                        </p>
                    )}
                </TitledCard>
            )}

            {activeTab === 'logos' && (
                <CardTabs label="Logos and colours">
                    <BrandAssets title="Logos" logos={logos} />
                    <TitledCard title="Email colours" text="Saved as you change them.">
                        <div className="settings-page__pair">
                            <FormField label="Primary Color">
                                <div className="settings-page__color-field">
                                    <input
                                        type="color"
                                        value={data.settings.email_primary_color}
                                        onChange={(e) => updateSetting('email_primary_color', e.target.value)}
                                        className="settings-page__color-picker"
                                    />
                                    <TextInput
                                        value={data.settings.email_primary_color}
                                        onChange={(e) => updateSetting('email_primary_color', e.target.value)}
                                        className="settings-page__color-input"
                                    />
                                </div>
                            </FormField>

                            <FormField label="Accent Color">
                                <div className="settings-page__color-field">
                                    <input
                                        type="color"
                                        value={data.settings.email_accent_color}
                                        onChange={(e) => updateSetting('email_accent_color', e.target.value)}
                                        className="settings-page__color-picker"
                                    />
                                    <TextInput
                                        value={data.settings.email_accent_color}
                                        onChange={(e) => updateSetting('email_accent_color', e.target.value)}
                                        className="settings-page__color-input"
                                    />
                                </div>
                            </FormField>
                        </div>
                    </TitledCard>
                </CardTabs>
            )}

            {activeTab === 'templates' && (
                <TitledCard title="Email templates" text="Customise each email. Saved as you type.">
                    <FormSections
                        label="Parts of the email"
                        sections={[
                            {
                                id: 'heading',
                                label: 'Subject and heading',
                                content: (
                                    <FormGrid columns={2}>
                                        <FormField label="Template">
                                            <Select value={selectedTemplate} onChange={(e) => setSelectedTemplate(e.target.value)}>
                                                {EMAIL_TEMPLATES.map((t) => (
                                                    <option key={t.id} value={t.id}>
                                                        {t.name}
                                                    </option>
                                                ))}
                                            </Select>
                                        </FormField>
                
                                        {/* Active Template Fields */}
                                        {activeTemplateConfig && (
                                            <React.Fragment key={activeTemplateConfig.id}>
                                                {activeTemplateConfig.id === 'waitlist_confirmation' && data.settings.signup_welcome_email_enabled === '1' && (
                                                    <p className="settings-page__hint" data-wide>
                                                        Not sent while “New sign-up email” is on (General): sign-ups get “Welcome to TenaFi.” instead, whose wording is fixed in its design. These fields apply again if you
                                                        switch it off.
                                                    </p>
                                                )}
                                                {activeTemplateConfig.subjectKey && (
                                                    <FormField label="Subject">
                                                        <TextInput
                                                            value={data.settings[activeTemplateConfig.subjectKey] || ''}
                                                            onChange={(e) => updateSetting(activeTemplateConfig.subjectKey, e.target.value)}
                                                            placeholder={activeTemplateConfig.subjectPlaceholder}
                                                        />
                                                    </FormField>
                                                )}
                
                                                <FormField label="Heading">
                                                    <TextInput
                                                        value={data.settings[activeTemplateConfig.headingKey] || ''}
                                                        onChange={(e) => updateSetting(activeTemplateConfig.headingKey, e.target.value)}
                                                        placeholder={activeTemplateConfig.headingPlaceholder}
                                                    />
                                                </FormField>
                                            </React.Fragment>
                                        )}
                                    </FormGrid>
                                ),
                            },
                            {
                                id: 'body',
                                label: 'Body',
                                content: activeTemplateConfig && (
                                    <EmailTemplateEditor
                                        key={activeTemplateConfig.id}
                                        label="Body Text"
                                        value={data.settings[activeTemplateConfig.bodyKey] || ''}
                                        onChange={(val) => updateSetting(activeTemplateConfig.bodyKey, val)}
                                        placeholder={activeTemplateConfig.bodyPlaceholder}
                                        variables={activeTemplateConfig.variables}
                                    />
                                ),
                            },
                        ]}
                    />
                </TitledCard>
            )}

            {activeTab === 'test' && (
                <TitledCard title="Preview and test" text="See how your emails look, or send one to yourself.">
                        <div className="settings-page__pair">
                            <FormField label="Recipient email">
                                <TextInput value={testEmail} onChange={(e) => setTestEmail(e.target.value)} placeholder="test@example.com" type="email" />
                            </FormField>
                            <FormField label="Template">
                                <Select value={testTemplate} onChange={(e) => setTestTemplate(e.target.value)}>
                                    {EMAIL_TEMPLATES.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
                                    <option value="signup_welcome">Welcome to TenaFi (new sign-up email)</option>
                                </Select>
                            </FormField>
                        </div>
                </TitledCard>
            )}

            {/* Email Preview Modal */}
            <GlassModal
                isOpen={showPreview}
                onClose={() => setShowPreview(false)}
                title="Email Preview"
                maxWidth="6xl"
            >
                <div className="settings-page__preview-modal">
                    <Suspense fallback={<div className="p-8 text-center text-soft">Loading preview...</div>}>
                        <EmailPreview settings={data.settings} />
                    </Suspense>
                </div>
            </GlassModal>
            {ConfirmDialogEl}
        </PageShell>
    );
}
