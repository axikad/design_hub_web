import { AdminStatusBadge } from '@/components/admin/admin-status-badge';
import { AdminPageHeader } from '@/components/admin/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { CheckCircle2, Download, RefreshCw } from 'lucide-react';
import { type FormEvent } from 'react';

type Item = { earningId: string; itemType: string; itemId: string; itemName: string; sac: string | null; supplyPaise: number; cgstPaise: number; sgstPaise: number; igstPaise: number; totalPaise: number };
type Document = {
    id: string; number: string; type: string; seller: { name: string; mobile: string } | null; periodStart: string; periodEnd: string; batchNumber: number;
    currency: string; paymentEnvironment: string; subtotalPaise: number; cgstPaise: number; sgstPaise: number; igstPaise: number;
    totalPaise: number; status: string; issuer: Record<string, string | boolean | null>; recipient: Record<string, string | null>;
    generationError: string | null; reviewNote: string | null; generatedAt: string | null; approvedAt: string | null; approvedBy: string | null;
    downloadAvailable: boolean; items: Item[];
};
const label = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
const money = (paise: number, currency: string) => new Intl.NumberFormat('en-IN', { style: 'currency', currency }).format(paise / 100);

export default function CreatorSettlementShow({ document }: { document: Document }) {
    const approve = useForm({ note: document.reviewNote ?? 'Reviewed against the stored creator earnings and authorization.' });
    const retry = useForm({});
    const breadcrumbs: BreadcrumbItem[] = [{ title: 'Overview', href: '/dashboard' }, { title: 'Settlement documents', href: '/admin/creator-settlements' }, { title: document.number, href: `/admin/creator-settlements/${document.id}` }];
    const submitApproval = (event: FormEvent) => { event.preventDefault(); approve.post(route('admin.creator-settlements.approve', document.id)); };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={document.number} />
            <div className="space-y-6 p-4 md:p-6">
                <AdminPageHeader title={document.number} description={`${label(document.type)} · ${document.periodStart} to ${document.periodEnd} · Batch ${document.batchNumber}`} actions={<div className="flex gap-2">{document.downloadAvailable ? <Button asChild variant="outline"><a href={route('admin.creator-settlements.download', document.id)}><Download className="size-4" /> Download PDF</a></Button> : null}<Button asChild variant="outline"><Link href={route('admin.creator-settlements.index')}>Back</Link></Button></div>} />
                <div className="grid gap-6 xl:grid-cols-[1fr_360px]">
                    <div className="space-y-6">
                        <section className="rounded-2xl border bg-white p-5 shadow-sm dark:bg-slate-900"><div className="flex flex-wrap items-center justify-between gap-3"><div><p className="text-sm font-semibold">{document.seller?.name}</p><p className="text-xs text-slate-500">{document.seller?.mobile} · {document.paymentEnvironment}</p></div><AdminStatusBadge tone={['issued', 'approved'].includes(document.status) ? 'success' : document.status === 'failed' ? 'danger' : 'warning'}>{label(document.status)}</AdminStatusBadge></div></section>
                        <section className="overflow-hidden rounded-2xl border bg-white shadow-sm dark:bg-slate-900"><table className="min-w-full divide-y"><thead className="bg-slate-50 dark:bg-slate-950"><tr>{['Item', 'SAC', 'Supply', 'CGST', 'SGST', 'IGST', 'Total'].map((heading) => <th key={heading} className="px-4 py-3 text-left text-xs font-bold uppercase text-slate-500">{heading}</th>)}</tr></thead><tbody className="divide-y">{document.items.map((item) => <tr key={item.earningId}><td className="px-4 py-3"><p className="text-sm font-semibold">{item.itemName}</p><p className="text-xs text-slate-400">{item.itemType} · {item.earningId}</p></td><td className="px-4 py-3 text-sm">{item.sac ?? '—'}</td><td className="px-4 py-3 text-sm">{money(item.supplyPaise, document.currency)}</td><td className="px-4 py-3 text-sm">{money(item.cgstPaise, document.currency)}</td><td className="px-4 py-3 text-sm">{money(item.sgstPaise, document.currency)}</td><td className="px-4 py-3 text-sm">{money(item.igstPaise, document.currency)}</td><td className="px-4 py-3 text-sm font-bold">{money(item.totalPaise, document.currency)}</td></tr>)}</tbody></table></section>
                    </div>
                    <aside className="space-y-5">
                        <section className="rounded-2xl border bg-white p-5 shadow-sm dark:bg-slate-900"><h2 className="font-semibold">Document totals</h2><dl className="mt-4 space-y-3 text-sm"><Total label="Creator supply" value={money(document.subtotalPaise, document.currency)} /><Total label="CGST" value={money(document.cgstPaise, document.currency)} /><Total label="SGST" value={money(document.sgstPaise, document.currency)} /><Total label="IGST" value={money(document.igstPaise, document.currency)} /><Total label="Payout total" value={money(document.totalPaise, document.currency)} strong /></dl></section>
                        {document.status === 'failed' ? <section className="rounded-2xl border border-rose-200 bg-rose-50 p-5"><h2 className="font-semibold text-rose-900">Generation failed</h2><p className="mt-2 text-sm text-rose-700">{document.generationError}</p><Button className="mt-4" disabled={retry.processing} onClick={() => retry.post(route('admin.creator-settlements.retry', document.id))}><RefreshCw className="size-4" /> Retry same document</Button></section> : null}
                        {document.status === 'pending_review' ? <form onSubmit={submitApproval} className="rounded-2xl border border-indigo-200 bg-indigo-50 p-5"><h2 className="font-semibold text-indigo-950">Approve document</h2><p className="mt-1 text-xs text-indigo-700">Approval locks this document for seller download.</p><Input className="mt-4 bg-white" value={approve.data.note} onChange={(event) => approve.setData('note', event.target.value)} /><Button className="mt-3 w-full" disabled={approve.processing}><CheckCircle2 className="size-4" /> Approve</Button>{approve.errors.note ? <p className="mt-2 text-xs text-rose-600">{approve.errors.note}</p> : null}</form> : null}
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}

function Total({ label: text, value, strong = false }: { label: string; value: string; strong?: boolean }) {
    return <div className={`flex justify-between gap-4 ${strong ? 'border-t pt-3 font-bold' : ''}`}><dt className="text-slate-500">{text}</dt><dd>{value}</dd></div>;
}
