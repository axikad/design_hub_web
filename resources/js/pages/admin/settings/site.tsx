import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { BadgeCheck, Globe2, ImageIcon, KeyRound, LoaderCircle, MessageCircle, Phone, Plus, Save, Send, ScanSearch, SearchCheck, ShieldCheck, Trash2, UserRoundCog } from 'lucide-react';
import { type FormEventHandler } from 'react';

type SiteSettings = {
    name: string;
    tagline: string;
    logoUrl: string | null;
    faviconUrl: string | null;
    seoTitle: string;
    seoDescription: string;
    seoKeywords: string;
    playStoreUrl: string | null;
    appStoreUrl: string | null;
    defaultRegistrationRoleId: number | null;
    defaultMobileRegistrationRoleId: number | null;
    imageSearchSimilarity: number;
    duplicateImageSimilarity: number;
    otpTestModeEnabled: boolean;
    otpTestCodeConfigured: boolean;
    whatsappOtpEnabled: boolean;
    whatsappTokenConfigured: boolean;
    whatsappPhoneNumberId: string;
    whatsappOtpTemplateName: string;
    whatsappOtpTemplateLanguage: string;
    whatsappApiVersion: string;
    gstzenEnabled: boolean;
    gstzenTokenConfigured: boolean;
};
type RegistrationRole = { id: number; name: string; slug: string };
type KycAlerts = {
    enabled: boolean;
    recipients: string[];
    template: string;
    language: string;
    senderReady: boolean;
    reviewUrl: string;
};
type Props = { settings: SiteSettings; registrationRoles: RegistrationRole[]; mobileRegistrationRoles: RegistrationRole[]; kycAlerts: KycAlerts | null };
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'Site settings', href: '/admin/settings/site' },
];
const inputClass = 'h-11 rounded-xl border-slate-200 focus-visible:border-indigo-500 dark:border-slate-700';

