import { AdminEmptyState } from '@/components/admin/admin-empty-state';
import { AdminFilterBar } from '@/components/admin/admin-filter-bar';
import { AdminIconLink } from '@/components/admin/admin-icon-action';
import { AdminSearchInput } from '@/components/admin/admin-search-input';
import { AdminStatusBadge } from '@/components/admin/admin-status-badge';
import { AdminTablePanel } from '@/components/admin/admin-table-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import { PaginationLinks } from '@/components/admin/pagination-links';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Eye, Files, RotateCcw, Search } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type DocumentRow = {
    id: string;
    number: string;
    type: string;
    seller: { id: string; name: string; mobile: string } | null;
    periodStart: string;
    periodEnd: string;
    batchNumber: number;
    currency: string;
    paymentEnvironment: string;
    totalPaise: number;
    status: string;
    itemsCount: number;
};

type Props = {
    documents: { data: DocumentRow[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { search: string; status: string; environment: string };
    statusOptions: string[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'Settlement documents', href: '/admin/creator-settlements' },
];
const money = (paise: number, currency: string) => new Intl.NumberFormat('en-IN', { style: 'currency', currency }).format(paise / 100);
const label = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
const tone = (status: string): 'success' | 'warning' | 'danger' | 'info' | 'neutral' =>
    ['issued', 'approved'].includes(status) ? 'success' : status === 'failed' ? 'danger' : status === 'pending_review' ? 'warning' : 'info';

export default function CreatorSettlementIndex({ documents, filters, statusOptions }: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status || 'all');
    const [environment, setEnvironment] = useState(filters.environment || 'all');
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        router.get(route('admin.creator-settlements.index'), {
            search: search || undefined,
            status: status === 'all' ? undefined : status,
            environment: environment === 'all' ? undefined : environment,
        }, { preserveState: true, replace: true });
    };
    const reset = () => {
        setSearch(''); setStatus('all'); setEnvironment('all');
        router.get(route('admin.creator-settlements.index'), {}, { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Creator settlement documents" />
            <div className="space-y-6 p-4 md:p-6">
                <AdminPageHeader title="Creator settlement documents" description="View auto-issued creator tax invoices and non-GST settlement statements. Failed documents remain here for attention." />
                <form onSubmit={submit}>
                    <AdminFilterBar actions={<><Button type="button" variant="ghost" className="rounded-xl" onClick={reset}><RotateCcw className="size-4" /> Reset</Button><Button type="submit" className="rounded-xl bg-indigo-600 hover:bg-indigo-700"><Search className="size-4" /> Apply</Button></>}>
                        <AdminSearchInput value={search} onChange={(event) => setSearch(event.target.value)} onClear={() => setSearch('')} placeholder="Search document or creator..." />
                        <Select value={status} onValueChange={setStatus}><SelectTrigger className="h-10 rounded-xl sm:w-48"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="all">All statuses</SelectItem>{statusOptions.map((option) => <SelectItem key={option} value={option}>{label(option)}</SelectItem>)}</SelectContent></Select>
                        <Select value={environment} onValueChange={setEnvironment}><SelectTrigger className="h-10 rounded-xl sm:w-40"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="all">All environments</SelectItem><SelectItem value="test">Test</SelectItem><SelectItem value="live">Live</SelectItem></SelectContent></Select>
                    </AdminFilterBar>
                </form>
                <AdminTablePanel footer={<PaginationLinks paginator={documents} />}>
                    {documents.data.length === 0 ? <AdminEmptyState icon={Files} title="No settlement documents" description="Documents are generated when eligible creator earnings reach their settlement date." /> : (
                        <table className="min-w-full divide-y divide-slate-200 dark:divide-slate-800">
                            <thead className="bg-slate-50/80 dark:bg-slate-950/60"><tr>{['Document', 'Creator', 'Period', 'Items', 'Total', 'Status', 'Actions'].map((heading) => <th key={heading} className="px-5 py-3.5 text-left text-[11px] font-bold tracking-wider text-slate-500 uppercase">{heading}</th>)}</tr></thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">{documents.data.map((document) => (
                                <tr key={document.id} className="hover:bg-indigo-50/40 dark:hover:bg-indigo-950/10">
                                    <td className="px-5 py-4"><p className="text-sm font-semibold">{document.number}</p><p className="mt-1 text-xs text-slate-400">{label(document.type)} · {document.paymentEnvironment}</p></td>
                                    <td className="px-5 py-4"><p className="text-sm font-semibold">{document.seller?.name ?? 'Deleted creator'}</p><p className="mt-1 text-xs text-slate-400">{document.seller?.mobile}</p></td>
                                    <td className="px-5 py-4 text-sm text-slate-500">{document.periodStart} – {document.periodEnd}<span className="ml-2 text-xs">Batch {document.batchNumber}</span></td>
                                    <td className="px-5 py-4 text-sm">{document.itemsCount}</td>
                                    <td className="px-5 py-4 text-sm font-bold">{money(document.totalPaise, document.currency)}</td>
                                    <td className="px-5 py-4"><AdminStatusBadge tone={tone(document.status)}>{label(document.status)}</AdminStatusBadge></td>
                                    <td className="px-5 py-4"><AdminIconLink icon={Eye} label="Review" href={route('admin.creator-settlements.show', document.id)} /></td>
                                </tr>
                            ))}</tbody>
                        </table>
                    )}
                </AdminTablePanel>
            </div>
        </AppLayout>
    );
}
