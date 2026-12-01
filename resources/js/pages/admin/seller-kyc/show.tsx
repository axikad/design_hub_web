import { AdminPageHeader } from '@/components/admin/page-header';
import { AdminStatusBadge } from '@/components/admin/admin-status-badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, FileCheck2, ShieldCheck } from 'lucide-react';

type Profile = {
    id: number; status: string; reviewNote: string | null;
    seller: { id: string; name: string | null; email: string | null; mobile: string | null };
    sellerType: string | null; legalName: string | null; businessName: string | null; pan: string | null;
    birthOrIncorporationDate: string | null; taxStateCode: string | null; gstRegistered: boolean; gstin: string | null;
    address: { addressLine1?: string; addressLine2?: string; city?: string; postalCode?: string };
    bank: { accountHolderName: string | null; accountNumber: string | null; ifsc: string | null; bankName: string | null; status: string | null };
    documents: { id: string; type: string; name: string; sizeBytes: number; status: string }[];
    events: { id: number; type: string; from: string | null; to: string; note: string | null; actor: string | null; createdAt: string | null }[];
    submittedAt: string | null; verifiedAt: string | null;
};
type Props = { profile: Profile; statusOptions: string[] };
const title = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
const Field = ({ label, value }: { label: string; value: string | null | undefined }) => <div><p className="text-xs font-semibold tracking-wide text-slate-400 uppercase">{label}</p><p className="mt-1 break-words text-sm font-medium text-slate-900">{value || '—'}</p></div>;

export default function SellerKycShow({ profile, statusOptions }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [{ title: 'Overview', href: '/dashboard' }, { title: 'Seller KYC', href: '/admin/seller-kyc' }, { title: profile.seller.name || profile.legalName || 'Review', href: `/admin/seller-kyc/${profile.id}` }];
    const form = useForm({ status: profile.status === 'verified' ? 'verified' : 'needs_action', note: profile.reviewNote ?? '' });
    const submit = () => form.put(route('admin.seller-kyc.review', profile.id), { preserveScroll: true });
    return <AppLayout breadcrumbs={breadcrumbs}>
        <Head title={`Seller KYC · ${profile.seller.name || profile.legalName || 'Review'}`} />
        <div className="space-y-6 p-4 md:p-6">
            <AdminPageHeader title="Seller KYC review" description="Private identity and payout information. Review only for marketplace onboarding." actions={<Button asChild variant="outline" className="rounded-xl"><Link href={route('admin.seller-kyc.index')}><ArrowLeft className="size-4" /> Back</Link></Button>} />
            <div className="grid gap-6 xl:grid-cols-[1fr_360px]">
                <div className="space-y-6">
                    <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><div className="mb-6 flex items-center justify-between"><h2 className="text-lg font-bold text-slate-950">Identity and business</h2><AdminStatusBadge tone={profile.status === 'verified' ? 'success' : profile.status === 'under_review' ? 'warning' : 'neutral'}>{title(profile.status)}</AdminStatusBadge></div><div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><Field label="Account" value={profile.seller.name} /><Field label="Mobile" value={profile.seller.mobile} /><Field label="Email" value={profile.seller.email} /><Field label="Seller type" value={profile.sellerType ? title(profile.sellerType) : null} /><Field label="Legal name" value={profile.legalName} /><Field label="Business name" value={profile.businessName} /><Field label="PAN" value={profile.pan} /><Field label="Date of birth / incorporation" value={profile.birthOrIncorporationDate} /><Field label="GST registration" value={profile.gstRegistered ? 'Registered' : 'Not registered'} /><Field label="GSTIN" value={profile.gstin} /><Field label="State code" value={profile.taxStateCode} /></div></section>
                    <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><h2 className="mb-6 text-lg font-bold text-slate-950">Address and payout bank</h2><div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"><Field label="Address" value={[profile.address.addressLine1, profile.address.addressLine2].filter(Boolean).join(', ')} /><Field label="City" value={profile.address.city} /><Field label="PIN code" value={profile.address.postalCode} /><Field label="Account holder" value={profile.bank.accountHolderName} /><Field label="Account number" value={profile.bank.accountNumber} /><Field label="IFSC" value={profile.bank.ifsc} /><Field label="Bank" value={profile.bank.bankName} /><Field label="Bank status" value={profile.bank.status ? title(profile.bank.status) : null} /></div></section>
                    <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><h2 className="mb-4 text-lg font-bold text-slate-950">Private documents</h2><div className="divide-y divide-slate-100">{profile.documents.map((document) => <div key={document.id} className="flex flex-wrap items-center justify-between gap-3 py-4"><div className="flex items-center gap-3"><span className="rounded-xl bg-indigo-50 p-2 text-indigo-600"><FileCheck2 className="size-5" /></span><div><p className="text-sm font-semibold text-slate-900">{title(document.type)}</p><p className="text-xs text-slate-400">{document.name} · {(document.sizeBytes / 1024).toFixed(0)} KB</p></div></div><Button asChild variant="outline" size="sm"><a href={route('admin.seller-kyc.documents.download', document.id)}><Download className="size-4" /> Download securely</a></Button></div>)}</div></section>
                </div>
                <aside className="space-y-6">
                    <section className="rounded-2xl border border-indigo-100 bg-indigo-50/50 p-6"><div className="flex items-center gap-2"><ShieldCheck className="size-5 text-indigo-600" /><h2 className="font-bold text-slate-950">Review decision</h2></div><div className="mt-5 space-y-4"><div><Label>Status</Label><Select value={form.data.status} onValueChange={(value) => form.setData('status', value)}><SelectTrigger className="mt-2 bg-white"><SelectValue /></SelectTrigger><SelectContent>{statusOptions.map((status) => <SelectItem key={status} value={status}>{title(status)}</SelectItem>)}</SelectContent></Select></div><div><Label htmlFor="review-note">Review note</Label><textarea id="review-note" className="mt-2 min-h-28 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-indigo-500" value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} placeholder="Explain any action the seller must take." />{form.errors.note && <p className="mt-1 text-xs text-red-600">{form.errors.note}</p>}</div><Button onClick={submit} disabled={form.processing} className="w-full bg-indigo-600 hover:bg-indigo-700">Save decision</Button></div></section>
                    <section className="rounded-2xl border border-slate-200 bg-white p-6"><h2 className="font-bold text-slate-950">Review history</h2><div className="mt-4 space-y-4">{profile.events.map((event) => <div key={event.id} className="border-l-2 border-slate-200 pl-4"><p className="text-sm font-semibold text-slate-800">{title(event.type)} · {title(event.to)}</p><p className="mt-1 text-xs text-slate-400">{event.actor || 'Seller'} · {event.createdAt ? new Date(event.createdAt).toLocaleString() : ''}</p>{event.note && <p className="mt-1 text-xs leading-5 text-slate-600">{event.note}</p>}</div>)}</div></section>
                </aside>
            </div>
        </div>
    </AppLayout>;
}
