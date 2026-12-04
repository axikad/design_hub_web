import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { AlertTriangle, Braces, Camera, Check, Copy, ImageIcon, LoaderCircle, ScanText, Sparkles, Upload } from 'lucide-react';
import { type FormEventHandler, useEffect, useMemo, useState } from 'react';

type Extraction = {
    designName: string | null;
    fileExtension: string | null;
    currentStitchCount: number | null;
    totalStitchCount: number | null;
    colorCount: number | null;
    currentColorNumber: number | null;
    currentColorName: string | null;
    rpm: number | null;
    xPositionMm: number | null;
    yPositionMm: number | null;
    frameNumber: number | null;
    widthMm: number | null;
    heightMm: number | null;
    rawVisibleText: string;
    warnings: string[];
    confidence: number;
};

type Result = {
    file: { name: string; mimeType: string; sizeBytes: number };
    model: string;
    extraction: Extraction;
    rawResponse: Record<string, unknown>;
};

type Props = { enabled: boolean; result: Result | null };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'Screen Extractor', href: '/admin/machine-screen-extractor' },
];

const fields: Array<{ key: keyof Extraction; label: string; type: 'text' | 'number'; step?: string }> = [
    { key: 'designName', label: 'Design name', type: 'text' },
    { key: 'fileExtension', label: 'File extension', type: 'text' },
    { key: 'currentStitchCount', label: 'Current stitch count', type: 'number' },
    { key: 'totalStitchCount', label: 'Total stitch count', type: 'number' },
    { key: 'colorCount', label: 'Total colors', type: 'number' },
    { key: 'currentColorNumber', label: 'Current color number', type: 'number' },
    { key: 'currentColorName', label: 'Current color name', type: 'text' },
    { key: 'rpm', label: 'RPM', type: 'number' },
    { key: 'xPositionMm', label: 'X position (mm)', type: 'number', step: '0.01' },
    { key: 'yPositionMm', label: 'Y position (mm)', type: 'number', step: '0.01' },
    { key: 'frameNumber', label: 'Frame number', type: 'number' },
    { key: 'widthMm', label: 'Width (mm)', type: 'number', step: '0.01' },
    { key: 'heightMm', label: 'Height (mm)', type: 'number', step: '0.01' },
];

function formatBytes(bytes: number) {
    return bytes < 1024 * 1024 ? `${(bytes / 1024).toFixed(1)} KB` : `${(bytes / 1024 / 1024).toFixed(2)} MB`;
}

