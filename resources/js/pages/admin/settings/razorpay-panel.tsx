import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminStatusBadge } from '@/components/admin/admin-status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';

type Mode = 'test' | 'live';
type Profile = {
    savedInAdmin: boolean;
    keyId: string;
    hasSecret: boolean;
    hasWebhookSecret: boolean;
    lastEvent: string | null;
    lastVerifiedAt: string | null;
};

export type RazorpaySummary = {
    profiles: Record<Mode, Profile>;
    webhookUrl: string;
    revision: number;
};

type Action = 'check' | 'save' | 'activate';
const names = { test: 'Test', live: 'Live' };

export function RazorpayPanel({ summary, activeMode }: { summary: RazorpaySummary; activeMode: string }) {
    const [dialog, setDialog] = useState<{ mode: Mode; action: 'save' | 'activate' } | null>(null);
    const [busy, setBusy] = useState<Mode | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [checkResult, setCheckResult] = useState<{ mode: Mode; message: string; success: boolean } | null>(null);
    const activeName = activeMode === 'live' ? 'Live' : 'Test';

    function submit(mode: Mode, action: Action, form?: HTMLFormElement) {
        const fields = form ? new FormData(form) : null;
        setErrors({});
        setCheckResult(null);
        router.post(
            route('admin.settings.seller-payments.razorpay'),
            {
                mode,
                action,
                revision: summary.revision,
                ...(action === 'save' && {
                    keyId: String(fields?.get('keyId') ?? ''),
                    keySecret: String(fields?.get('keySecret') ?? ''),
                    webhookSecret: String(fields?.get('webhookSecret') ?? ''),
                }),
                ...(action !== 'check' && { currentPassword: String(fields?.get('currentPassword') ?? '') }),
                ...(action === 'activate' && { confirmation: mode }),
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(mode),
                onError: (messages) => {
                    if (action === 'check') {
                        setCheckResult({ mode, success: false, message: messages.connection || 'Connection check failed.' });
                    } else {
                        setErrors(messages);
                    }
                },
                onSuccess: () => {
                    setDialog(null);
                    if (action === 'check') setCheckResult({ mode, success: true, message: 'Connection verified.' });
                },
                onFinish: () => setBusy(null),
            },
        );
    }

    function open(mode: Mode, action: 'save' | 'activate') {
        setErrors({});
        setDialog({ mode, action });
    }

    const error = errors.connection || errors.confirmation || errors.mode || errors.revision;
    return (
        <AdminFormPanel
            title="Razorpay"
            description="Saving keys keeps the current checkout mode. Use Switch to change it for all buyers."
            icon={ShieldCheck}
        >
            <div className="grid gap-4 md:grid-cols-2">
                {(['test', 'live'] as const).map((mode) => {
                    const profile = summary.profiles[mode];
                    const active = mode === activeMode;
                    const hasKeys = profile.keyId.startsWith(`rzp_${mode}_`) && profile.hasSecret;
                    const ready = hasKeys && profile.hasWebhookSecret;
                    return (
                        <section
                            key={mode}
                            className={`flex flex-col gap-3 rounded-xl border p-4 ${active ? 'border-emerald-500 bg-emerald-50/40 dark:bg-emerald-950/20' : 'border-border'}`}
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="font-semibold">{names[mode]} payments</h3>
                                <AdminStatusBadge tone={active ? 'success' : 'neutral'}>{active ? 'Active checkout' : 'Inactive'}</AdminStatusBadge>
                            </div>
                            <div className="space-y-1 text-sm">
                                <p className="text-muted-foreground">
                                    {profile.savedInAdmin ? 'Saved in Admin' : profile.keyId ? 'From server .env' : 'No keys saved'}
                                </p>
                                <code className="block text-xs break-all">{profile.keyId || 'Key ID missing'}</code>
                                <p>Key secret · {profile.hasSecret ? 'Saved' : 'Missing'}</p>
                                <p>Webhook secret · {profile.hasWebhookSecret ? 'Saved' : 'Missing'}</p>
                                <p className="text-muted-foreground text-xs">
                                    {profile.lastVerifiedAt
                                        ? `Last verified webhook: ${profile.lastEvent} · ${new Date(profile.lastVerifiedAt).toLocaleString()}`
                                        : 'No verified webhook yet'}
                                </p>
                            </div>
                            {!active && !ready && (
                                <p className="text-xs text-amber-700 dark:text-amber-300">
                                    {hasKeys
                                        ? 'Save a webhook secret to enable switching.'
                                        : `Save valid ${names[mode]} keys and a webhook secret to enable switching.`}
                                </p>
                            )}
                            {checkResult?.mode === mode && (
                                <p
                                    role="status"
                                    className={checkResult.success ? 'text-sm text-emerald-700 dark:text-emerald-300' : 'text-sm text-red-600'}
                                >
                                    {checkResult.message}
                                </p>
                            )}
                            <div className="mt-auto flex flex-wrap gap-2">
                                <Button type="button" size="sm" variant="outline" disabled={busy !== null} onClick={() => open(mode, 'save')}>
                                    {hasKeys ? 'Edit keys' : 'Set up keys'}
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={busy !== null || !hasKeys}
                                    onClick={() => submit(mode, 'check')}
                                >
                                    {busy === mode && !dialog ? 'Checking…' : 'Check connection'}
                                </Button>
                                {!active && (
                                    <Button type="button" size="sm" disabled={busy !== null || !ready} onClick={() => open(mode, 'activate')}>
                                        Switch to {names[mode]}
                                    </Button>
                                )}
                            </div>
                        </section>
                    );
                })}
            </div>
            <div className="mt-4 text-sm">
                <p className="text-muted-foreground">Webhook URL for Razorpay</p>
                <code className="text-xs break-all">{summary.webhookUrl}</code>
            </div>
            {dialog && (
                <Dialog
                    open
                    onOpenChange={(open) => {
                        if (!open && !busy) {
                            setDialog(null);
                            setErrors({});
                        }
                    }}
                >
                    <DialogContent className="max-h-[90vh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>
                                {dialog.action === 'save' ? `Edit ${names[dialog.mode]} keys` : `Switch checkout to ${names[dialog.mode]}?`}
                            </DialogTitle>
                            <DialogDescription>
                                {dialog.action === 'save'
                                    ? `Checkout stays in ${activeName} mode. Leave saved secrets blank to keep them.`
                                    : dialog.mode === 'live'
                                      ? 'All new checkouts will charge real money using the saved Live keys.'
                                      : 'All new checkouts will use simulated payments. Buyers will be unable to make real purchases until you switch back to Live.'}
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            className="space-y-4"
                            onSubmit={(event) => {
                                event.preventDefault();
                                submit(dialog.mode, dialog.action, event.currentTarget);
                            }}
                        >
                            {dialog.action === 'save' && (
                                <>
                                    <Label className="grid gap-2">
                                        Key ID
                                        <Input
                                            name="keyId"
                                            defaultValue={summary.profiles[dialog.mode].keyId}
                                            placeholder={`rzp_${dialog.mode}_…`}
                                            autoComplete="off"
                                            required
                                        />
                                        <InputError message={errors.keyId} />
                                    </Label>
                                    <Label className="grid gap-2">
                                        Key secret
                                        <Input
                                            name="keySecret"
                                            type="password"
                                            autoComplete="new-password"
                                            placeholder={summary.profiles[dialog.mode].hasSecret ? 'Saved' : 'Enter key secret'}
                                            required={!summary.profiles[dialog.mode].hasSecret}
                                        />
                                        <InputError message={errors.keySecret} />
                                    </Label>
                                    <Label className="grid gap-2">
                                        Webhook secret
                                        <Input
                                            name="webhookSecret"
                                            type="password"
                                            autoComplete="new-password"
                                            placeholder={summary.profiles[dialog.mode].hasWebhookSecret ? 'Saved' : 'Required to switch modes'}
                                        />
                                        <InputError message={errors.webhookSecret} />
                                    </Label>
                                </>
                            )}
                            <Label className="grid gap-2">
                                Admin password
                                <Input name="currentPassword" type="password" autoComplete="current-password" required />
                                <InputError message={errors.currentPassword} />
                            </Label>
                            <InputError message={error} />
                            <DialogFooter>
                                <Button type="button" variant="outline" disabled={busy !== null} onClick={() => setDialog(null)}>
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={busy !== null}>
                                    {busy
                                        ? 'Verifying…'
                                        : dialog.action === 'save'
                                          ? 'Verify and save keys'
                                          : `Confirm switch to ${names[dialog.mode]}`}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            )}
        </AdminFormPanel>
    );
}
