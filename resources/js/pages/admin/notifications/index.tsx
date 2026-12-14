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
import { BellRing, Braces, CheckCircle2, KeyRound, LoaderCircle, Save, Send, Smartphone } from 'lucide-react';
import { type FormEventHandler, useMemo } from 'react';

type Device = {
    id: number;
    name: string;
    platform: string | null;
    lastSeenAt: string | null;
};

type User = {
    id: string;
    name: string;
    phone: string;
    devices: Device[];
};

type NotificationTemplate = {
    id: number;
    eventKey: string;
    name: string;
    titleTemplate: string;
    bodyTemplate: string;
    routeTemplate: string;
    allowedVariables: string[];
    pushEnabled: boolean;
    inAppEnabled: boolean;
    isEnabled: boolean;
};

type Props = {
    configuration: {
        enabled: boolean;
        configured: boolean;
        projectId: string | null;
    };
    users: User[];
    templates: NotificationTemplate[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'Notifications', href: '/admin/notifications' },
];

const inputClass = 'h-11 rounded-xl border-slate-200 focus-visible:border-indigo-500 dark:border-slate-700';

function TemplateCard({ template }: { template: NotificationTemplate }) {
    const form = useForm({
        titleTemplate: template.titleTemplate,
        bodyTemplate: template.bodyTemplate,
        routeTemplate: template.routeTemplate,
        pushEnabled: template.pushEnabled,
        inAppEnabled: template.inAppEnabled,
        isEnabled: template.isEnabled,
    });

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        form.put(route('admin.notifications.templates.update', template.id), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-950/30">
            <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h3 className="font-semibold text-slate-900 dark:text-white">{template.name}</h3>
                    <p className="mt-1 font-mono text-xs text-slate-500">{template.eventKey}</p>
                </div>
                <button
                    type="button"
                    role="switch"
                    aria-label={`Enable ${template.name}`}
                    aria-checked={form.data.isEnabled}
                    onClick={() => form.setData('isEnabled', !form.data.isEnabled)}
                    className={`relative h-7 w-12 shrink-0 rounded-full transition ${form.data.isEnabled ? 'bg-indigo-600' : 'bg-slate-300 dark:bg-slate-600'}`}
                >
                    <span className={`absolute top-1 size-5 rounded-full bg-white shadow-sm transition ${form.data.isEnabled ? 'left-6' : 'left-1'}`} />
                </button>
            </div>

            <div className="grid gap-4">
                <div className="grid gap-2">
                    <Label>Allowed variables</Label>
                    <div className="flex flex-wrap gap-2">
                        {template.allowedVariables.map((variable) => (
                            <button
                                key={variable}
                                type="button"
                                title="Add to message"
                                onClick={() => form.setData('bodyTemplate', `${form.data.bodyTemplate}${form.data.bodyTemplate.endsWith(' ') ? '' : ' '}{{${variable}}}`)}
                                className="rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1 font-mono text-xs text-indigo-700 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-300"
                            >
                                {`{{${variable}}}`}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor={`title-${template.id}`}>Title</Label>
                        <Input id={`title-${template.id}`} value={form.data.titleTemplate} onChange={(event) => form.setData('titleTemplate', event.target.value)} maxLength={120} className={inputClass} />
                        <InputError message={form.errors.titleTemplate} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`route-${template.id}`}>App route</Label>
                        <Input id={`route-${template.id}`} value={form.data.routeTemplate} onChange={(event) => form.setData('routeTemplate', event.target.value)} maxLength={255} className={inputClass} />
                        <InputError message={form.errors.routeTemplate} />
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor={`body-${template.id}`}>Message</Label>
                    <textarea
                        id={`body-${template.id}`}
                        value={form.data.bodyTemplate}
                        onChange={(event) => form.setData('bodyTemplate', event.target.value)}
                        maxLength={500}
                        rows={3}
                        className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-950"
                    />
                    <InputError message={form.errors.bodyTemplate} />
                </div>

                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex flex-wrap gap-4 text-sm">
                        <label className="flex items-center gap-2">
                            <input type="checkbox" checked={form.data.pushEnabled} onChange={(event) => form.setData('pushEnabled', event.target.checked)} className="size-4 rounded border-slate-300" />
                            Push notification
                        </label>
                        <label className="flex items-center gap-2">
                            <input type="checkbox" checked={form.data.inAppEnabled} onChange={(event) => form.setData('inAppEnabled', event.target.checked)} className="size-4 rounded border-slate-300" />
                            In-app notification
                        </label>
                    </div>
                    <Button type="submit" size="sm" disabled={form.processing} className="rounded-lg bg-indigo-600 hover:bg-indigo-700">
                        {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                        Save template
                    </Button>
                </div>
                <InputError message={form.errors.inAppEnabled} />
            </div>
        </form>
    );
}

export default function NotificationsPage({ configuration, users, templates }: Props) {
    const settings = useForm({
        enabled: configuration.enabled,
        serviceAccount: null as File | null,
    });
    const test = useForm({
        userId: '',
        deviceId: '',
        title: 'Textile Design Hub',
        body: 'Your test notification is working.',
        route: '',
    });

    const selectedUser = useMemo(() => users.find((user) => user.id === test.data.userId) ?? null, [test.data.userId, users]);

    const saveSettings: FormEventHandler = (event) => {
        event.preventDefault();
        settings.post(route('admin.notifications.settings.update'), {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const sendTest: FormEventHandler = (event) => {
        event.preventDefault();
        test.post(route('admin.notifications.test'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Notifications" />
            <div className="mx-auto max-w-5xl space-y-6 p-4 md:p-6">
                <AdminPageHeader
                    title="Mobile notifications"
                    description="Connect Firebase once, then send a safe test notification to any signed-in mobile device."
                />

                <form onSubmit={saveSettings}>
                    <AdminFormPanel
                        title="Firebase connection"
                        description="The service-account file is encrypted in the database and is never returned to the browser."
                        icon={KeyRound}
                    >
                        <div className="space-y-5">
                            <div className="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-700 dark:bg-slate-900/50">
                                <div>
                                    <div className="flex items-center gap-2">
                                        <p className="font-semibold text-slate-900 dark:text-white">Enable Firebase notifications</p>
                                        {configuration.configured ? (
                                            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">
                                                <CheckCircle2 className="size-3.5" /> Connected
                                            </span>
                                        ) : null}
                                    </div>
                                    <p className="mt-1 text-xs leading-5 text-slate-500">
                                        {configuration.projectId ? `Project: ${configuration.projectId}` : 'Upload the JSON key from the same Firebase project used by the mobile app.'}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    role="switch"
                                    aria-checked={settings.data.enabled}
                                    onClick={() => settings.setData('enabled', !settings.data.enabled)}
                                    className={`relative h-7 w-12 shrink-0 rounded-full transition ${settings.data.enabled ? 'bg-indigo-600' : 'bg-slate-300 dark:bg-slate-600'}`}
                                >
                                    <span className={`absolute top-1 size-5 rounded-full bg-white shadow-sm transition ${settings.data.enabled ? 'left-6' : 'left-1'}`} />
                                </button>
                            </div>
                            <InputError message={settings.errors.enabled} />

                            <div className="grid gap-2">
                                <Label htmlFor="serviceAccount">Firebase service-account JSON</Label>
                                <Input
                                    id="serviceAccount"
                                    type="file"
                                    accept="application/json,.json"
                                    onChange={(event) => settings.setData('serviceAccount', event.target.files?.[0] ?? null)}
                                    className="h-11 rounded-xl border-slate-200 file:mr-4 file:border-0 file:bg-transparent file:font-medium dark:border-slate-700"
                                />
                                <p className="text-xs leading-5 text-slate-500">
                                    {configuration.configured
                                        ? 'A key is already saved. Leave this empty to keep it, or upload a new JSON file to replace it.'
                                        : 'Firebase Console → Project settings → Service accounts → Generate new private key.'}
                                </p>
                                <InputError message={settings.errors.serviceAccount} />
                            </div>

                            <div className="flex justify-end">
                                <Button type="submit" disabled={settings.processing} className="h-11 rounded-xl bg-indigo-600 px-5 hover:bg-indigo-700">
                                    {settings.processing ? <LoaderCircle className="size-4 animate-spin" /> : <KeyRound className="size-4" />}
                                    {settings.processing ? 'Saving...' : 'Save connection'}
                                </Button>
                            </div>
                        </div>
                    </AdminFormPanel>
                </form>

                <AdminFormPanel
                    title="Event templates"
                    description="Change notification wording without changing code. Event keys and available variables stay protected."
                    icon={Braces}
                >
                    <div className="space-y-4">
                        {templates.map((template) => <TemplateCard key={template.id} template={template} />)}
                    </div>
                </AdminFormPanel>

                <form onSubmit={sendTest}>
                    <AdminFormPanel
                        title="Send a test notification"
                        description="Choose a user with a stored mobile token. Invalid or expired tokens are removed automatically."
                        icon={BellRing}
                    >
                        <div className="space-y-5">
                            {!users.length ? (
                                <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
                                    <Smartphone className="mt-0.5 size-5 shrink-0" />
                                    No mobile device tokens are stored yet. Sign in to the mobile app first.
                                </div>
                            ) : null}

                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>User</Label>
                                    <Select
                                        value={test.data.userId}
                                        onValueChange={(value) => {
                                            test.setData((current) => ({ ...current, userId: value, deviceId: '' }));
                                        }}
                                    >
                                        <SelectTrigger className={inputClass}>
                                            <SelectValue placeholder="Select a user" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {users.map((user) => (
                                                <SelectItem key={user.id} value={user.id}>
                                                    {user.name} · {user.phone || 'No phone'} · {user.devices.length} device{user.devices.length === 1 ? '' : 's'}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={test.errors.userId} />
                                </div>

                                <div className="grid gap-2">
                                    <Label>Device</Label>
                                    <Select value={test.data.deviceId || 'all'} onValueChange={(value) => test.setData('deviceId', value === 'all' ? '' : value)} disabled={!selectedUser}>
                                        <SelectTrigger className={inputClass}>
                                            <SelectValue placeholder="All devices" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">All registered devices</SelectItem>
                                            {selectedUser?.devices.map((device) => (
                                                <SelectItem key={device.id} value={device.id.toString()}>
                                                    {device.name} ({device.platform || 'mobile'})
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={test.errors.deviceId} />
                                </div>
                            </div>

                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="notificationTitle">Title</Label>
                                    <Input id="notificationTitle" value={test.data.title} onChange={(event) => test.setData('title', event.target.value)} maxLength={120} className={inputClass} />
                                    <InputError message={test.errors.title} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="notificationRoute">App route (optional)</Label>
                                    <Input id="notificationRoute" value={test.data.route} onChange={(event) => test.setData('route', event.target.value)} placeholder="Example: /profile/kyc" maxLength={255} className={inputClass} />
                                    <InputError message={test.errors.route} />
                                </div>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="notificationBody">Message</Label>
                                <textarea
                                    id="notificationBody"
                                    value={test.data.body}
                                    onChange={(event) => test.setData('body', event.target.value)}
                                    maxLength={500}
                                    rows={4}
                                    className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-950"
                                />
                                <InputError message={test.errors.body} />
                            </div>

                            <div className="flex justify-end">
                                <Button type="submit" disabled={!configuration.enabled || !configuration.configured || !test.data.userId || test.processing} className="h-11 rounded-xl bg-indigo-600 px-5 hover:bg-indigo-700">
                                    {test.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Send className="size-4" />}
                                    {test.processing ? 'Sending...' : 'Send test'}
                                </Button>
                            </div>
                        </div>
                    </AdminFormPanel>
                </form>
            </div>
        </AppLayout>
    );
}
