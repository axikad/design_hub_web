import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { Building2, Clock3, ContactRound, LoaderCircle, Mail, MapPin, MessageCircle, Phone, Save } from 'lucide-react';
import { type FormEvent, type ReactNode } from 'react';

type ContactSettings = {
    pageEnabled: boolean;
    heading: string;
    description: string;
    emailEnabled: boolean;
    email: string;
    phoneEnabled: boolean;
    phone: string;
    whatsappEnabled: boolean;
    whatsappNumber: string;
    addressEnabled: boolean;
    address: string;
    businessHours: string;
    mapEnabled: boolean;
    mapUrl: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'Contact Us', href: '/admin/settings/contact-us' },
];

export default function ContactUsSettingsPage({ settings }: { settings: ContactSettings }) {
    const form = useForm<ContactSettings>(settings);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('admin.settings.contact-us.update'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Contact Us" />
            <form onSubmit={submit} className="mx-auto max-w-5xl space-y-6 p-4 md:p-6">
                <AdminPageHeader
                    title="Contact Us"
                    description="Manage the support details and action buttons shown in the mobile app."
                    actions={
                        <Button type="submit" disabled={form.processing} className="rounded-xl bg-indigo-600 font-semibold hover:bg-indigo-700">
                            {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                            Save settings
                        </Button>
                    }
                />

                <AdminFormPanel title="Page content" description="Introduce the support options available to customers." icon={ContactRound}>
                    <div className="space-y-5">
                        <ToggleRow
                            id="pageEnabled"
                            checked={form.data.pageEnabled}
                            onChange={(checked) => form.setData('pageEnabled', checked)}
                            title="Show Contact Us in the mobile app"
                            description="The API tells the app when this page is unavailable."
                        />
                        <Field label="Heading" error={form.errors.heading}>
                            <Input value={form.data.heading} onChange={(event) => form.setData('heading', event.target.value)} maxLength={100} />
                        </Field>
                        <Field label="Description" error={form.errors.description}>
                            <textarea
                                value={form.data.description}
                                onChange={(event) => form.setData('description', event.target.value)}
                                rows={4}
                                maxLength={500}
                                className="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700"
                            />
                        </Field>
                    </div>
                </AdminFormPanel>

                <div className="grid gap-6 lg:grid-cols-2">
                    <ContactCard
                        icon={<Mail className="size-5" />}
                        title="Email support"
                        description="Open the customer's email application."
                        enabled={form.data.emailEnabled}
                        onEnabledChange={(checked) => form.setData('emailEnabled', checked)}
                    >
                        <Field label="Support email" error={form.errors.email}>
                            <Input
                                type="email"
                                value={form.data.email}
                                onChange={(event) => form.setData('email', event.target.value)}
                                placeholder="support@example.com"
                            />
                        </Field>
                    </ContactCard>

                    <ContactCard
                        icon={<Phone className="size-5" />}
                        title="Phone support"
                        description="Open the phone dialler from the app."
                        enabled={form.data.phoneEnabled}
                        onEnabledChange={(checked) => form.setData('phoneEnabled', checked)}
                    >
                        <Field label="Phone number" error={form.errors.phone}>
                            <Input
                                value={form.data.phone}
                                onChange={(event) => form.setData('phone', event.target.value)}
                                placeholder="+91 98765 43210"
                            />
                        </Field>
                    </ContactCard>

                    <ContactCard
                        icon={<MessageCircle className="size-5" />}
                        title="WhatsApp support"
                        description="Open an official WhatsApp conversation."
                        enabled={form.data.whatsappEnabled}
                        onEnabledChange={(checked) => form.setData('whatsappEnabled', checked)}
                    >
                        <Field label="WhatsApp number" error={form.errors.whatsappNumber}>
                            <Input
                                inputMode="numeric"
                                value={form.data.whatsappNumber}
                                onChange={(event) => form.setData('whatsappNumber', event.target.value.replace(/\D/g, ''))}
                                placeholder="919876543210"
                            />
                            <p className="text-xs text-slate-500">Include the country code without +, spaces, or dashes.</p>
                        </Field>
                    </ContactCard>

                    <ContactCard
                        icon={<MapPin className="size-5" />}
                        title="Map location"
                        description="Open the office location in a maps app."
                        enabled={form.data.mapEnabled}
                        onEnabledChange={(checked) => form.setData('mapEnabled', checked)}
                    >
                        <Field label="Google Maps link" error={form.errors.mapUrl}>
                            <Input
                                type="url"
                                value={form.data.mapUrl}
                                onChange={(event) => form.setData('mapUrl', event.target.value)}
                                placeholder="https://maps.google.com/..."
                            />
                        </Field>
                    </ContactCard>
                </div>

                <AdminFormPanel title="Office details" description="Show the support address and working hours." icon={Building2}>
                    <div className="space-y-5">
                        <ToggleRow
                            id="addressEnabled"
                            checked={form.data.addressEnabled}
                            onChange={(checked) => form.setData('addressEnabled', checked)}
                            title="Show office address"
                            description="Customers can read the address even when the map action is disabled."
                        />
                        <Field label="Office address" error={form.errors.address}>
                            <textarea
                                value={form.data.address}
                                onChange={(event) => form.setData('address', event.target.value)}
                                rows={4}
                                maxLength={1000}
                                className="w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700"
                            />
                        </Field>
                        <Field label="Business hours" error={form.errors.businessHours}>
                            <div className="relative">
                                <Clock3 className="absolute top-3 left-3 size-4 text-slate-400" />
                                <Input
                                    value={form.data.businessHours}
                                    onChange={(event) => form.setData('businessHours', event.target.value)}
                                    placeholder="Monday–Saturday, 10:00 AM–6:00 PM"
                                    className="pl-10"
                                />
                            </div>
                        </Field>
                    </div>
                </AdminFormPanel>
            </form>
        </AppLayout>
    );
}

function ContactCard({
    icon,
    title,
    description,
    enabled,
    onEnabledChange,
    children,
}: {
    icon: ReactNode;
    title: string;
    description: string;
    enabled: boolean;
    onEnabledChange: (checked: boolean) => void;
    children: ReactNode;
}) {
    return (
        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-950">
            <div className="mb-5 flex items-start justify-between gap-4">
                <div className="flex gap-3">
                    <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-300">
                        {icon}
                    </div>
                    <div>
                        <h2 className="font-semibold text-slate-950 dark:text-white">{title}</h2>
                        <p className="mt-1 text-sm text-slate-500">{description}</p>
                    </div>
                </div>
                <Checkbox checked={enabled} onCheckedChange={(checked) => onEnabledChange(checked === true)} aria-label={`Enable ${title}`} />
            </div>
            <div className={enabled ? '' : 'pointer-events-none opacity-50'}>{children}</div>
        </section>
    );
}

function ToggleRow({
    id,
    checked,
    onChange,
    title,
    description,
}: {
    id: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    title: string;
    description: string;
}) {
    return (
        <div className="flex items-start gap-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
            <Checkbox id={id} checked={checked} onCheckedChange={(value) => onChange(value === true)} />
            <div>
                <Label htmlFor={id}>{title}</Label>
                <p className="mt-1 text-xs text-slate-500">{description}</p>
            </div>
        </div>
    );
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
    return (
        <div className="grid gap-2">
            <Label>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}
