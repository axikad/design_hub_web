import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarClock,
    FlaskConical,
    HandCoins,
    LoaderCircle,
    Percent,
    Plus,
    ReceiptText,
    Save,
    ShieldCheck,
    Trash2,
    WalletCards,
} from 'lucide-react';
import { type FormEventHandler, type ReactNode, useEffect, useState } from 'react';
import { RazorpayPanel, type RazorpaySummary } from './razorpay-panel';

type SellerPaymentSettings = {
    sellerPayoutsEnabled: boolean;
    creatorSharePercent: string;
    tdhMarginPercent: string;
    referralProgramEnabled: boolean;
    buyerReferralPercent: string;
    sellerReferralPercent: string;
    earningHoldDays: number;
    minimumWithdrawalRupees: string;
    buyerGstEnabled: boolean;
    buyerGstPercent: string;
    creatorGstEnabled: boolean;
    creatorGstPercent: string;
    creatorSupplySac: string;
    tdhLegalName: string;
    tdhTradeName: string;
    tdhGstin: string;
    tdhTaxStateCode: string;
    tdhTaxAddressLine1: string;
    tdhTaxAddressLine2: string;
    tdhTaxCity: string;
    tdhTaxPostalCode: string;
    tdhSupplySac: string;
    tdhInvoiceEmail: string;
    tdhInvoiceWebsite: string;
    tdhCin: string;
    tdhUdyamNumber: string;
    tdhAuthorizedSignatory: string;
    tdhInvoiceFooterNote: string;
    commissionGstEnabled: boolean;
    commissionGstPercent: string;
    settlementCycles: { startDay: number; endDay: number; settlementDay: number }[];
};

type Props = {
    settings: SellerPaymentSettings;
    paymentEnvironment: string;
    razorpay: RazorpaySummary | null;
    marketplaceTimezone: string;
    serverTime: string;
    canResetTestTransactions: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'Seller payments', href: '/admin/settings/seller-payments' },
];

const inputClass = 'h-11 rounded-xl border-slate-200 focus-visible:border-indigo-500 dark:border-slate-700';

const resetConfirmationPhrase = 'RESET TEST TRANSACTIONS';

