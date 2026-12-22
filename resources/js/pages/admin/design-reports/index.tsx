import { AdminPageHeader } from '@/components/admin/page-header';
import { AdminStatusBadge } from '@/components/admin/admin-status-badge';
import { AdminTablePanel } from '@/components/admin/admin-table-panel';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Flag, LoaderCircle, Search, ShieldCheck } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Report = {
    id: string;
    designId: string;
    designTitle: string;
    creatorName: string | null;
    reporterName: string | null;
    reason: string;
    explanation: string | null;
    status: string;
    moderationNote: string | null;
    createdAt: string;
};

type PageLink = { url: string | null; label: string; active: boolean };
type Props = {
    reports: { data: Report[]; links: PageLink[]; total: number };
    filters: { status: string; reason: string; search: string };
    reasons: string[];
    statuses: string[];
    canManage: boolean;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'Design reports', href: '/admin/design-reports' },
];
const label = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());

function ReviewDialog({ report, statuses, close }: { report: Report; statuses: string[]; close: () => void }) {
    const form = useForm({ status: report.status, moderationNote: report.moderationNote ?? '' });
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        form.patch(route('admin.design-reports.update', report.id), { preserveScroll: true, onSuccess: close });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && close()}>
            <DialogContent className="max-w-xl rounded-2xl">
                <DialogHeader>
                    <DialogTitle>Review design report</DialogTitle>
                    <DialogDescription>{report.designTitle} · {label(report.reason)}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    <div className="rounded-xl bg-slate-50 p-4 text-sm leading-6 text-slate-700 dark:bg-slate-900 dark:text-slate-200">
                        {report.explanation || 'No additional explanation was provided.'}
                    </div>
                    <div className="grid gap-2">
                        <Label>Status</Label>
                        <Select value={form.data.status} onValueChange={(value) => form.setData('status', value)}>
                            <SelectTrigger className="h-11 rounded-xl"><SelectValue /></SelectTrigger>
                            <SelectContent>{statuses.map((status) => <SelectItem key={status} value={status}>{label(status)}</SelectItem>)}</SelectContent>
                        </Select>
                        <InputError message={form.errors.status} />
                    </div>
                    <div className="grid gap-2">
                        <Label>Moderation note</Label>
                        <textarea
                            value={form.data.moderationNote}
                            onChange={(event) => form.setData('moderationNote', event.target.value)}
                            maxLength={1000}
                            rows={4}
                            className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950"
                        />
                        <InputError message={form.errors.moderationNote} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={close}>Cancel</Button>
                        <Button disabled={form.processing} className="bg-indigo-600 hover:bg-indigo-700">
                            {form.processing ? <LoaderCircle className="size-4 animate-spin" /> : <ShieldCheck className="size-4" />} Save review
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function DesignReportsIndex({ reports, filters, reasons, statuses, canManage }: Props) {
    const [reviewing, setReviewing] = useState<Report | null>(null);
    const [search, setSearch] = useState(filters.search);
    const apply = (changes: Partial<Props['filters']>) => router.get('/admin/design-reports', { ...filters, ...changes }, { preserveState: true, replace: true });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Design reports" />
            <div className="space-y-6 p-4 md:p-6">
                <AdminPageHeader title="Design reports" description="Review marketplace safety, copyright, and listing reports submitted by users." />

                <div className="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 md:grid-cols-[1fr_220px_220px_auto] dark:border-slate-800 dark:bg-slate-950">
                    <form onSubmit={(event) => { event.preventDefault(); apply({ search }); }} className="relative">
                        <Search className="absolute top-3.5 left-3 size-4 text-slate-400" />
                        <Input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search report or design" className="h-11 rounded-xl pl-9" />
                    </form>
                    <Select value={filters.status} onValueChange={(status) => apply({ status })}>
                        <SelectTrigger className="h-11 rounded-xl"><SelectValue /></SelectTrigger>
                        <SelectContent><SelectItem value="all">All statuses</SelectItem>{statuses.map((status) => <SelectItem key={status} value={status}>{label(status)}</SelectItem>)}</SelectContent>
                    </Select>
                    <Select value={filters.reason || 'all'} onValueChange={(reason) => apply({ reason: reason === 'all' ? '' : reason })}>
                        <SelectTrigger className="h-11 rounded-xl"><SelectValue placeholder="All reasons" /></SelectTrigger>
                        <SelectContent><SelectItem value="all">All reasons</SelectItem>{reasons.map((reason) => <SelectItem key={reason} value={reason}>{label(reason)}</SelectItem>)}</SelectContent>
                    </Select>
                    <Button onClick={() => apply({ search })} className="h-11 rounded-xl"><Search className="size-4" /> Search</Button>
                </div>

                <AdminTablePanel>
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-200 dark:divide-slate-800">
                            <thead className="bg-slate-50/80 dark:bg-slate-950/60"><tr>
                                {['Design', 'Report', 'Reporter', 'Status', 'Submitted', 'Action'].map((heading) => <th key={heading} className="px-5 py-3.5 text-left text-[11px] font-bold tracking-wider text-slate-500 uppercase">{heading}</th>)}
                            </tr></thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {reports.data.map((report) => <tr key={report.id} className="hover:bg-indigo-50/40 dark:hover:bg-indigo-950/10">
                                    <td className="px-5 py-4"><p className="font-semibold text-slate-900 dark:text-white">{report.designTitle}</p><p className="mt-1 font-mono text-xs text-slate-400">{report.designId}</p><p className="mt-1 text-xs text-slate-500">Creator: {report.creatorName || 'Unknown'}</p></td>
                                    <td className="max-w-sm px-5 py-4"><p className="text-sm font-medium">{label(report.reason)}</p><p className="mt-1 line-clamp-2 text-xs text-slate-500">{report.explanation || 'No explanation'}</p></td>
                                    <td className="px-5 py-4 text-sm text-slate-600 dark:text-slate-300">{report.reporterName || 'Unknown'}</td>
                                    <td className="px-5 py-4"><AdminStatusBadge tone={report.status === 'resolved' ? 'success' : report.status === 'dismissed' ? 'neutral' : 'warning'}>{label(report.status)}</AdminStatusBadge></td>
                                    <td className="px-5 py-4 text-xs text-slate-500">{new Date(report.createdAt).toLocaleString()}</td>
                                    <td className="px-5 py-4">{canManage ? <Button variant="outline" size="sm" onClick={() => setReviewing(report)} className="rounded-lg"><Flag className="size-4" /> Review</Button> : <span className="text-xs text-slate-400">View only</span>}</td>
                                </tr>)}
                                {!reports.data.length ? <tr><td colSpan={6} className="px-5 py-14 text-center text-sm text-slate-500">No reports match these filters.</td></tr> : null}
                            </tbody>
                        </table>
                    </div>
                    {reports.links.length > 3 ? <div className="flex flex-wrap justify-end gap-2 border-t border-slate-200 p-4 dark:border-slate-800">{reports.links.map((page, index) => page.url ? <Link key={index} href={page.url} preserveScroll className={`rounded-lg border px-3 py-1.5 text-sm ${page.active ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-slate-950'}`} dangerouslySetInnerHTML={{ __html: page.label }} /> : null)}</div> : null}
                </AdminTablePanel>
            </div>
            {reviewing ? <ReviewDialog report={reviewing} statuses={statuses} close={() => setReviewing(null)} /> : null}
        </AppLayout>
    );
}
