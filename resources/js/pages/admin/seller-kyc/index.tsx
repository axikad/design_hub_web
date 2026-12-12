import { AdminEmptyState } from '@/components/admin/admin-empty-state';
import { AdminFilterBar } from '@/components/admin/admin-filter-bar';
import { AdminSearchInput } from '@/components/admin/admin-search-input';
import { AdminStatusBadge } from '@/components/admin/admin-status-badge';
import { AdminTablePanel } from '@/components/admin/admin-table-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import { PaginationLinks } from '@/components/admin/pagination-links';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Eye, RotateCcw, Search, ShieldCheck } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type ProfileRow = {
    id: number;
    seller: { id: string; name: string | null; mobile: string | null } | null;
    legalName: string | null;
    businessName: string | null;
    sellerType: string | null;
    status: string;
    documentsCount: number;
    hasPendingPayoutChange: boolean;
    submittedAt: string | null;
    updatedAt: string | null;
};

type Props = {
    profiles: { data: ProfileRow[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { search?: string; status?: string };
    statusOptions: string[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'Seller KYC', href: '/admin/seller-kyc' },
];

const label = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
const tone = (status: string): 'success' | 'warning' | 'danger' | 'info' | 'neutral' => {
    if (status === 'verified') return 'success';
    if (status === 'under_review' || status === 'submitted') return 'warning';
    if (status === 'rejected' || status === 'suspended') return 'danger';
    if (status === 'needs_action') return 'info';
    return 'neutral';
};

export default function SellerKycIndex({ profiles, filters, statusOptions }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? 'all');
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        router.get(route('admin.seller-kyc.index'), { search: search || undefined, status: status === 'all' ? undefined : status }, { preserveState: true, replace: true });
    };
    const reset = () => {
        setSearch(''); setStatus('all');
        router.get(route('admin.seller-kyc.index'), {}, { preserveState: true, replace: true });
    };

    return <AppLayout breadcrumbs={breadcrumbs}>
        <Head title="Seller KYC" />
        <div className="space-y-6 p-4 md:p-6">
            <AdminPageHeader title="Seller KYC" description="Review seller identity, bank details and private documents before enabling marketplace sales." />
            <form onSubmit={submit}><AdminFilterBar actions={<><Button type="button" variant="ghost" className="rounded-xl" onClick={reset}><RotateCcw className="size-4" /> Reset</Button><Button type="submit" className="rounded-xl bg-indigo-600 hover:bg-indigo-700"><Search className="size-4" /> Apply</Button></>}>
                <AdminSearchInput value={search} onChange={(event) => setSearch(event.target.value)} onClear={() => setSearch('')} placeholder="Search seller or business..." />
                <Select value={status} onValueChange={setStatus}><SelectTrigger className="h-10 rounded-xl border-slate-200 sm:w-48"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="all">All statuses</SelectItem>{statusOptions.map((option) => <SelectItem key={option} value={option}>{label(option)}</SelectItem>)}</SelectContent></Select>
            </AdminFilterBar></form>
            <AdminTablePanel footer={<PaginationLinks paginator={profiles} />}>
                {profiles.data.length === 0 ? <AdminEmptyState icon={ShieldCheck} title="No KYC profiles found" description="No seller profiles match these filters." /> : <table className="min-w-full divide-y divide-slate-200"><thead className="bg-slate-50/80"><tr>{['Seller', 'Business', 'Documents', 'Status', 'Submitted', 'Actions'].map((heading) => <th key={heading} className="px-5 py-3.5 text-left text-[11px] font-bold tracking-wider text-slate-500 uppercase">{heading}</th>)}</tr></thead><tbody className="divide-y divide-slate-100">{profiles.data.map((profile) => <tr key={profile.id} className="hover:bg-indigo-50/40"><td className="px-5 py-4"><p className="text-sm font-semibold text-slate-900">{profile.seller?.name || profile.legalName || 'Seller'}</p><p className="mt-1 text-xs text-slate-400">{profile.seller?.mobile || profile.seller?.id}</p></td><td className="px-5 py-4"><p className="text-sm text-slate-800">{profile.businessName || profile.legalName || '—'}</p><p className="mt-1 text-xs text-slate-400">{profile.sellerType ? label(profile.sellerType) : 'Not started'}</p></td><td className="px-5 py-4 text-sm text-slate-600">{profile.documentsCount}</td><td className="px-5 py-4"><div className="flex flex-col items-start gap-1.5"><AdminStatusBadge tone={tone(profile.status)}>{label(profile.status)}</AdminStatusBadge>{profile.hasPendingPayoutChange && <AdminStatusBadge tone="warning">Payout change</AdminStatusBadge>}</div></td><td className="px-5 py-4 text-sm text-slate-500">{profile.submittedAt ? new Date(profile.submittedAt).toLocaleString() : '—'}</td><td className="px-5 py-4"><Button asChild variant="outline" size="sm" className="rounded-lg"><Link href={route('admin.seller-kyc.show', profile.id)}><Eye className="size-3.5" /> Review</Link></Button></td></tr>)}</tbody></table>}
            </AdminTablePanel>
        </div>
    </AppLayout>;
}
