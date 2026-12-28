import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { Braces, Check, CheckCircle2, Copy, FileSearch, LoaderCircle, Ruler, ScanLine, ShieldCheck, Upload } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type InspectionResult = {
    file: { name: string; extension: string; mimeType: string; sizeBytes: number; sha256: string };
    format: { id: string; name: string };
    metadata: {
        label: string | null;
        stitchCount: number | null;
        colorChangeCount: number | null;
        threadColorCount: number | null;
        widthMm: number | null;
        heightMm: number | null;
        preview?: string | null;
        machine?: string | null;
        trimCount?: number | null;
        boundsMm?: { left: number; right: number; top: number; bottom: number };
        finalPositionMm?: { x: number; y: number };
        header?: Record<string, string>;
        version?: number | null;
        pesMetadata?: Record<string, string>;
        pec?: Record<string, number>;
    };
};

type FileResult = { result: InspectionResult } | { name: string; error: string };
type Props = { result: InspectionResult | null; results: FileResult[]; supportedExtensions: string[] };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'File Inspector', href: '/admin/design-file-inspector' },
];

function formatBytes(bytes: number) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / 1024 / 1024).toFixed(2)} MB`;
}

const formatSize = (value: number | null) => value == null ? 'Unavailable' : `${value.toFixed(2)} mm`;

const metricCards = (result: InspectionResult) => [
    { label: 'Stitches', value: result.metadata.stitchCount?.toLocaleString('en-IN') ?? 'Unavailable', icon: ScanLine },
    { label: 'Width', value: formatSize(result.metadata.widthMm), icon: Ruler },
    { label: 'Height', value: formatSize(result.metadata.heightMm), icon: Ruler },
    { label: 'Thread colors', value: result.metadata.threadColorCount?.toString() ?? 'Unavailable', icon: CheckCircle2 },
];

export default function DesignFileInspectorPage({ result, results, supportedExtensions }: Props) {
    const { data, setData, post, processing, errors, progress, clearErrors } = useForm({ designFiles: [] as File[] });
    const entries = result ? [{ result }] : results;
    const [showResult, setShowResult] = useState(true);

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('admin.design-file-inspector.inspect'), { forceFormData: true, preserveScroll: true, onSuccess: () => setShowResult(true) });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Design File Inspector" />
            <div className="mx-auto max-w-5xl space-y-6 p-4 md:p-6">
                <AdminPageHeader
                    title="Design File Inspector"
                    description="Safely inspect stitch-file metadata before connecting extraction to design create, frontend, and mobile flows."
                />

                <form onSubmit={submit}>
                    <AdminFormPanel
                        title="Upload design files"
                        description={`Supported formats: ${supportedExtensions.map((item) => `.${item.toUpperCase()}`).join(', ')}. Select up to 10 files, 32 MB total. Each EMB can be up to 16 MB.`}
                        icon={FileSearch}
                    >
                        <div className="grid gap-3">
                            <Label htmlFor="designFile">Stitch files</Label>
                            <Input
                                id="designFile"
                                type="file"
                                multiple
                                disabled={processing}
                                accept={supportedExtensions.map((item) => `.${item}`).join(',')}
                                required
                                onChange={(event) => {
                                    setShowResult(false);
                                    clearErrors();
                                    setData('designFiles', Array.from(event.target.files ?? []));
                                }}
                                className="h-11 rounded-xl border-slate-200 dark:border-slate-700"
                            />
                            {data.designFiles.length > 0 && (
                                <p className="break-words text-xs text-slate-500">
                                    {data.designFiles.length} selected · {data.designFiles.map((file) => file.name).join(', ')}
                                </p>
                            )}
                            <InputError message={Object.values(errors)[0]} />
                            {progress ? (
                                <div className="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    <div className="h-full bg-indigo-600 transition-all" style={{ width: `${progress.percentage}%` }} />
                                </div>
                            ) : null}
                            <div className="flex justify-end">
                                <Button type="submit" disabled={processing || !data.designFiles.length} className="rounded-xl bg-indigo-600 hover:bg-indigo-700">
                                    {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Upload className="size-4" />}
                                    {processing ? 'Inspecting...' : 'Inspect files'}
                                </Button>
                            </div>
                        </div>
                    </AdminFormPanel>
                </form>

                {showResult && entries.map((entry, index) => (
                    'error' in entry ? (
            <AdminFormPanel key={index} title={entry.name} icon={FileSearch}>
                            <InputError message={entry.error} />
            </AdminFormPanel>
                    ) : <InspectionDetails key={index} result={entry.result} />
                ))}
            </div>
        </AppLayout>
    );
}

function InspectionDetails({ result }: { result: InspectionResult }) {
    const [copied, setCopied] = useState(false);
    const responseJson = JSON.stringify(result, (key, value) => key === 'preview' ? undefined : value, 2);

    const copyResponse = async () => {
        await navigator.clipboard.writeText(responseJson);
        setCopied(true);
        window.setTimeout(() => setCopied(false), 2000);
    };

    return (
        <div className="space-y-4">
            <AdminFormPanel title="Extracted metadata" description={`${result.format.name} · ${result.file.name}`} icon={ShieldCheck}>
                {result.format.id === 'emb' && (
                    <div className="mb-5 flex flex-wrap items-center gap-5">
                        {result.metadata.preview ? (
                            <img src={result.metadata.preview} alt="Embedded EMB preview" className="size-48 rounded-lg border bg-white object-contain" />
                        ) : (
                            <p className="text-sm text-slate-500">Preview unavailable</p>
                        )}
                        <div className="space-y-1 text-sm">
                            <p>Machine {result.metadata.machine || 'Unavailable'}</p>
                            <p>Trims {result.metadata.trimCount ?? 'Unavailable'}</p>
                            {(result.metadata.widthMm == null || result.metadata.heightMm == null) && (
                                <p className="text-amber-700">Check the dimensions in Wilcom. The file lacks a usable size or consistent unit conversion.</p>
                            )}
                        </div>
                    </div>
                )}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {metricCards(result).map(({ label, value, icon: Icon }) => (
                        <div key={label} className="rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-950/40">
                            <Icon className="mb-3 size-4 text-indigo-600 dark:text-indigo-300" />
                            <p className="text-xs font-medium text-slate-500">{label}</p>
                            <p className="mt-1 text-xl font-bold text-slate-950 dark:text-white">{value}</p>
                        </div>
                    ))}
                </div>

                <dl className="mt-5 grid gap-x-8 gap-y-3 border-t border-slate-100 pt-5 text-sm sm:grid-cols-2 dark:border-slate-800">
                    <div className="flex justify-between gap-4"><dt className="text-slate-500">Design label</dt><dd className="font-semibold">{result.metadata.label || 'Not provided'}</dd></div>
                    <div className="flex justify-between gap-4"><dt className="text-slate-500">Color changes</dt><dd className="font-semibold">{result.metadata.colorChangeCount ?? 'Unavailable'}</dd></div>
                    <div className="flex justify-between gap-4"><dt className="text-slate-500">File size</dt><dd className="font-semibold">{formatBytes(result.file.sizeBytes)}</dd></div>
                    <div className="flex justify-between gap-4"><dt className="text-slate-500">MIME type</dt><dd className="font-semibold">{result.file.mimeType}</dd></div>
                </dl>
            </AdminFormPanel>

            <AdminFormPanel title="Integrity details" description="Useful for auditing, duplicate detection, and future API responses." icon={ShieldCheck}>
                <div className="space-y-3 text-sm">
                    <div><p className="text-xs font-medium text-slate-500">SHA-256</p><code className="mt-1 block break-all rounded-xl bg-slate-950 p-3 text-xs text-slate-100">{result.file.sha256}</code></div>
                    <p className="text-xs leading-5 text-slate-500">Demo inspection is read-only. The uploaded temporary file is discarded after the request and no database record is created.</p>
                </div>
            </AdminFormPanel>

            <AdminFormPanel
                title="Metadata JSON"
                description="File details and extracted properties without the preview image."
                icon={Braces}
                        >
                <div className="mb-3 flex justify-end">
                    <Button type="button" variant="outline" size="sm" className="rounded-lg" onClick={copyResponse}>
                        {copied ? <Check className="size-4 text-emerald-600" /> : <Copy className="size-4" />}
                        {copied ? 'Copied' : 'Copy JSON'}
                    </Button>
                </div>
                <pre className="max-h-[32rem] overflow-auto rounded-xl bg-slate-950 p-4 font-mono text-xs leading-5 text-slate-100 shadow-inner">
                    <code>{responseJson}</code>
                </pre>
            </AdminFormPanel>
        </div>
    );
}