export default function MachineScreenExtractorPage({ enabled, result }: Props) {
    const { data, setData, post, processing, errors, progress } = useForm({ machineScreen: null as File | null });
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const [draft, setDraft] = useState<Extraction | null>(result?.extraction ?? null);
    const [copied, setCopied] = useState(false);

    useEffect(() => setDraft(result?.extraction ?? null), [result]);
    useEffect(() => () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
    }, [previewUrl]);

    const reviewedJson = useMemo(() => result ? JSON.stringify({ ...result, reviewedValues: draft }, null, 2) : '', [draft, result]);
    const confidence = draft ? Math.max(0, Math.min(100, Math.round((draft.confidence ?? 0) * 100))) : 0;

    const chooseImage = (file: File | null) => {
        setData('machineScreen', file);
        setDraft(null);
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        setPreviewUrl(file ? URL.createObjectURL(file) : null);
    };

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('admin.machine-screen-extractor.extract'), { forceFormData: true, preserveScroll: true });
    };

    const updateField = (key: keyof Extraction, rawValue: string, type: 'text' | 'number') => {
        if (!draft) return;
        setDraft({ ...draft, [key]: rawValue === '' ? null : type === 'number' ? Number(rawValue) : rawValue });
    };

    const copyResponse = async () => {
        await navigator.clipboard.writeText(reviewedJson);
        setCopied(true);
        window.setTimeout(() => setCopied(false), 2000);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Machine Screen Extractor" />
            <div className="mx-auto max-w-6xl space-y-6 p-4 md:p-6">
                <AdminPageHeader title="Machine Screen Extractor" description="Test machine-screen image reading before connecting it to the Add Design flow. Review and edit every detected value." />

                {!enabled ? (
                    <div className="flex gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                        <AlertTriangle className="mt-0.5 size-5 shrink-0" />
                        <p>Google extraction is not configured. Add the existing Google project and service-account path, then clear the application configuration cache.</p>
                    </div>
                ) : null}

                <form onSubmit={submit}>
                    <AdminFormPanel title="Take or upload a machine-screen photo" description="Use a clear, straight photo with the complete screen visible. JPG, PNG or WebP up to 10 MB. The demo does not store the image." icon={Camera}>
                        <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_18rem]">
                            <div className="space-y-3">
                                <Label>Machine-screen image</Label>
                                <div className="flex flex-col gap-3 sm:flex-row">
                                    <Button type="button" variant="outline" className="h-11 rounded-xl" asChild>
                                        <label htmlFor="machineScreenCamera" className="cursor-pointer">
                                            <Camera className="size-4" />
                                            Take photo
                                        </label>
                                    </Button>
                                    <Button type="button" variant="outline" className="h-11 rounded-xl" asChild>
                                        <label htmlFor="machineScreenGallery" className="cursor-pointer">
                                            <Upload className="size-4" />
                                            Choose from gallery
                                        </label>
                                    </Button>
                                </div>
                                <input id="machineScreenCamera" type="file" accept="image/*" capture="environment" className="sr-only" onChange={(event) => chooseImage(event.target.files?.[0] ?? null)} />
                                <input id="machineScreenGallery" type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={(event) => chooseImage(event.target.files?.[0] ?? null)} />
                                <InputError message={errors.machineScreen} />
                                {data.machineScreen ? <p className="text-xs text-slate-500">{data.machineScreen.name} · {formatBytes(data.machineScreen.size)}</p> : null}
                                {progress ? <div className="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div className="h-full bg-indigo-600 transition-all" style={{ width: `${progress.percentage}%` }} /></div> : null}
                                <Button type="submit" disabled={!enabled || processing || !data.machineScreen} className="rounded-xl bg-indigo-600 hover:bg-indigo-700">
                                    {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Sparkles className="size-4" />}
                                    {processing ? 'Reading screen...' : 'Extract details'}
                                </Button>
                            </div>
                            <div className="flex aspect-[4/3] items-center justify-center overflow-hidden rounded-2xl border border-dashed border-slate-300 bg-slate-50 dark:border-slate-700 dark:bg-slate-950/40">
                                {previewUrl ? <img src={previewUrl} alt="Selected machine screen" className="h-full w-full object-contain" /> : <div className="text-center text-slate-400"><ImageIcon className="mx-auto mb-2 size-8" /><p className="text-xs">Image preview</p></div>}
                            </div>
                        </div>
                    </AdminFormPanel>
                </form>

                {result && draft ? (
                    <>
                        <AdminFormPanel title="Review extracted details" description={`${result.file.name} · ${result.model}. AI values are suggestions; edit anything that is incorrect.`} icon={ScanText}>
                            <div className="mb-5 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-950/40">
                                <div className="mb-2 flex items-center justify-between text-sm"><span className="font-medium">Extraction confidence</span><span className={confidence >= 75 ? 'font-bold text-emerald-600' : 'font-bold text-amber-600'}>{confidence}%</span></div>
                                <div className="h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div className={confidence >= 75 ? 'h-full bg-emerald-500' : 'h-full bg-amber-500'} style={{ width: `${confidence}%` }} /></div>
                            </div>
                            {draft.warnings.length > 0 ? <div className="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"><p className="mb-2 font-semibold">Please check these values</p><ul className="list-disc space-y-1 pl-5">{draft.warnings.map((warning, index) => <li key={`${warning}-${index}`}>{warning}</li>)}</ul></div> : null}
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {fields.map((field) => (
                                    <div key={field.key} className="grid gap-2">
                                        <Label htmlFor={field.key}>{field.label}</Label>
                                        <Input id={field.key} type={field.type} step={field.step} value={(draft[field.key] as string | number | null) ?? ''} placeholder="Not detected" onChange={(event) => updateField(field.key, event.target.value, field.type)} className="h-11 rounded-xl" />
                                    </div>
                                ))}
                            </div>
                            <div className="mt-5 grid gap-2">
                                <Label htmlFor="rawVisibleText">All visible text</Label>
                                <textarea id="rawVisibleText" value={draft.rawVisibleText} onChange={(event) => setDraft({ ...draft, rawVisibleText: event.target.value })} rows={6} className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm shadow-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-950" />
                            </div>
                            <p className="mt-4 text-xs leading-5 text-slate-500">Demo only: reviewed values are not saved to a design yet. The next step will connect this reusable result to each Design property image.</p>
                        </AdminFormPanel>

                        <AdminFormPanel title="Full response JSON" description="Includes the original Gemini response and your currently reviewed values." icon={Braces}>
                            <div className="mb-3 flex justify-end"><Button type="button" variant="outline" size="sm" className="rounded-lg" onClick={copyResponse}>{copied ? <Check className="size-4 text-emerald-600" /> : <Copy className="size-4" />}{copied ? 'Copied' : 'Copy JSON'}</Button></div>
                            <pre className="max-h-[36rem] overflow-auto rounded-xl bg-slate-950 p-4 font-mono text-xs leading-5 text-slate-100 shadow-inner"><code>{reviewedJson}</code></pre>
                        </AdminFormPanel>
                    </>
                ) : null}
            </div>
        </AppLayout>
    );
}