export default function AdminSiteSettings({ settings, registrationRoles, mobileRegistrationRoles, kycAlerts }: Props) {
    const form = useForm({
        name: settings.name,
        tagline: settings.tagline,
        seoTitle: settings.seoTitle,
        seoDescription: settings.seoDescription,
        seoKeywords: settings.seoKeywords,
        playStoreUrl: settings.playStoreUrl ?? '',
        appStoreUrl: settings.appStoreUrl ?? '',
        logo: null as File | null,
        favicon: null as File | null,
        defaultRegistrationRoleId: settings.defaultRegistrationRoleId?.toString() ?? '',
        defaultMobileRegistrationRoleId: settings.defaultMobileRegistrationRoleId?.toString() ?? '',
        imageSearchSimilarity: settings.imageSearchSimilarity.toString(),
        duplicateImageSimilarity: settings.duplicateImageSimilarity.toString(),
        otpTestModeEnabled: settings.otpTestModeEnabled,
        otpTestCode: '',
        whatsappOtpEnabled: settings.whatsappOtpEnabled,
        whatsappBusinessToken: '',
        whatsappPhoneNumberId: settings.whatsappPhoneNumberId,
        whatsappOtpTemplateName: settings.whatsappOtpTemplateName,
        whatsappOtpTemplateLanguage: settings.whatsappOtpTemplateLanguage,
        whatsappApiVersion: settings.whatsappApiVersion,
        gstzenEnabled: settings.gstzenEnabled,
        gstzenApiToken: '',
    });
    const { data, setData, post, processing, errors } = form;
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('admin.settings.site.update'), { forceFormData: true, preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Site settings" />
            <div className="mx-auto max-w-4xl space-y-6 p-4 md:p-6">
                <AdminPageHeader title="Site settings" description="Manage the website branding, search metadata, registration, and integrations." />
                {kycAlerts && <KycAlertSettings key={JSON.stringify(kycAlerts)} settings={kycAlerts} />}
                {kycAlerts && <SellerApprovalTest senderReady={kycAlerts.senderReady} />}
                <form onSubmit={submit} className="space-y-5">
                    <AdminFormPanel title="Brand identity" description="Displayed beside the logo on the public website and in the admin interface." icon={Globe2}>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Website name</Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(event) => setData('name', event.target.value)}
                                    required
                                    maxLength={80}
                                    className={inputClass}
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="tagline">Tagline</Label>
                                <Input
                                    id="tagline"
                                    value={data.tagline}
                                    onChange={(event) => setData('tagline', event.target.value)}
                                    required
                                    maxLength={160}
                                    className={inputClass}
                                />
                                <InputError message={errors.tagline} />
                            </div>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="Search engine optimization"
                        description="Set the default title and summary shown by search engines and social platforms. Individual pages still add their page name."
                        icon={SearchCheck}
                    >
                        <div className="grid gap-5">
                            <div className="grid gap-2">
                                <Label htmlFor="seoTitle">Default SEO title</Label>
                                <Input
                                    id="seoTitle"
                                    value={data.seoTitle}
                                    onChange={(event) => setData('seoTitle', event.target.value)}
                                    required
                                    maxLength={100}
                                    className={inputClass}
                                />
                                <p className="text-xs leading-5 text-slate-500">Used for the home page and social link previews.</p>
                                <InputError message={errors.seoTitle} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="seoDescription">SEO description</Label>
                                <textarea
                                    id="seoDescription"
                                    value={data.seoDescription}
                                    onChange={(event) => setData('seoDescription', event.target.value)}
                                    required
                                    maxLength={255}
                                    rows={3}
                                    className="min-h-24 rounded-xl border border-slate-200 bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-indigo-500 focus-visible:ring-[3px] focus-visible:ring-indigo-500/20 dark:border-slate-700"
                                />
                                <p className="text-right text-xs text-slate-500">{data.seoDescription.length}/255</p>
                                <InputError message={errors.seoDescription} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="seoKeywords">SEO keywords</Label>
                                <Input
                                    id="seoKeywords"
                                    value={data.seoKeywords}
                                    onChange={(event) => setData('seoKeywords', event.target.value)}
                                    maxLength={1000}
                                    placeholder="textile designs, embroidery designs, stitch files"
                                    className={inputClass}
                                />
                                <p className="text-xs leading-5 text-slate-500">Separate keywords with commas.</p>
                                <InputError message={errors.seoKeywords} />
                            </div>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel title="Mobile app links" description="Enter the public store listing for each app. Leave a field blank to omit that link." icon={Phone}>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="playStoreUrl">Google Play Store URL</Label>
                                <Input
                                    id="playStoreUrl"
                                    type="url"
                                    maxLength={2048}
                                    placeholder="https://play.google.com/store/apps/details?id=com.surya.designhub"
                                    value={data.playStoreUrl}
                                    onChange={(event) => setData('playStoreUrl', event.target.value)}
                                    className={inputClass}
                                />
                                <InputError message={errors.playStoreUrl} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="appStoreUrl">Apple App Store URL</Label>
                                <Input
                                    id="appStoreUrl"
                                    type="url"
                                    maxLength={2048}
                                    placeholder="https://apps.apple.com/in/app/textile-design-hub/id6844517682"
                                    value={data.appStoreUrl}
                                    onChange={(event) => setData('appStoreUrl', event.target.value)}
                                    className={inputClass}
                                />
                                <InputError message={errors.appStoreUrl} />
                            </div>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="Registration"
                        description="Choose the role assigned to users who register from the admin login page."
                        icon={UserRoundCog}
                    >
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="defaultRegistrationRoleId">Default website registration role</Label>
                                <Select value={data.defaultRegistrationRoleId} onValueChange={(value) => setData('defaultRegistrationRoleId', value)}>
                                    <SelectTrigger id="defaultRegistrationRoleId" className={inputClass}>
                                        <SelectValue placeholder="Select a role" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {registrationRoles.map((role) => (
                                            <SelectItem key={role.id} value={role.id.toString()}>
                                                {role.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-xs leading-5 text-slate-500">Used for website registration. Dashboard access is required.</p>
                                <InputError message={errors.defaultRegistrationRoleId} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="defaultMobileRegistrationRoleId">Default mobile registration role</Label>
                                <Select
                                    value={data.defaultMobileRegistrationRoleId}
                                    onValueChange={(value) => setData('defaultMobileRegistrationRoleId', value)}
                                >
                                    <SelectTrigger id="defaultMobileRegistrationRoleId" className={inputClass}>
                                        <SelectValue placeholder="Select a role" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {mobileRegistrationRoles.map((role) => (
                                            <SelectItem key={role.id} value={role.id.toString()}>
                                                {role.name}
                                            </SelectItem>
                                        ))}
                                        {!mobileRegistrationRoles.length && (
                                            <div className="px-3 py-2 text-sm text-slate-500">No mobile-safe role is available.</div>
                                        )}
                                    </SelectContent>
                                </Select>
                                <p className="text-xs leading-5 text-slate-500">
                                    Assigned after mobile OTP registration. Dashboard roles are excluded.
                                </p>
                                <InputError message={errors.defaultMobileRegistrationRoleId} />
                            </div>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="Image matching"
                        description="Control which visually similar designs appear in image-search results."
                        icon={ScanSearch}
                    >
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="imageSearchSimilarity">Search minimum similarity (%)</Label>
                                <Input
                                    id="imageSearchSimilarity"
                                    type="number"
                                    min={1}
                                    max={100}
                                    value={data.imageSearchSimilarity}
                                    onChange={(event) => setData('imageSearchSimilarity', event.target.value)}
                                    className={inputClass}
                                    required
                                />
                                <p className="text-xs leading-5 text-slate-500">Only designs at or above this score appear in image search.</p>
                                <InputError message={errors.imageSearchSimilarity} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="duplicateImageSimilarity">Duplicate rejection similarity (%)</Label>
                                <Input
                                    id="duplicateImageSimilarity"
                                    type="number"
                                    min={1}
                                    max={100}
                                    value={data.duplicateImageSimilarity}
                                    onChange={(event) => setData('duplicateImageSimilarity', event.target.value)}
                                    className={inputClass}
                                    required
                                />
                                <p className="text-xs leading-5 text-slate-500">New uploads at or above this score are rejected. Recommended: 95%.</p>
                                <InputError message={errors.duplicateImageSimilarity} />
                            </div>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="OTP testing"
                        description="Control the fixed OTP used while testing login, registration, and mobile verification."
                        icon={KeyRound}
                    >
                        <div className="space-y-5">
                            <div className="flex flex-col gap-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-amber-900/60 dark:bg-amber-950/30">
                                <div>
                                    <p className="font-semibold text-slate-900 dark:text-white">Use a fixed test OTP</p>
                                    <p className="mt-1 text-xs leading-5 text-slate-600 dark:text-slate-400">
                                        Keep this off for live users. When enabled, every OTP request uses the fixed code below.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked={data.otpTestModeEnabled}
                                    onClick={() => setData('otpTestModeEnabled', !data.otpTestModeEnabled)}
                                    className={`relative h-7 w-12 shrink-0 rounded-full transition ${data.otpTestModeEnabled ? 'bg-amber-500' : 'bg-slate-300 dark:bg-slate-600'}`}
                                >
                                    <span
                                        className={`absolute top-1 size-5 rounded-full bg-white shadow-sm transition ${data.otpTestModeEnabled ? 'left-6' : 'left-1'}`}
                                    />
                                </button>
                            </div>
                            <InputError message={errors.otpTestModeEnabled} />

                            <div className="grid gap-2 sm:max-w-xs">
                                <Label htmlFor="otpTestCode">Fixed test OTP</Label>
                                <Input
                                    id="otpTestCode"
                                    type="password"
                                    inputMode="numeric"
                                    maxLength={4}
                                    value={data.otpTestCode}
                                    onChange={(event) => setData('otpTestCode', event.target.value.replace(/\D/g, '').slice(0, 4))}
                                    autoComplete="new-password"
                                    placeholder={settings.otpTestCodeConfigured ? 'Code saved — enter only to replace' : 'Enter 4-digit code'}
                                    className={inputClass}
                                />
                                <p className="text-xs leading-5 text-slate-500">The code is encrypted and is never returned to this page.</p>
                                <InputError message={errors.otpTestCode} />
                            </div>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="WhatsApp OTP"
                        description="Send mobile verification codes through the official Meta WhatsApp Cloud API."
                        icon={MessageCircle}
                    >
                        <div className="space-y-5">
                            <div className="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-700 dark:bg-slate-900/50">
                                <div>
                                    <p className="font-semibold text-slate-900 dark:text-white">Use WhatsApp for mobile OTP</p>
                                    <p className="mt-1 text-xs leading-5 text-slate-500">
                                        When off, the current OTP flow stays unchanged. Email verification continues to use email.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked={data.whatsappOtpEnabled}
                                    onClick={() => setData('whatsappOtpEnabled', !data.whatsappOtpEnabled)}
                                    className={`relative h-7 w-12 shrink-0 rounded-full transition ${data.whatsappOtpEnabled ? 'bg-emerald-600' : 'bg-slate-300 dark:bg-slate-600'}`}
                                >
                                    <span
                                        className={`absolute top-1 size-5 rounded-full bg-white shadow-sm transition ${data.whatsappOtpEnabled ? 'left-6' : 'left-1'}`}
                                    />
                                </button>
                            </div>
                            <InputError message={errors.whatsappOtpEnabled} />

                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="grid gap-2 sm:col-span-2">
                                    <Label htmlFor="whatsappBusinessToken">Business access token</Label>
                                    <Input
                                        id="whatsappBusinessToken"
                                        type="password"
                                        value={data.whatsappBusinessToken}
                                        onChange={(event) => setData('whatsappBusinessToken', event.target.value)}
                                        autoComplete="new-password"
                                        placeholder={
                                            settings.whatsappTokenConfigured
                                                ? 'Token saved — enter a new token only to replace it'
                                                : 'Enter Meta business access token'
                                        }
                                        className={inputClass}
                                    />
                                    <div className="flex items-start gap-2 text-xs leading-5 text-slate-500">
                                        <ShieldCheck className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                        <span>The token is encrypted in the database and is never returned to this page.</span>
                                    </div>
                                    <InputError message={errors.whatsappBusinessToken} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="whatsappPhoneNumberId">Phone number ID</Label>
                                    <Input
                                        id="whatsappPhoneNumberId"
                                        inputMode="numeric"
                                        value={data.whatsappPhoneNumberId}
                                        onChange={(event) => setData('whatsappPhoneNumberId', event.target.value.replace(/\D/g, ''))}
                                        placeholder="Example: 123456789012345"
                                        className={inputClass}
                                    />
                                    <InputError message={errors.whatsappPhoneNumberId} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="whatsappOtpTemplateName">Authentication template name</Label>
                                    <Input
                                        id="whatsappOtpTemplateName"
                                        value={data.whatsappOtpTemplateName}
                                        onChange={(event) =>
                                            setData('whatsappOtpTemplateName', event.target.value.toLowerCase().replace(/[^a-z0-9_]/g, ''))
                                        }
                                        placeholder="designhub_login_otp"
                                        className={inputClass}
                                    />
                                    <p className="text-xs leading-5 text-slate-500">
                                        Use an approved Meta authentication template with one OTP body variable.
                                    </p>
                                    <InputError message={errors.whatsappOtpTemplateName} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="whatsappOtpTemplateLanguage">Template language code</Label>
                                    <Input
                                        id="whatsappOtpTemplateLanguage"
                                        value={data.whatsappOtpTemplateLanguage}
                                        onChange={(event) => setData('whatsappOtpTemplateLanguage', event.target.value)}
                                        placeholder="en"
                                        className={inputClass}
                                    />
                                    <InputError message={errors.whatsappOtpTemplateLanguage} />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="whatsappApiVersion">Meta Graph API version</Label>
                                    <Input
                                        id="whatsappApiVersion"
                                        value={data.whatsappApiVersion}
                                        onChange={(event) => setData('whatsappApiVersion', event.target.value.toLowerCase())}
                                        placeholder="v24.0"
                                        className={inputClass}
                                    />
                                    <InputError message={errors.whatsappApiVersion} />
                                </div>
                            </div>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="GSTZen verification"
                        description="Configure the official server-side connection used by the GSTIN Verifier demo."
                        icon={BadgeCheck}
                    >
                        <div className="space-y-5">
                            <div className="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-700 dark:bg-slate-900/50">
                                <div>
                                    <p className="font-semibold text-slate-900 dark:text-white">Enable GSTZen GSTIN verification</p>
                                    <p className="mt-1 text-xs leading-5 text-slate-500">
                                        This currently enables only the isolated admin demo. Checkout, profile, and KYC remain unchanged.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked={data.gstzenEnabled}
                                    onClick={() => setData('gstzenEnabled', !data.gstzenEnabled)}
                                    className={`relative h-7 w-12 shrink-0 rounded-full transition ${data.gstzenEnabled ? 'bg-emerald-600' : 'bg-slate-300 dark:bg-slate-600'}`}
                                >
                                    <span className={`absolute top-1 size-5 rounded-full bg-white shadow-sm transition ${data.gstzenEnabled ? 'left-6' : 'left-1'}`} />
                                </button>
                            </div>
                            <InputError message={errors.gstzenEnabled} />

                            <div className="grid gap-2">
                                <Label htmlFor="gstzenApiToken">GSTZen API token</Label>
                                <Input
                                    id="gstzenApiToken"
                                    type="password"
                                    value={data.gstzenApiToken}
                                    onChange={(event) => setData('gstzenApiToken', event.target.value)}
                                    autoComplete="new-password"
                                    placeholder={
                                        settings.gstzenTokenConfigured
                                            ? 'Token saved — enter a new token only to replace it'
                                            : 'Enter GSTZen API token'
                                    }
                                    className={inputClass}
                                />
                                <div className="flex items-start gap-2 text-xs leading-5 text-slate-500">
                                    <ShieldCheck className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                    <span>The token is encrypted in the database and is never sent to the browser.</span>
                                </div>
                                <InputError message={errors.gstzenApiToken} />
                            </div>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel title="Brand images" description="Upload the logo used on the website and admin panel, plus the browser-tab icon." icon={ImageIcon}>
                        <div className="grid gap-6 sm:grid-cols-2">
                            <UploadField
                                id="logo"
                                label="Website logo"
                                currentUrl={settings.logoUrl}
                                previewClass="size-20 rounded-2xl"
                                help="PNG, JPG, WebP or SVG. Maximum 2 MB."
                                accept="image/png,image/jpeg,image/webp,image/svg+xml"
                                onChange={(file) => setData('logo', file)}
                                error={errors.logo}
                            />
                            <UploadField
                                id="favicon"
                                label="Browser favicon"
                                currentUrl={settings.faviconUrl}
                                previewClass="size-16 rounded-xl"
                                help="PNG, JPG, ICO or SVG. Maximum 1 MB."
                                accept="image/png,image/jpeg,image/x-icon,image/svg+xml,.ico"
                                onChange={(file) => setData('favicon', file)}
                                error={errors.favicon}
                            />
                        </div>
                    </AdminFormPanel>

                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing} className="rounded-xl bg-indigo-600 px-5 font-semibold hover:bg-indigo-700">
                            {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                            {processing ? 'Saving...' : 'Save settings'}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}

function KycAlertSettings({ settings }: { settings: KycAlerts }) {
    const form = useForm<{ enabled: boolean; recipients: string[]; template: string; language: string; consent: boolean }>({
        enabled: settings.enabled,
        recipients: settings.recipients,
        template: settings.template,
        language: settings.language,
        consent: false,
    });
    const { data, errors, setData } = form;
    const rowErrors: Record<string, string | undefined> = errors;
    const templateChanged = data.template !== settings.template || data.language !== settings.language;
    const canTest = settings.senderReady && data.consent && !templateChanged && !form.processing;

    function updateNumbers(numbers: string[]) {
        form.clearErrors();
        setData('recipients', numbers);
        if (!numbers.length) setData('enabled', false);
    }

    return (
        <AdminFormPanel
            title="WhatsApp KYC alerts"
            description="Each reviewer receives a separate message when a seller submits KYC."
            icon={MessageCircle}
        >
            <form
                className="space-y-5"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(route('admin.settings.site.kyc-alerts'), { preserveScroll: true });
                }}
            >
                <label className="flex items-center justify-between gap-3 rounded-xl border p-4 text-sm font-medium">
                    <span>Automatic alerts for new KYC submissions</span>
                    <input
                        type="checkbox"
                        role="switch"
                        className="size-5 accent-indigo-600"
                        checked={data.enabled}
                        onChange={(event) => setData('enabled', event.target.checked)}
                    />
                </label>
                {!settings.senderReady && (
                    <p className="text-sm text-amber-700 dark:text-amber-300">Save the WhatsApp business token and phone number ID below first.</p>
                )}

                <div className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 className="font-semibold">Reviewers ({data.recipients.length}/20)</h3>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={form.processing || data.recipients.length >= 20}
                            onClick={() => updateNumbers([...data.recipients, ''])}
                        >
                            <Plus /> Add number
                        </Button>
                    </div>
                    {!data.recipients.length && (
                        <p className="text-muted-foreground text-sm">Add a reviewer’s WhatsApp number with its country code.</p>
                    )}
                    {data.recipients.map((number, index) => (
                        <div key={index} className="rounded-xl border p-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <Input
                                    className="min-w-44 flex-1"
                                    type="tel"
                                    aria-label={`Reviewer ${index + 1} WhatsApp number`}
                                    placeholder="+919876543210"
                                    value={number}
                                    required
                                    onChange={(event) => updateNumbers(data.recipients.map((value, i) => (i === index ? event.target.value : value)))}
                                />
                                <ReviewerTest
                                    key={number}
                                    number={number}
                                    enabled={canTest && settings.recipients.includes(number) && data.recipients.indexOf(number) === index}
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Remove reviewer ${index + 1}`}
                                    disabled={form.processing}
                                    onClick={() => updateNumbers(data.recipients.filter((_, i) => i !== index))}
                                >
                                    <Trash2 className="text-rose-600" />
                                </Button>
                            </div>
                            <InputError className="mt-1" message={rowErrors[`recipients.${index}`]} />
                        </div>
                    ))}
                    <InputError message={errors.recipients} />
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Label className="grid gap-2">
                        Approved template name
                        <Input value={data.template} onChange={(event) => setData('template', event.target.value)} required />
                        <InputError message={errors.template} />
                    </Label>
                    <Label className="grid gap-2">
                        Template language code
                        <Input value={data.language} onChange={(event) => setData('language', event.target.value)} required />
                        <InputError message={errors.language} />
                    </Label>
                </div>
                <div className="text-sm">
                    <p className="font-medium">Review button URL for Meta</p>
                    <a className="break-all text-indigo-600 dark:text-indigo-300" href={settings.reviewUrl}>
                        {settings.reviewUrl}
                    </a>
                </div>
                <label className="flex items-center gap-3 text-sm">
                    <input
                        type="checkbox"
                        className="size-4 accent-indigo-600"
                        checked={data.consent}
                        onChange={(event) => setData('consent', event.target.checked)}
                        required={data.enabled}
                    />
                    All listed reviewers agreed to receive WhatsApp KYC alerts.
                </label>
                <InputError message={errors.consent} />
                <div className="flex flex-wrap items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        Save KYC alerts
                    </Button>
                    <span className="text-muted-foreground text-xs">
                        Save new numbers and confirm consent to test each reviewer. Tests work with automatic alerts off.
                    </span>
                </div>
            </form>
        </AdminFormPanel>
    );
}

function SellerApprovalTest({ senderReady }: { senderReady: boolean }) {
    const form = useForm<{ testRecipient: string; testName: string; testConsent: boolean }>({
        testRecipient: '',
        testName: '',
        testConsent: false,
    });
    const { data, errors, setData, processing } = form;

    return (
        <AdminFormPanel
            title="Seller approval WhatsApp test"
            description="Send the seller_kyc_approved_bilingual template to a test phone without changing KYC status."
            icon={MessageCircle}
        >
            <form
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(route('admin.settings.site.seller-approval.test'), { preserveScroll: true });
                }}
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-2">
                        <Label htmlFor="testRecipient">WhatsApp number with country code</Label>
                        <Input
                            id="testRecipient"
                            type="tel"
                            placeholder="+919876543210"
                            required
                            value={data.testRecipient}
                            onChange={(event) => {
                                setData({ ...data, testRecipient: event.target.value.trim(), testConsent: false });
                            }}
                        />
                        <InputError message={errors.testRecipient} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="testName">First name</Label>
                        <Input
                            id="testName"
                            required
                            maxLength={60}
                            value={data.testName}
                            onChange={(event) => setData('testName', event.target.value)}
                        />
                        <InputError message={errors.testName} />
                    </div>
                </div>
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={data.testConsent}
                        onChange={(event) => setData('testConsent', event.target.checked)}
                    />
                    The recipient agreed to receive this test message.
                </label>
                <InputError message={errors.testConsent} />
                {!senderReady && <p className="text-sm text-amber-700">Save the WhatsApp business token and phone number ID first.</p>}
                <Button type="submit" disabled={!senderReady || processing || !data.testConsent || !data.testName.trim() || !data.testRecipient}>
                    <Send /> {processing ? 'Sending…' : 'Send test WhatsApp'}
                </Button>
            </form>
        </AdminFormPanel>
    );
}

function ReviewerTest({ number, enabled }: { number: string; enabled: boolean }) {
    const test = useForm({ recipient: number, consent: true });
    return (
        <div className="space-y-1">
            <Button
                type="button"
                variant="outline"
                disabled={!enabled || test.processing}
                onClick={() => test.post(route('admin.settings.site.kyc-alerts.test'), { preserveScroll: true })}
            >
                <Send /> {test.processing ? 'Sending…' : 'Send test'}
            </Button>
            <InputError message={test.errors.recipient || test.errors.consent} />
        </div>
    );
}

function UploadField({
    id,
    label,
    currentUrl,
    previewClass,
    help,
    accept,
    onChange,
    error,
}: {
    id: string;
    label: string;
    currentUrl: string | null;
    previewClass: string;
    help: string;
    accept: string;
    onChange: (file: File | null) => void;
    error?: string;
}) {
    return (
        <div className="grid gap-3 rounded-2xl border border-slate-200 p-4 dark:border-slate-700">
            <div className="flex items-center gap-3">
                {currentUrl ? (
                    <img
                        src={currentUrl}
                        alt=""
                        className={`${previewClass} bg-slate-50 object-contain p-2 ring-1 ring-slate-200 dark:bg-slate-800 dark:ring-slate-700`}
                    />
                ) : (
                    <span className={`${previewClass} flex items-center justify-center bg-slate-100 text-slate-400 dark:bg-slate-800`}>
                        <ImageIcon className="size-5" />
                    </span>
                )}
                <div>
                    <Label htmlFor={id}>{label}</Label>
                    <p className="mt-1 text-xs text-slate-500">{currentUrl ? 'Current image' : 'No image uploaded'}</p>
                </div>
            </div>
            <Input id={id} type="file" accept={accept} onChange={(event) => onChange(event.target.files?.[0] ?? null)} className={inputClass} />
            <p className="text-xs leading-5 text-slate-500">{help}</p>
            <InputError message={error} />
        </div>
    );
}