export default function SellerPaymentSettingsPage({
    settings,
    paymentEnvironment,
    razorpay,
    marketplaceTimezone,
    serverTime,
    canResetTestTransactions,
}: Props) {
    const permissions = usePage<SharedData>().props.auth.permissions ?? [];
    const canUpdate = permissions.includes('seller_payments.update');
    const form = useForm({ ...settings });
    const resetForm = useForm({ confirmation: '' });
    const { data, setData, put, processing, errors, isDirty } = form;
    const [currentTime, setCurrentTime] = useState(() => new Date(serverTime));
    const totalReferralPercent = Number(data.buyerReferralPercent || 0) + Number(data.sellerReferralPercent || 0);
    const tdhNetAfterReferrals = Number(data.tdhMarginPercent || 0) - totalReferralPercent;

    const updateTdhMargin = (value: string) => {
        const margin = Number(value);
        const creatorShare = Number.isFinite(margin) ? (100 - margin).toFixed(2) : '100.00';

        setData((current) => ({
            ...current,
            tdhMarginPercent: value,
            creatorSharePercent: creatorShare,
        }));
    };

    useEffect(() => {
        const timer = window.setInterval(() => setCurrentTime((value) => new Date(value.getTime() + 1000)), 1000);
        return () => window.clearInterval(timer);
    }, []);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();

        if (!canUpdate) return;

        put(route('admin.settings.seller-payments.update'), { preserveScroll: true });
    };

    const resetTestTransactions: FormEventHandler = (event) => {
        event.preventDefault();

        if (!canResetTestTransactions || resetForm.data.confirmation !== resetConfirmationPhrase) return;

        resetForm.delete(route('admin.settings.seller-payments.test-transactions.destroy'), {
            preserveScroll: true,
            onSuccess: () => resetForm.reset(),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Seller payments" />
            <div className="mx-auto max-w-4xl space-y-6 p-4 md:p-6">
                <AdminPageHeader
                    title="Seller payments"
                    description="Manage marketplace commission, earning release rules, withdrawals and future tax configuration."
                    actions={
                        <Button asChild variant="outline" className="rounded-xl">
                            <Link href={route('admin.settlement-earnings.index')}>
                                <WalletCards className="size-4" /> View settlement earnings
                            </Link>
                        </Button>
                    }
                />

                <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-amber-950 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-100">
                    <FlaskConical className="mt-0.5 size-5 shrink-0" />
                    <div>
                        <p className="font-semibold">{paymentEnvironment === 'live' ? 'Live mode' : 'Test mode — no real seller payout'}</p>
                        <p className="mt-1 text-sm opacity-80">
                            Mode changes apply to new checkouts. Existing earnings keep their original snapshot.
                        </p>
                        <p className="mt-2 text-xs font-medium">
                            Marketplace time: {formatDateTime(currentTime, marketplaceTimezone)} ({marketplaceTimezone})
                        </p>
                    </div>
                </div>

                {razorpay && <RazorpayPanel summary={razorpay} activeMode={paymentEnvironment} />}
                <form onSubmit={submit} className="space-y-5">
                    <AdminFormPanel
                        title="Principal reseller pricing"
                        description="Split the marketplace price before GST between the creator supply value and TDH margin. This split applies equally to GST and non-GST creators."
                        icon={Percent}
                    >
                        <div className="grid gap-5 sm:grid-cols-2">
                            <NumberField
                                id="tdhMarginPercent"
                                label="TDH margin"
                                value={data.tdhMarginPercent}
                                onChange={updateTdhMargin}
                                suffix="%"
                                min="0"
                                max="100"
                                step="0.01"
                                error={errors.tdhMarginPercent}
                                disabled={!canUpdate}
                                hint="Referral rewards, when applicable, are deducted from this margin."
                            />
                            <NumberField
                                id="creatorSharePercent"
                                label="Creator share (automatic)"
                                value={data.creatorSharePercent}
                                onChange={() => undefined}
                                suffix="%"
                                error={errors.creatorSharePercent}
                                disabled
                                hint="Automatically calculated as 100% minus the TDH margin."
                            />
                        </div>
                        <div className="mt-5 grid gap-5 sm:grid-cols-2">
                            <NumberField
                                id="earningHoldDays"
                                label="Earning hold period"
                                value={data.earningHoldDays.toString()}
                                onChange={(value) => setData('earningHoldDays', Number(value))}
                                suffix="days"
                                min="0"
                                max="365"
                                step="1"
                                error={errors.earningHoldDays}
                                disabled={!canUpdate}
                                hint="Pending earnings become eligible after this period."
                            />
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="Referral rewards"
                        description="Reward the person who referred a buyer or seller. Rewards are paid from the platform commission, never from the seller share."
                        icon={HandCoins}
                    >
                        <div className="space-y-5">
                            <ToggleCard
                                id="referralProgramEnabled"
                                checked={data.referralProgramEnabled}
                                onCheckedChange={(checked) => setData('referralProgramEnabled', checked)}
                                title="Enable referral rewards"
                                description="A user's mobile number is their referral code. One order may pay both buyer-side and seller-side rewards."
                                disabled={!canUpdate}
                            />
                            <div className="grid gap-5 sm:grid-cols-2">
                                <NumberField
                                    id="buyerReferralPercent"
                                    label="When referred user buys"
                                    value={data.buyerReferralPercent}
                                    onChange={(value) => setData('buyerReferralPercent', value)}
                                    suffix="%"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    error={errors.buyerReferralPercent}
                                    disabled={!canUpdate}
                                    hint="Paid to the buyer's referrer from the base price."
                                />
                                <NumberField
                                    id="sellerReferralPercent"
                                    label="When referred user sells"
                                    value={data.sellerReferralPercent}
                                    onChange={(value) => setData('sellerReferralPercent', value)}
                                    suffix="%"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    error={errors.sellerReferralPercent}
                                    disabled={!canUpdate}
                                    hint="Paid to the seller's referrer from the base price."
                                />
                            </div>
                            <div
                                className={`rounded-xl border p-4 text-sm ${tdhNetAfterReferrals < 0 ? 'border-red-200 bg-red-50 text-red-800' : 'border-emerald-200 bg-emerald-50 text-emerald-900'} dark:bg-transparent`}
                            >
                                <p className="font-semibold">Maximum referral deduction per order: {totalReferralPercent.toFixed(2)}%</p>
                                <p className="mt-1 text-xs opacity-80">
                                    TDH keeps {tdhNetAfterReferrals.toFixed(2)}% when both referral rewards apply. No minimum net-margin value is
                                    enforced.
                                </p>
                            </div>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="Wallet settlement cycles"
                        description="Map each sale day to the day its seller earning becomes eligible. Cycles must cover days 1 through 31 without gaps."
                        icon={CalendarClock}
                    >
                        <div className="space-y-4">
                            {data.settlementCycles.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-slate-300 p-4 text-sm text-slate-500 dark:border-slate-700">
                                    No cycles configured. New earnings currently use the legacy hold period above.
                                </div>
                            ) : null}
                            {data.settlementCycles.map((cycle, index) => (
                                <div
                                    key={index}
                                    className="grid items-end gap-3 rounded-xl border border-slate-200 p-4 sm:grid-cols-[1fr_1fr_1fr_auto] dark:border-slate-700"
                                >
                                    <DaySelect
                                        label="From day"
                                        value={cycle.startDay}
                                        disabled={!canUpdate}
                                        onChange={(value) => {
                                            const next = [...data.settlementCycles];
                                            next[index] = { ...cycle, startDay: value };
                                            setData('settlementCycles', next);
                                        }}
                                    />
                                    <DaySelect
                                        label="To day"
                                        value={cycle.endDay}
                                        disabled={!canUpdate}
                                        onChange={(value) => {
                                            const next = [...data.settlementCycles];
                                            next[index] = { ...cycle, endDay: value };
                                            setData('settlementCycles', next);
                                        }}
                                    />
                                    <DaySelect
                                        label="Settlement day"
                                        value={cycle.settlementDay}
                                        disabled={!canUpdate}
                                        onChange={(value) => {
                                            const next = [...data.settlementCycles];
                                            next[index] = { ...cycle, settlementDay: value };
                                            setData('settlementCycles', next);
                                        }}
                                    />
                                    {canUpdate ? (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            className="h-11 rounded-xl text-red-600"
                                            onClick={() =>
                                                setData(
                                                    'settlementCycles',
                                                    data.settlementCycles.filter((_, row) => row !== index),
                                                )
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                            <span className="sr-only">Remove cycle</span>
                                        </Button>
                                    ) : null}
                                </div>
                            ))}
                            <InputError message={(errors as Record<string, string>).settlementCycles} />
                            {canUpdate ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="rounded-xl"
                                    onClick={() => {
                                        const previousEnd = data.settlementCycles.at(-1)?.endDay ?? 0;
                                        const startDay = Math.min(previousEnd + 1, 31);
                                        setData('settlementCycles', [...data.settlementCycles, { startDay, endDay: 31, settlementDay: 1 }]);
                                    }}
                                >
                                    <Plus className="size-4" /> Add cycle
                                </Button>
                            ) : null}
                            <p className="text-xs text-slate-500">
                                If the settlement day is inside or before the cycle, payout is scheduled in the following month. Day 31 is
                                automatically clamped for shorter months.
                            </p>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="Withdrawals"
                        description="Control whether sellers can request withdrawals and the minimum request amount."
                        icon={WalletCards}
                    >
                        <div className="space-y-5">
                            <ToggleCard
                                id="sellerPayoutsEnabled"
                                checked={data.sellerPayoutsEnabled}
                                onCheckedChange={(checked) => setData('sellerPayoutsEnabled', checked)}
                                title="Allow seller withdrawal requests"
                                description="Keep disabled until the wallet and manual approval workflow is deployed and tested."
                                disabled={!canUpdate}
                            />
                            <NumberField
                                id="minimumWithdrawalRupees"
                                label="Minimum withdrawal"
                                value={data.minimumWithdrawalRupees}
                                onChange={(value) => setData('minimumWithdrawalRupees', value)}
                                prefix="₹"
                                min="1"
                                max="10000000"
                                step="0.01"
                                error={errors.minimumWithdrawalRupees}
                                disabled={!canUpdate}
                                hint="The backend will reject requests below this amount."
                            />
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="India GST"
                        description="Configure TDH-to-buyer GST and creator-to-TDH GST separately. CGST/SGST or IGST is selected automatically from the relevant states."
                        icon={ReceiptText}
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TaxSetting
                                id="buyerGst"
                                title="TDH-to-buyer GST"
                                checked={data.buyerGstEnabled}
                                onCheckedChange={(checked) => setData('buyerGstEnabled', checked)}
                                value={data.buyerGstPercent}
                                onValueChange={(value) => setData('buyerGstPercent', value)}
                                error={errors.buyerGstPercent}
                                disabled={!canUpdate}
                            />
                            <TaxSetting
                                id="creatorGst"
                                title="Creator-to-TDH GST"
                                checked={data.creatorGstEnabled}
                                onCheckedChange={(checked) => setData('creatorGstEnabled', checked)}
                                value={data.creatorGstPercent}
                                onValueChange={(value) => setData('creatorGstPercent', value)}
                                error={errors.creatorGstPercent}
                                disabled={!canUpdate}
                            />
                        </div>
                        <div className="mt-5 max-w-sm">
                            <div className="grid gap-2">
                                <Label htmlFor="creatorSupplySac">Creator supply SAC</Label>
                                <Input
                                    id="creatorSupplySac"
                                    inputMode="numeric"
                                    value={data.creatorSupplySac}
                                    onChange={(event) => setData('creatorSupplySac', event.target.value)}
                                    disabled={!canUpdate}
                                    className={inputClass}
                                />
                                <p className="text-xs text-slate-500 dark:text-slate-400">Saved in every applicable future transaction snapshot.</p>
                                <InputError message={errors.creatorSupplySac} />
                            </div>
                        </div>
                        <div className="mt-6 rounded-2xl border border-slate-200 p-5 dark:border-slate-700">
                            <div className="mb-5">
                                <h3 className="font-semibold text-slate-900 dark:text-white">TDH buyer tax-invoice profile</h3>
                                <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                    These details are snapshotted onto every new TDH-to-buyer tax invoice. Historical invoices never change.
                                </p>
                            </div>
                            <div className="grid gap-5 sm:grid-cols-2">
                                <TextField id="tdhLegalName" label="Legal name" value={data.tdhLegalName} onChange={(value) => setData('tdhLegalName', value)} error={errors.tdhLegalName} disabled={!canUpdate} />
                                <TextField id="tdhTradeName" label="Trade name (optional)" value={data.tdhTradeName} onChange={(value) => setData('tdhTradeName', value)} error={errors.tdhTradeName} disabled={!canUpdate} />
                                <TextField id="tdhGstin" label="TDH GSTIN" value={data.tdhGstin} onChange={(value) => setData('tdhGstin', value.toUpperCase().replace(/\s/g, ''))} error={errors.tdhGstin} disabled={!canUpdate} maxLength={15} />
                                <TextField id="tdhTaxStateCode" label="TDH state code" value={data.tdhTaxStateCode} onChange={(value) => setData('tdhTaxStateCode', value.replace(/\D/g, '').slice(0, 2))} error={errors.tdhTaxStateCode} disabled={!canUpdate} maxLength={2} />
                                <TextField id="tdhTaxAddressLine1" label="Registered address line 1" value={data.tdhTaxAddressLine1} onChange={(value) => setData('tdhTaxAddressLine1', value)} error={errors.tdhTaxAddressLine1} disabled={!canUpdate} />
                                <TextField id="tdhTaxAddressLine2" label="Registered address line 2 (optional)" value={data.tdhTaxAddressLine2} onChange={(value) => setData('tdhTaxAddressLine2', value)} error={errors.tdhTaxAddressLine2} disabled={!canUpdate} />
                                <TextField id="tdhTaxCity" label="City" value={data.tdhTaxCity} onChange={(value) => setData('tdhTaxCity', value)} error={errors.tdhTaxCity} disabled={!canUpdate} />
                                <TextField id="tdhTaxPostalCode" label="PIN code" value={data.tdhTaxPostalCode} onChange={(value) => setData('tdhTaxPostalCode', value.replace(/\D/g, '').slice(0, 6))} error={errors.tdhTaxPostalCode} disabled={!canUpdate} maxLength={6} />
                                <TextField id="tdhSupplySac" label="Buyer invoice SAC" value={data.tdhSupplySac} onChange={(value) => setData('tdhSupplySac', value.replace(/\D/g, '').slice(0, 8))} error={errors.tdhSupplySac} disabled={!canUpdate} maxLength={8} />
                                <TextField id="tdhInvoiceEmail" label="Invoice contact email (optional)" value={data.tdhInvoiceEmail} onChange={(value) => setData('tdhInvoiceEmail', value)} error={errors.tdhInvoiceEmail} disabled={!canUpdate} />
                                <TextField id="tdhInvoiceWebsite" label="Website (optional)" value={data.tdhInvoiceWebsite} onChange={(value) => setData('tdhInvoiceWebsite', value)} error={errors.tdhInvoiceWebsite} disabled={!canUpdate} />
                                <TextField id="tdhCin" label="CIN (optional)" value={data.tdhCin} onChange={(value) => setData('tdhCin', value.toUpperCase())} error={errors.tdhCin} disabled={!canUpdate} maxLength={40} />
                                <TextField id="tdhUdyamNumber" label="UDYAM number (optional)" value={data.tdhUdyamNumber} onChange={(value) => setData('tdhUdyamNumber', value.toUpperCase())} error={errors.tdhUdyamNumber} disabled={!canUpdate} maxLength={40} />
                                <TextField id="tdhAuthorizedSignatory" label="Authorized signatory (optional)" value={data.tdhAuthorizedSignatory} onChange={(value) => setData('tdhAuthorizedSignatory', value)} error={errors.tdhAuthorizedSignatory} disabled={!canUpdate} />
                                <TextField id="tdhInvoiceFooterNote" label="Invoice footer note (optional)" value={data.tdhInvoiceFooterNote} onChange={(value) => setData('tdhInvoiceFooterNote', value)} error={errors.tdhInvoiceFooterNote} disabled={!canUpdate} />
                            </div>
                        </div>
                    </AdminFormPanel>

                    <div className="flex items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <div className="flex items-center gap-3 text-sm text-slate-500 dark:text-slate-400">
                            <ShieldCheck className="size-5 text-indigo-500" />
                            {canUpdate ? 'Only future orders and earnings use changed values.' : 'You have read-only access.'}
                        </div>
                        {canUpdate ? (
                            <Button type="submit" disabled={processing || !isDirty} className="min-w-36 rounded-xl">
                                {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                                Save settings
                            </Button>
                        ) : null}
                    </div>
                </form>

                {canResetTestTransactions ? (
                    <form
                        onSubmit={resetTestTransactions}
                        className="rounded-2xl border border-red-200 bg-red-50/70 p-5 shadow-sm dark:border-red-900/70 dark:bg-red-950/20"
                    >
                        <div className="flex items-start gap-3">
                            <span className="rounded-xl bg-red-100 p-2 text-red-700 dark:bg-red-950 dark:text-red-300">
                                <AlertTriangle className="size-5" />
                            </span>
                            <div>
                                <h2 className="font-semibold text-red-950 dark:text-red-100">Reset test financial data</h2>
                                <p className="mt-1 text-sm leading-6 text-red-800/80 dark:text-red-200/80">
                                    Permanently removes test purchases, payment orders, earnings, referral rewards, ledger entries, withdrawals and
                                    generated test invoices. Users, designs, KYC, settings and invoice numbering are kept.
                                </p>
                            </div>
                        </div>

                        <div className="mt-5 grid gap-2">
                            <Label htmlFor="test-reset-confirmation">
                                Type <span className="font-mono font-semibold">{resetConfirmationPhrase}</span> to confirm
                            </Label>
                            <Input
                                id="test-reset-confirmation"
                                value={resetForm.data.confirmation}
                                onChange={(event) => resetForm.setData('confirmation', event.target.value)}
                                autoComplete="off"
                                className={`${inputClass} border-red-200 bg-white dark:border-red-900 dark:bg-slate-950`}
                            />
                            <InputError message={resetForm.errors.confirmation} />
                        </div>

                        <div className="mt-4 flex justify-end">
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={resetForm.processing || resetForm.data.confirmation !== resetConfirmationPhrase}
                                className="rounded-xl"
                            >
                                {resetForm.processing ? <LoaderCircle className="size-4 animate-spin" /> : <Trash2 className="size-4" />}
                                Reset test transactions
                            </Button>
                        </div>
                    </form>
                ) : null}
            </div>
        </AppLayout>
    );
}

function formatDateTime(value: string | Date | null, timeZone: string): string {
    if (!value) return 'Not scheduled';
    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) return 'Not scheduled';

    return new Intl.DateTimeFormat('en-IN', {
        dateStyle: 'medium',
        timeStyle: 'medium',
        timeZone,
    }).format(date);
}

