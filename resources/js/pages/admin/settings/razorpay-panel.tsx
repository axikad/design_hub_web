import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminStatusBadge } from '@/components/admin/admin-status-badge';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useState } from 'react';

type Mode = 'test' | 'live';
type Profile = {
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

export function RazorpayPanel({ summary, activeMode }: { summary: RazorpaySummary; activeMode: string }) {
    const [mode, setMode] = useState<Mode>(activeMode === 'live' ? 'live' : 'test');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const profile = summary.profiles[mode];
    const active = mode === activeMode;

    function submit(action: 'check' | 'save' | 'activate', form?: HTMLFormElement) {
        const fields = form ? new FormData(form) : null;
        const data = {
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
        };
        setErrors({});
        router.post(route('admin.settings.seller-payments.razorpay'), data, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onError: setErrors,
            onSuccess: () => form?.reset(),
            onFinish: () => setBusy(false),
        });
    }

    return (
        <AdminFormPanel title="Razorpay" description="Manage credentials separately for test and live payments." icon={ShieldCheck}>
            <div className="flex flex-wrap items-center gap-2">
                {(['test', 'live'] as const).map((item) => (
                    <Button
                        key={item}
                        type="button"
                        variant={mode === item ? 'default' : 'outline'}
                        aria-pressed={mode === item}
                        disabled={busy}
                        onClick={() => {
                            setMode(item);
                            setErrors({});
                        }}
                    >
                        {item === 'live' ? 'Live' : 'Test'}
                    </Button>
                ))}
                {active && <AdminStatusBadge tone="success">Active</AdminStatusBadge>}
            </div>
            <div className="text-muted-foreground space-y-1 text-sm">
                <p>Webhook URL</p>
                <code className="text-foreground break-all">{summary.webhookUrl}</code>
                <p>
                    Last verified webhook{' '}
                    {profile.lastVerifiedAt
                        ? `${profile.lastEvent} · ${new Date(profile.lastVerifiedAt).toLocaleString()}`
                        : 'No verified events recorded yet'}
                </p>
            </div>
            <form
                key={`${mode}-${summary.revision}`}
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    submit('save', event.currentTarget);
                }}
            >
                <div className="grid gap-4 sm:grid-cols-2">
                    <Label className="grid gap-2">
                        Key ID
                        <Input name="keyId" defaultValue={profile.keyId} placeholder={`rzp_${mode}_…`} autoComplete="off" required />
                        <InputError message={errors.keyId} />
                    </Label>
                    <Label className="grid gap-2">
                        Key secret
                        <Input
                            name="keySecret"
                            type="password"
                            autoComplete="new-password"
                            placeholder={profile.hasSecret ? 'Saved · leave blank to keep' : 'Enter key secret'}
                        />
                        <InputError message={errors.keySecret} />
                    </Label>
                    <Label className="grid gap-2">
                        Webhook secret
                        <Input
                            name="webhookSecret"
                            type="password"
                            autoComplete="new-password"
                            placeholder={profile.hasWebhookSecret ? 'Saved · leave blank to keep' : 'Enter webhook secret'}
                        />
                        <InputError message={errors.webhookSecret} />
                    </Label>
                    <Label className="grid gap-2">
                        Admin password to save or switch
                        <Input name="currentPassword" type="password" autoComplete="current-password" />
                        <InputError message={errors.currentPassword} />
                    </Label>
                </div>
                <InputError message={errors.connection || errors.confirmation || errors.mode || errors.revision} />
                <div className="flex flex-wrap gap-2">
                    <Button type="button" variant="outline" disabled={busy} onClick={() => submit('check')}>
                        Check saved connection
                    </Button>
                    <Button type="submit" disabled={busy}>
                        Verify and save
                    </Button>
                    {!active && (
                        <Button
                            type="button"
                            variant="outline"
                            disabled={busy || !profile.hasSecret || !profile.hasWebhookSecret}
                            onClick={(event) => {
                                const form = event.currentTarget.form;
                                if (
                                    form &&
                                    window.confirm(
                                        mode === 'live'
                                            ? 'Activate saved live credentials? New checkouts will charge real money.'
                                            : 'Activate saved test credentials? New checkouts will use simulated payments.',
                                    )
                                ) {
                                    submit('activate', form);
                                }
                            }}
                        >
                            Switch to {mode}
                        </Button>
                    )}
                </div>
                <p className="text-muted-foreground text-xs">
                    Save changes before switching. Connection checks read orders without creating a payment. Switching requires a saved webhook
                    secret.
                </p>
            </form>
        </AdminFormPanel>
    );
}
