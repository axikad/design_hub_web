import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminIconButton } from '@/components/admin/admin-icon-action';
import { AdminStatusBadge } from '@/components/admin/admin-status-badge';
import { AdminTablePanel } from '@/components/admin/admin-table-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { CheckCircle2, KeyRound, LoaderCircle, Pencil, Save, Send, Smartphone } from 'lucide-react';
import { type FormEventHandler, useMemo, useState } from 'react';

type Device = { id: number; name: string; platform: string | null };
type User = { id: string; name: string; phone: string; devices: Device[] };
type Template = {
    id: number;
    eventKey: string;
    triggerConnected: boolean;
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
    configuration: { enabled: boolean; configured: boolean; projectId: string | null };
    users: User[];
    templates: Template[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'Notifications', href: '/admin/notifications' },
];
const inputClass = 'h-11 rounded-xl border-slate-200 focus-visible:border-indigo-500 dark:border-slate-700';

function Switch({ checked, label, disabled, onChange }: { checked: boolean; label: string; disabled?: boolean; onChange: () => void }) {
    return (
        <button
            type="button"
            role="switch"
            aria-label={label}
            aria-checked={checked}
            disabled={disabled}
            onClick={onChange}
            className={`relative h-6 w-11 rounded-full transition disabled:opacity-50 ${checked ? 'bg-indigo-600' : 'bg-slate-300 dark:bg-slate-600'}`}
        >
            <span className={`absolute top-1 size-4 rounded-full bg-white shadow transition ${checked ? 'left-6' : 'left-1'}`} />
        </button>
    );
}

function payload(template: Template, change: Partial<Template> = {}) {
    return {
        titleTemplate: template.titleTemplate,
        bodyTemplate: template.bodyTemplate,
        routeTemplate: template.routeTemplate,
        pushEnabled: template.pushEnabled,
        inAppEnabled: template.inAppEnabled,
        isEnabled: template.isEnabled,
        ...change,
    };
}

