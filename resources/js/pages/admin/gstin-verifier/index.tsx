import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { AlertTriangle, BadgeCheck, Braces, Building2, Check, Copy, LoaderCircle, MapPin, SearchCheck, XCircle } from 'lucide-react';
import { type FormEventHandler, useMemo, useState } from 'react';

type Address = {
    addr?: string;
    bno?: string;
    bnm?: string;
    st?: string;
    loc?: string;
    dst?: string;
    stcd?: string;
    pncd?: string;
};

type CompanyDetails = {
    legal_name?: string;
    trade_name?: string;
    company_status?: string;
    pan?: string;
    state?: string;
    registration_date?: string;
    gst_type?: string;
    ctb?: string;
    pradr?: Address;
    adadr?: Address[];
};

type GstZenResponse = {
    status: number;
    gstin: string;
    valid: boolean;
    company_details?: CompanyDetails;
    [key: string]: unknown;
};

type Result = { gstin: string; response: GstZenResponse };
type Props = { enabled: boolean; result: Result | null };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'GSTIN Verifier', href: '/admin/gstin-verifier' },
];

function Detail({ label, value }: { label: string; value?: string | null }) {
    return (
        <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-950/40">
            <p className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</p>
            <p className="mt-1 break-words text-sm font-semibold text-slate-900 dark:text-white">{value || 'Not provided'}</p>
        </div>
    );
}

export default function GstinVerifierPage({ enabled, result }: Props) {
    const { data, setData, post, processing, errors } = useForm({ gstin: result?.gstin ?? '' });
    const [copied, setCopied] = useState(false);
    const response = result?.response ?? null;
    const company = response?.company_details;
    const rawJson = useMemo(() => (response ? JSON.stringify(response, null, 2) : ''), [response]);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('admin.gstin-verifier.verify'), { preserveScroll: true });
    };

    const copyResponse = async () => {
        await navigator.clipboard.writeText(rawJson);
        setCopied(true);
        window.setTimeout(() => setCopied(false), 2000);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="GSTIN Verifier" />
            <div className="mx-auto max-w-6xl space-y-6 p-4 md:p-6">
                <AdminPageHeader
                    title="GSTIN Verifier"
                    description="Test live GSTIN validation with GSTZen before connecting it to checkout, profile, KYC, or mobile APIs."
                />

                {!enabled ? (
                    <div className="flex gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        <AlertTriangle className="mt-0.5 size-5 shrink-0" />
                        <p>GSTZen is not configured. Add the API token and enable GSTZen in Site settings first.</p>
                    </div>
                ) : null}

                <form onSubmit={submit}>
                    <AdminFormPanel
                        title="Check a GSTIN"
                        description="The GSTIN is sent securely from the server to GSTZen. Your API token never reaches this page."
                        icon={SearchCheck}
                    >
                        <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                            <div className="grid gap-2">
                                <Label htmlFor="gstin">GSTIN</Label>
                                <Input
                                    id="gstin"
                                    value={data.gstin}
                                    onChange={(event) => setData('gstin', event.target.value.toUpperCase().replace(/[^0-9A-Z]/g, '').slice(0, 15))}
                                    placeholder="Example: 24ABCDE1234F1Z5"
                                    maxLength={15}
                                    autoComplete="off"
                                    className="h-11 rounded-xl font-mono uppercase"
                                />
                            </div>
                            <Button type="submit" disabled={!enabled || processing || data.gstin.length !== 15} className="h-11 rounded-xl bg-indigo-600 px-5 hover:bg-indigo-700">
                                {processing ? <LoaderCircle className="size-4 animate-spin" /> : <BadgeCheck className="size-4" />}
                                {processing ? 'Checking...' : 'Verify GSTIN'}
                            </Button>
                        </div>
                        <InputError message={errors.gstin} />
                    </AdminFormPanel>
                </form>

                {response ? (
                    <>
                        <AdminFormPanel
                            title={response.valid ? 'GSTIN is valid' : 'GSTIN is not valid'}
                            description={response.valid ? 'GSTZen found an active GST registration record.' : 'GSTZen did not find a valid registration for this GSTIN.'}
                            icon={response.valid ? Check : XCircle}
                        >
                            <div className={`flex items-center gap-3 rounded-2xl border p-4 ${response.valid ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-red-200 bg-red-50 text-red-900'}`}>
                                {response.valid ? <Check className="size-6 shrink-0" /> : <XCircle className="size-6 shrink-0" />}
                                <div>
                                    <p className="font-mono text-lg font-bold">{response.gstin || result?.gstin}</p>
                                    <p className="text-sm">{response.valid ? 'Verified by GSTZen' : 'Invalid or unavailable GSTIN'}</p>
                                </div>
                            </div>
                        </AdminFormPanel>

                        {response.valid && company ? (
                            <AdminFormPanel title="Registered business" description="Live details returned by GSTZen." icon={Building2}>
                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    <Detail label="Legal name" value={company.legal_name} />
                                    <Detail label="Trade name" value={company.trade_name} />
                                    <Detail label="Status" value={company.company_status} />
                                    <Detail label="PAN" value={company.pan} />
                                    <Detail label="GST type" value={company.gst_type} />
                                    <Detail label="Registration date" value={company.registration_date} />
                                    <Detail label="Business constitution" value={company.ctb} />
                                    <Detail label="State" value={company.state} />
                                </div>
                            </AdminFormPanel>
                        ) : null}

                        {response.valid && company?.pradr ? (
                            <AdminFormPanel title="Principal business address" description="Primary registered place of business." icon={MapPin}>
                                <p className="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm leading-6 text-slate-800 dark:border-slate-700 dark:bg-slate-950/40 dark:text-slate-200">
                                    {company.pradr.addr || [company.pradr.bno, company.pradr.bnm, company.pradr.st, company.pradr.loc, company.pradr.dst, company.pradr.stcd, company.pradr.pncd].filter(Boolean).join(', ') || 'Not provided'}
                                </p>
                            </AdminFormPanel>
                        ) : null}

                        <AdminFormPanel title="Full GSTZen response" description="Use this during the demo to confirm every field available for later integration." icon={Braces}>
                            <div className="mb-3 flex justify-end">
                                <Button type="button" variant="outline" size="sm" className="rounded-lg" onClick={copyResponse}>
                                    {copied ? <Check className="size-4 text-emerald-600" /> : <Copy className="size-4" />}
                                    {copied ? 'Copied' : 'Copy JSON'}
                                </Button>
                            </div>
                            <pre className="max-h-[36rem] overflow-auto rounded-xl bg-slate-950 p-4 font-mono text-xs leading-5 text-slate-100 shadow-inner"><code>{rawJson}</code></pre>
                        </AdminFormPanel>
                    </>
                ) : null}
            </div>
        </AppLayout>
    );
}