function DaySelect({ label, value, onChange, disabled }: { label: string; value: number; onChange: (value: number) => void; disabled?: boolean }) {
    return (
        <div className="grid gap-2">
            <Label>{label}</Label>
            <Select value={String(value)} onValueChange={(next) => onChange(Number(next))} disabled={disabled}>
                <SelectTrigger className={inputClass}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {Array.from({ length: 31 }, (_, index) => index + 1).map((day) => (
                        <SelectItem key={day} value={String(day)}>
                            {day}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

type NumberFieldProps = {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    hint?: string;
    prefix?: string;
    suffix?: string;
    min?: string;
    max?: string;
    step?: string;
    disabled?: boolean;
};

function NumberField({ id, label, value, onChange, error, hint, prefix, suffix, min, max, step, disabled }: NumberFieldProps) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <div className="flex">
                {prefix ? <InputAffix>{prefix}</InputAffix> : null}
                <Input
                    id={id}
                    type="number"
                    inputMode="decimal"
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    min={min}
                    max={max}
                    step={step}
                    disabled={disabled}
                    className={`${inputClass} ${prefix ? 'rounded-l-none' : ''} ${suffix ? 'rounded-r-none' : ''}`}
                />
                {suffix ? <InputAffix trailing>{suffix}</InputAffix> : null}
            </div>
            {hint ? <p className="text-xs text-slate-500 dark:text-slate-400">{hint}</p> : null}
            <InputError message={error} />
        </div>
    );
}

type TextFieldProps = {
    id: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    disabled?: boolean;
    maxLength?: number;
};

function TextField({ id, label, value, onChange, error, disabled, maxLength }: TextFieldProps) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                disabled={disabled}
                maxLength={maxLength}
                className={inputClass}
            />
            <InputError message={error} />
        </div>
    );
}

function InputAffix({ children, trailing = false }: { children: ReactNode; trailing?: boolean }) {
    return (
        <span
            className={`flex min-w-12 items-center justify-center border border-slate-200 bg-slate-50 px-3 text-sm font-medium text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 ${trailing ? 'rounded-r-xl border-l-0' : 'rounded-l-xl border-r-0'}`}
        >
            {children}
        </span>
    );
}

type ToggleCardProps = {
    id: string;
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
    title: string;
    description: string;
    disabled?: boolean;
};

function ToggleCard({ id, checked, onCheckedChange, title, description, disabled }: ToggleCardProps) {
    return (
        <label htmlFor={id} className="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
            <Checkbox id={id} checked={checked} onCheckedChange={(value) => onCheckedChange(value === true)} disabled={disabled} />
            <span>
                <span className="block text-sm font-semibold text-slate-900 dark:text-white">{title}</span>
                <span className="mt-1 block text-xs leading-5 text-slate-500 dark:text-slate-400">{description}</span>
            </span>
        </label>
    );
}

type TaxSettingProps = {
    id: string;
    title: string;
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
    value: string;
    onValueChange: (value: string) => void;
    error?: string;
    disabled?: boolean;
};

function TaxSetting({ id, title, checked, onCheckedChange, value, onValueChange, error, disabled }: TaxSettingProps) {
    return (
        <div className="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
            <div className="flex items-center gap-3">
                <Checkbox id={`${id}Enabled`} checked={checked} onCheckedChange={(next) => onCheckedChange(next === true)} disabled={disabled} />
                <Label htmlFor={`${id}Enabled`} className="font-semibold">
                    {title}
                </Label>
            </div>
            <div className="mt-4 flex">
                <Input
                    id={`${id}Percent`}
                    type="number"
                    inputMode="decimal"
                    value={value}
                    onChange={(event) => onValueChange(event.target.value)}
                    min="0"
                    max="100"
                    step="0.01"
                    disabled={disabled || !checked}
                    className={`${inputClass} rounded-r-none`}
                />
                <InputAffix trailing>%</InputAffix>
            </div>
            <InputError message={error} />
        </div>
    );
}