function EditDialog({ template, close }: { template: Template; close: () => void }) {
    const form = useForm(payload(template));
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        form.put(route('admin.notifications.templates.update', template.id), { preserveScroll: true, onSuccess: close });
    };
    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto rounded-2xl">
                <DialogHeader>
                    <DialogTitle>Edit {template.name}</DialogTitle>
                    <DialogDescription>
                        Event key: <span className="font-mono">{template.eventKey}</span>
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    <div className="grid gap-2">
                        <Label>Available variables</Label>
                        <div className="flex flex-wrap gap-2">
                            {template.allowedVariables.map((variable) => (
                                <button
                                    key={variable}
                                    type="button"
                                    onClick={() => form.setData('bodyTemplate', `${form.data.bodyTemplate} {{${variable}}}`)}
                                    className="rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1 font-mono text-xs text-indigo-700"
                                >{`{{${variable}}}`}</button>
                            ))}
                        </div>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>Title</Label>
                            <Input
                                value={form.data.titleTemplate}
                                onChange={(e) => form.setData('titleTemplate', e.target.value)}
                                className={inputClass}
                            />
                            <InputError message={form.errors.titleTemplate} />
                        </div>
                        <div className="grid gap-2">
                            <Label>App route</Label>
                            <Input
                                value={form.data.routeTemplate}
                                onChange={(e) => form.setData('routeTemplate', e.target.value)}
                                className={inputClass}
                            />
                            <InputError message={form.errors.routeTemplate} />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label>Message</Label>
                        <textarea
                            value={form.data.bodyTemplate}
                            onChange={(e) => form.setData('bodyTemplate', e.target.value)}
                            rows={5}
                            className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                        />
                        <InputError message={form.errors.bodyTemplate} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>
                            Cancel
                        </Button>
                        <Button disabled={form.processing} className="bg-indigo-600 hover:bg-indigo-700">
                            {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />} Save template
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function TestDialog({ users, configuration, close }: { users: User[]; configuration: Props['configuration']; close: () => void }) {
    const form = useForm({ userId: '', deviceId: '', title: 'Textile Design Hub', body: 'Your test notification is working.', route: '' });
    const user = useMemo(() => users.find((item) => item.id === form.data.userId), [form.data.userId, users]);
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        form.post(route('admin.notifications.test'), { preserveScroll: true, onSuccess: close });
    };
    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto rounded-2xl">
                <DialogHeader>
                    <DialogTitle>Send test notification</DialogTitle>
                    <DialogDescription>Send a push and save it in the user’s in-app notification history.</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    {!users.length ? (
                        <div className="flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            <Smartphone className="size-5" /> No mobile devices are registered.
                        </div>
                    ) : null}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>User</Label>
                            <Select
                                value={form.data.userId}
                                onValueChange={(value) => form.setData((data) => ({ ...data, userId: value, deviceId: '' }))}
                            >
                                <SelectTrigger className={inputClass}>
                                    <SelectValue placeholder="Select user" />
                                </SelectTrigger>
                                <SelectContent>
                                    {users.map((item) => (
                                        <SelectItem key={item.id} value={item.id}>
                                            {item.name} · {item.devices.length} device{item.devices.length === 1 ? '' : 's'}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.userId} />
                        </div>
                        <div className="grid gap-2">
                            <Label>Device</Label>
                            <Select
                                value={form.data.deviceId || 'all'}
                                disabled={!user}
                                onValueChange={(value) => form.setData('deviceId', value === 'all' ? '' : value)}
                            >
                                <SelectTrigger className={inputClass}>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All devices</SelectItem>
                                    {user?.devices.map((device) => (
                                        <SelectItem key={device.id} value={device.id.toString()}>
                                            {device.name} ({device.platform || 'mobile'})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>Title</Label>
                            <Input value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} className={inputClass} />
                            <InputError message={form.errors.title} />
                        </div>
                        <div className="grid gap-2">
                            <Label>App route (optional)</Label>
                            <Input
                                value={form.data.route}
                                onChange={(e) => form.setData('route', e.target.value)}
                                placeholder="/profile/kyc"
                                className={inputClass}
                            />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label>Message</Label>
                        <textarea
                            value={form.data.body}
                            onChange={(e) => form.setData('body', e.target.value)}
                            rows={4}
                            className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                        />
                        <InputError message={form.errors.body} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>
                            Cancel
                        </Button>
                        <Button
                            disabled={!configuration.enabled || !configuration.configured || !form.data.userId || form.processing}
                            className="bg-indigo-600 hover:bg-indigo-700"
                        >
                            {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Send className="size-4" />} Send test
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
export default function NotificationsPage({ configuration, users, templates }: Props) {
    const [editing, setEditing] = useState<Template | null>(null);
    const [testing, setTesting] = useState(false);
    const [saving, setSaving] = useState<number | null>(null);
    const settings = useForm({ enabled: configuration.enabled, serviceAccount: null as File | null });
    const toggle = (template: Template, field: 'isEnabled' | 'pushEnabled' | 'inAppEnabled') => {
        setSaving(template.id);
        router.put(route('admin.notifications.templates.update', template.id), payload(template, { [field]: !template[field] }), {
            preserveScroll: true,
            onFinish: () => setSaving(null),
        });
    };
    const saveSettings: FormEventHandler = (event) => {
        event.preventDefault();
        settings.post(route('admin.notifications.settings.update'), { forceFormData: true, preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Notifications" />
            <div className="space-y-6 p-4 md:p-6">
                <AdminPageHeader
                    title="Notifications"
                    description="Manage event messages and delivery channels."
                    actions={
                        <Button onClick={() => setTesting(true)} className="h-10 rounded-xl bg-indigo-600 px-4 font-semibold hover:bg-indigo-700">
                            <Send className="size-4" /> Send test notification
                        </Button>
                    }
                />
                <AdminTablePanel>
                    <table className="min-w-full divide-y divide-slate-200 dark:divide-slate-800">
                        <thead className="bg-slate-50/80 dark:bg-slate-950/60">
                            <tr>
                                {['Event', 'Message', 'Trigger', 'Status', 'Push', 'In-app', 'Actions'].map((heading) => (
                                    <th key={heading} className="px-5 py-3.5 text-left text-[11px] font-bold tracking-wider text-slate-500 uppercase">
                                        {heading}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                            {templates.map((template) => (
                                <tr key={template.id} className="hover:bg-indigo-50/40 dark:hover:bg-indigo-950/10">
                                    <td className="px-5 py-4">
                                        <p className="text-sm font-semibold text-slate-900 dark:text-white">{template.name}</p>
                                        <p className="mt-1 font-mono text-xs text-slate-400">{template.eventKey}</p>
                                    </td>
                                    <td className="max-w-md px-5 py-4">
                                        <p className="truncate text-sm font-medium text-slate-700 dark:text-slate-200">{template.titleTemplate}</p>
                                        <p className="mt-1 line-clamp-1 text-xs text-slate-500">{template.bodyTemplate}</p>
                                    </td>
                                    <td className="px-5 py-4">
                                        <AdminStatusBadge tone={template.triggerConnected ? 'success' : 'warning'}>
                                            {template.triggerConnected ? 'Connected' : 'Pending'}
                                        </AdminStatusBadge>
                                    </td>
                                    <td className="px-5 py-4">
                                        <AdminStatusBadge tone={template.isEnabled ? 'success' : 'neutral'}>
                                            {template.isEnabled ? 'Active' : 'Disabled'}
                                        </AdminStatusBadge>
                                    </td>
                                    <td className="px-5 py-4">
                                        <Switch
                                            checked={template.pushEnabled}
                                            label={`Toggle push for ${template.name}`}
                                            disabled={saving === template.id}
                                            onChange={() => toggle(template, 'pushEnabled')}
                                        />
                                    </td>
                                    <td className="px-5 py-4">
                                        <Switch
                                            checked={template.inAppEnabled}
                                            label={`Toggle in-app for ${template.name}`}
                                            disabled={saving === template.id}
                                            onChange={() => toggle(template, 'inAppEnabled')}
                                        />
                                    </td>
                                    <td className="px-5 py-4">
                                        <div className="flex items-center gap-2">
                                            <Switch
                                                checked={template.isEnabled}
                                                label={`Toggle ${template.name}`}
                                                disabled={saving === template.id}
                                                onChange={() => toggle(template, 'isEnabled')}
                                            />
                                            <AdminIconButton icon={Pencil} label="Edit template" onClick={() => setEditing(template)} />
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </AdminTablePanel>
                <form onSubmit={saveSettings}>
                    <AdminFormPanel title="Firebase connection" description="The service-account key remains encrypted." icon={KeyRound}>
                        <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-end">
                            <div className="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-900/50">
                                <div>
                                    <div className="flex items-center gap-2 font-semibold">
                                        Firebase notifications{' '}
                                        {configuration.configured ? <CheckCircle2 className="size-4 text-emerald-600" /> : null}
                                    </div>
                                    <p className="mt-1 text-xs text-slate-500">{configuration.projectId || 'Not connected'}</p>
                                </div>
                                <Switch
                                    checked={settings.data.enabled}
                                    label="Enable Firebase"
                                    onChange={() => settings.setData('enabled', !settings.data.enabled)}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label>Replace service-account JSON</Label>
                                <Input
                                    type="file"
                                    accept="application/json,.json"
                                    onChange={(e) => settings.setData('serviceAccount', e.target.files?.[0] ?? null)}
                                    className="h-11 rounded-xl"
                                />
                                <InputError message={settings.errors.serviceAccount} />
                            </div>
                            <Button disabled={settings.processing} className="h-11 rounded-xl bg-indigo-600 hover:bg-indigo-700">
                                {settings.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />} Save connection
                            </Button>
                        </div>
                    </AdminFormPanel>
                </form>
            </div>
            {editing ? <EditDialog template={editing} close={() => setEditing(null)} /> : null}
            {testing ? <TestDialog users={users} configuration={configuration} close={() => setTesting(false)} /> : null}
        </AppLayout>
    );
}
