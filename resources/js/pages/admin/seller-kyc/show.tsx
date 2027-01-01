import { AdminStatusBadge } from '@/components/admin/admin-status-badge';
import { ConfirmDelete } from '@/components/admin/confirm-delete';
import { AdminPageHeader } from '@/components/admin/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    Download,
    FileCheck2,
    FileWarning,
    Landmark,
    MapPin,
    Maximize2,
    MessageSquareWarning,
    ReceiptText,
    RotateCcw,
    RotateCw,
    ShieldCheck,
    UserRoundCheck,
} from 'lucide-react';
import { createContext, useContext, useState, type ReactNode } from 'react';

type KycDocument = {
    id: string;
    type: string;
    name: string;
    mimeType: string;
    sizeBytes: number;
    status: string;
    uploadedAt: string | null;
};

type PayoutChangeRequest = {
    id: string;
    status: string;
    accountHolderName: string;
    accountNumber: string;
    ifsc: string;
    bankName: string | null;
    upiId: string | null;
    proofName: string;
    proofMimeType: string;
    submittedAt: string | null;
};

type InvoiceAuthorization = {
    required: boolean;
    id: string | null;
    status: string;
    agreementVersion: string | null;
    agreementText: string | null;
    acceptedAt: string | null;
    signatureSource: string | null;
    signatureName: string | null;
    signatureMimeType: string | null;
    signatureUrl: string | null;
    approvedAt: string | null;
    approvedBy: string | null;
};

type Profile = {
    canCorrect: boolean;
    states: Record<string, string>;
    id: number;
    status: string;
    reviewNote: string | null;
    sectionReviews: Record<KycSection, SectionReview>;
    seller: { id: string; name: string | null; email: string | null; mobile: string | null };
    sellerType: string | null;
    legalName: string | null;
    businessName: string | null;
    pan: string | null;
    birthOrIncorporationDate: string | null;
    taxStateCode: string | null;
    gstRegistered: boolean;
    gstin: string | null;
    invoiceAuthorization: InvoiceAuthorization;
    declaration: { text: string; signed: boolean; acceptedAt: string | null; previewUrl: string | null; resetToken: string | null };
    address: { addressLine1?: string; addressLine2?: string; city?: string; postalCode?: string };
    bank: {
        accountHolderName: string | null;
        accountNumber: string | null;
        ifsc: string | null;
        bankName: string | null;
        upiId: string | null;
        status: string | null;
    };
    payoutChangeRequest: PayoutChangeRequest | null;
    payoutHistory: Array<{ id: string; bankName: string | null; lastFour: string | null; replacedAt: string | null }>;
    documents: KycDocument[];
    events: { id: number; type: string; from: string | null; to: string; note: string | null; actor: string | null; createdAt: string | null }[];
    submittedAt: string | null;
    verifiedAt: string | null;
};

type Props = { profile: Profile; statusOptions: string[] };
type KycSection = 'identity' | 'address' | 'bank' | 'gst' | 'declaration';
type SectionReview = { status: 'pending' | 'approved' | 'needs_action'; note: string | null; reviewedAt: string | null };

const title = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
const Field = ({ label, value }: { label: string; value: string | null | undefined }) => (
    <div>
        <p className="text-xs font-semibold tracking-wide text-slate-400 uppercase">{label}</p>
        <p className="mt-1 text-sm font-medium break-words text-slate-900">{value || '—'}</p>
    </div>
);

function SectionDecision({ profileId, section, review }: { profileId: number; section: KycSection; review: SectionReview }) {
    const [correctionOpen, setCorrectionOpen] = useState(false);
    const approveForm = useForm({ status: 'approved', note: null as string | null });
    const correctionForm = useForm({ status: 'needs_action', note: review.note ?? '' });
    const pendingForm = useForm({ status: 'pending', note: null as string | null });
    const url = route('admin.seller-kyc.sections.review', [profileId, section]);
    const approve = () => approveForm.put(url, { preserveScroll: true });
    const reset = () => pendingForm.put(url, { preserveScroll: true });
    const requestCorrection = () => correctionForm.put(url, { preserveScroll: true, onSuccess: () => setCorrectionOpen(false) });
    const processing = approveForm.processing || correctionForm.processing || pendingForm.processing;

    return (
        <TooltipProvider delayDuration={150}>
            <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end">
                <AdminStatusBadge tone={review.status === 'approved' ? 'success' : review.status === 'needs_action' ? 'danger' : 'warning'}>
                    {review.status === 'needs_action' ? 'Needs correction' : title(review.status)}
                </AdminStatusBadge>
                <Tooltip>
                    <TooltipTrigger asChild>
                        <Button
                            type="button"
                            size="icon"
                            variant="outline"
                            onClick={approve}
                            disabled={processing || review.status === 'approved'}
                            className="size-9 border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 hover:text-emerald-800"
                            aria-label="Approve section"
                        >
                            <Check className="size-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent>Approve section</TooltipContent>
                </Tooltip>
                <Dialog open={correctionOpen} onOpenChange={setCorrectionOpen}>
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                size="icon"
                                variant="outline"
                                disabled={processing}
                                onClick={() => setCorrectionOpen(true)}
                                className="size-9 border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 hover:text-rose-800"
                                aria-label="Request correction"
                            >
                                <MessageSquareWarning className="size-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>Needs correction</TooltipContent>
                    </Tooltip>
                    <DialogContent className="rounded-2xl sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>Request a correction</DialogTitle>
                            <DialogDescription>Tell the seller exactly what needs to be fixed in this section.</DialogDescription>
                        </DialogHeader>
                        <textarea
                            autoFocus
                            className="min-h-28 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-rose-500"
                            value={correctionForm.data.note}
                            onChange={(event) => correctionForm.setData('note', event.target.value)}
                            placeholder="Example: Upload a clearer Aadhaar front image."
                        />
                        {correctionForm.errors.note && <p className="text-xs text-red-600">{correctionForm.errors.note}</p>}
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={() => setCorrectionOpen(false)}>
                                Cancel
                            </Button>
                            <Button
                                type="button"
                                onClick={requestCorrection}
                                disabled={correctionForm.processing}
                                className="bg-rose-600 hover:bg-rose-700"
                            >
                                Send correction
                            </Button>
                        </div>
                    </DialogContent>
                </Dialog>
                {review.status !== 'pending' && (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                onClick={reset}
                                disabled={processing}
                                className="size-9 text-slate-400 hover:text-slate-700"
                                aria-label="Reset to pending"
                            >
                                <RotateCcw className="size-4" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>Reset to pending</TooltipContent>
                    </Tooltip>
                )}
            </div>
        </TooltipProvider>
    );
}

const PreviewDetails = createContext<ReactNode>(null);

function EditSection({ profile, section }: { profile: Profile; section: Exclude<KycSection, 'declaration'> }) {
    const [open, setOpen] = useState(false);
    const sections: Record<string, Record<string, [string, string | null | undefined]>> = {
        identity: {
            sellerType: ['Seller type', profile.sellerType],
            legalName: ['Legal name', profile.legalName],
            businessName: ['Business name', profile.businessName],
            pan: ['PAN', profile.pan],
            birthOrIncorporationDate: ['Date of birth / incorporation', profile.birthOrIncorporationDate],
        },
        address: {
            addressLine1: ['Address line 1', profile.address.addressLine1],
            addressLine2: ['Address line 2', profile.address.addressLine2],
            city: ['City', profile.address.city],
            taxStateCode: ['State', profile.taxStateCode],
            postalCode: ['PIN code', profile.address.postalCode],
        },
        bank: {
            accountHolderName: ['Account holder', profile.bank.accountHolderName],
            accountNumber: ['Account number', profile.bank.accountNumber],
            confirmAccountNumber: ['Confirm account number', ''],
            ifsc: ['IFSC', profile.bank.ifsc],
            bankName: ['Bank', profile.bank.bankName],
            upiId: ['UPI ID', profile.bank.upiId],
        },
        gst: { gstin: ['GSTIN', profile.gstin] },
    };
    const fields = sections[section];
    const form = useForm<Record<string, string>>(Object.fromEntries(Object.entries(fields).map(([key, [, value]]) => [key, value ?? ''])));
    const label = { identity: 'Edit PAN & identity', address: 'Edit address', bank: 'Edit bank details', gst: 'Edit GSTIN' }[section];
    const sellerTypes = ['individual', 'sole_proprietor', 'partnership', 'llp', 'company', 'other'];
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (form.processing) return;
                form.clearErrors();
                form.setData(Object.fromEntries(Object.entries(fields).map(([key, [, value]]) => [key, value ?? ''])));
                setOpen(next);
            }}
        >
            <DialogTrigger asChild>
                <Button type="button" variant="outline" size="sm">
                    {label}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl">
                <DialogHeader>
                    <DialogTitle>{label}</DialogTitle>
                    <DialogDescription>Compare the details with the seller’s document. Saving keeps this section pending.</DialogDescription>
                </DialogHeader>
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.patch(route('admin.seller-kyc.sections.correct', [profile.id, section]), {
                            preserveScroll: true,
                            onSuccess: () => setOpen(false),
                        });
                    }}
                >
                    {Object.entries(fields).map(([key, [name]]) => (
                        <div key={key} className="space-y-1.5">
                            <Label htmlFor={key}>{name}</Label>
                            {key === 'sellerType' || key === 'taxStateCode' ? (
                                <select
                                    id={key}
                                    className="bg-background h-10 w-full rounded-md border px-3 text-sm"
                                    value={form.data[key]}
                                    onChange={(event) => form.setData(key, event.target.value)}
                                >
                                    <option value="">Select {name.toLowerCase()}</option>
                                    {key === 'sellerType'
                                        ? sellerTypes.map((type) => (
                                              <option key={type} value={type}>
                                                  {title(type)}
                                              </option>
                                          ))
                                        : Object.entries(profile.states).map(([code, state]) => (
                                              <option key={code} value={code}>
                                                  {state} ({code})
                                              </option>
                                          ))}
                                </select>
                            ) : (
                                <Input
                                    id={key}
                                    type={key === 'birthOrIncorporationDate' ? 'date' : 'text'}
                                    value={form.data[key]}
                                    onChange={(event) =>
                                        form.setData(
                                            key,
                                            ['pan', 'ifsc', 'gstin'].includes(key) ? event.target.value.toUpperCase() : event.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(form.errors[key])}
                                />
                            )}
                            {form.errors[key] && (
                                <p role="alert" className="text-sm text-rose-700">
                                    {form.errors[key]}
                                </p>
                            )}
                        </div>
                    ))}
                    {form.errors.section && (
                        <p role="alert" className="text-sm text-rose-700">
                            {form.errors.section}
                        </p>
                    )}
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" disabled={form.processing} onClick={() => setOpen(false)}>
                            Cancel
                        </Button>
                        <Button disabled={form.processing}>Save changes</Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ReviewSection({
    title: heading,
    description,
    icon: Icon,
    fields,
    document,
    profile,
    section,
    review,
}: {
    title: string;
    description: string;
    icon: typeof UserRoundCheck;
    fields: ReactNode;
    document: ReactNode;
    profile: Profile;
    section: Exclude<KycSection, 'declaration'>;
    review: SectionReview;
}) {
    return (
        <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div className="flex flex-col justify-between gap-4 border-b border-slate-100 px-6 py-5 lg:flex-row lg:items-center">
                <div className="flex items-start gap-3">
                    <span className="rounded-xl bg-indigo-50 p-2.5 text-indigo-600">
                        <Icon className="size-5" />
                    </span>
                    <div>
                        <h2 className="text-lg font-bold text-slate-950">{heading}</h2>
                        <p className="mt-1 text-sm text-slate-500">{description}</p>
                    </div>
                </div>
                <div className="flex flex-wrap items-center justify-end gap-2">
                    {profile.canCorrect &&
                        review.status === 'pending' &&
                        (section !== 'gst' || profile.gstRegistered) &&
                        (section !== 'bank' || (!profile.payoutChangeRequest && profile.bank.status !== 'verified')) && (
                            <EditSection profile={profile} section={section} />
                        )}
                    <SectionDecision profileId={profile.id} section={section} review={review} />
                </div>
            </div>
            <div className="space-y-5 p-5 sm:p-6">
                <div className="grid gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-4">{fields}</div>
                <PreviewDetails.Provider value={fields}>
                    <div className="border-t border-slate-100 pt-5">{document}</div>
                </PreviewDetails.Provider>
            </div>
        </section>
    );
}

function RotatableImage({ url, label }: { url: string; label: string }) {
    const [rotation, setRotation] = useState(0);
    const sideways = rotation % 180 !== 0;

    return (
        <div className="flex h-full flex-col">
            <div className="flex items-center justify-center gap-2 border-b border-slate-200 bg-white p-2">
                <Button type="button" variant="outline" size="sm" onClick={() => setRotation((angle) => (angle + 270) % 360)}>
                    <RotateCcw className="size-4" /> Rotate left
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => setRotation((angle) => (angle + 90) % 360)}>
                    <RotateCw className="size-4" /> Rotate right
                </Button>
            </div>
            <div className="[container-type:size] relative min-h-0 flex-1">
                <img
                    src={url}
                    alt={label}
                    className="absolute top-1/2 left-1/2 max-w-none object-contain"
                    style={{
                        width: sideways ? '100cqh' : '100cqw',
                        height: sideways ? '100cqw' : '100cqh',
                        transform: `translate(-50%, -50%) rotate(${rotation}deg)`,
                    }}
                />
            </div>
        </div>
    );
}

function FullPreview({ label, name, url, isPdf, details }: { label: string; name: string; url: string; isPdf: boolean; details?: ReactNode }) {
    const sectionDetails = useContext(PreviewDetails);
    return (
        <DialogContent className="h-[94dvh] max-w-[96vw] grid-rows-[auto_minmax(0,1fr)] gap-3 overflow-hidden rounded-2xl p-4 sm:max-w-[96vw]">
            <DialogHeader className="pr-8">
                <DialogTitle>{label}</DialogTitle>
                <DialogDescription className="truncate">{name}</DialogDescription>
            </DialogHeader>
            <div className="grid min-h-0 grid-rows-[minmax(0,1fr)_minmax(0,32%)] gap-4 md:grid-cols-[minmax(0,1fr)_18rem] md:grid-rows-1">
                <div className="min-h-0 overflow-hidden rounded-xl border border-slate-200 bg-slate-50">
                    {isPdf ? (
                        <iframe src={url} title={label} className="h-full w-full bg-white" />
                    ) : (
                        <RotatableImage key={url} url={url} label={label} />
                    )}
                </div>
                <aside className="grid content-start gap-4 overflow-y-auto rounded-xl bg-slate-50 p-4 sm:grid-cols-2 md:grid-cols-1">
                    {details ?? sectionDetails}
                </aside>
            </div>
        </DialogContent>
    );
}

function DocumentReview({
    document,
    label,
    required = false,
    emptyMessage,
}: {
    document?: KycDocument;
    label: string;
    required?: boolean;
    emptyMessage: string;
}) {
    if (!document)
        return (
            <div className={`rounded-xl border border-dashed p-5 ${required ? 'border-red-200 bg-red-50/70' : 'border-slate-200 bg-slate-50'}`}>
                <div className="flex items-center gap-2">
                    <FileWarning className={`size-5 ${required ? 'text-red-500' : 'text-slate-400'}`} />
                    <p className={`text-sm font-semibold ${required ? 'text-red-800' : 'text-slate-700'}`}>{label}</p>
                </div>
                <p className={`mt-2 text-xs leading-5 ${required ? 'text-red-600' : 'text-slate-500'}`}>{emptyMessage}</p>
            </div>
        );

    const previewUrl = route('admin.seller-kyc.documents.preview', document.id);
    const isPdf = document.mimeType === 'application/pdf';
    const preview = isPdf ? (
        <iframe src={`${previewUrl}#toolbar=0&navpanes=0`} title={`${label} preview`} className="h-full w-full bg-white" />
    ) : (
        <img src={previewUrl} alt={`${label} preview`} className="h-full w-full object-contain" />
    );

    return (
        <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
            <Dialog>
                <div className="group relative h-36 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm sm:h-40">
                    {preview}
                    <DialogTrigger asChild>
                        <button
                            type="button"
                            className="absolute inset-0 flex items-center justify-center bg-slate-950/0 transition group-hover:bg-slate-950/25 focus:bg-slate-950/25 focus:ring-2 focus:ring-indigo-500 focus:outline-none focus:ring-inset"
                            aria-label={`Open ${label} preview`}
                        >
                            <span className="flex items-center gap-2 rounded-full bg-white/95 px-3 py-2 text-xs font-semibold text-slate-900 opacity-0 shadow-lg transition group-focus-within:opacity-100 group-hover:opacity-100">
                                <Maximize2 className="size-4" /> View larger
                            </span>
                        </button>
                    </DialogTrigger>
                </div>
                <FullPreview label={label} name={document.name} url={previewUrl} isPdf={isPdf} />
            </Dialog>
            <div className="mt-3 flex items-center gap-3">
                <span className="rounded-lg bg-emerald-50 p-2 text-emerald-600">
                    <FileCheck2 className="size-5" />
                </span>
                <p className="min-w-0 flex-1 text-sm font-semibold text-slate-900">{label}</p>
                <div className="flex items-center gap-1.5">
                    <AdminStatusBadge tone={document.status === 'verified' ? 'success' : 'neutral'}>{title(document.status)}</AdminStatusBadge>
                    <TooltipProvider delayDuration={150}>
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Button asChild variant="ghost" size="icon" className="size-8 text-slate-500 hover:text-slate-900">
                                    <a href={route('admin.seller-kyc.documents.download', document.id)} aria-label={`Download ${label}`}>
                                        <Download className="size-4" />
                                    </a>
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>Download document</TooltipContent>
                        </Tooltip>
                    </TooltipProvider>
                </div>
            </div>
        </div>
    );
}

function InvoiceAuthorizationReview({ authorization }: { authorization: InvoiceAuthorization }) {
    if (!authorization.required) {
        return (
            <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                Creator invoice authorization is not required for a non-GST seller.
            </div>
        );
    }

    return (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
            <div className="rounded-xl border border-indigo-100 bg-indigo-50/50 p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="font-semibold text-slate-950">Creator-to-TDH invoice authorization</p>
                    <AdminStatusBadge
                        tone={authorization.status === 'approved' ? 'success' : authorization.status === 'needs_correction' ? 'danger' : 'warning'}
                    >
                        {title(authorization.status)}
                    </AdminStatusBadge>
                </div>
                <p className="mt-3 text-sm leading-6 text-slate-600">{authorization.agreementText || 'Authorization terms are unavailable.'}</p>
                <div className="mt-4 grid gap-3 text-xs text-slate-500 sm:grid-cols-2">
                    <p>
                        <span className="font-semibold text-slate-700">Version:</span> {authorization.agreementVersion || '—'}
                    </p>
                    <p>
                        <span className="font-semibold text-slate-700">Accepted:</span>{' '}
                        {authorization.acceptedAt ? new Date(authorization.acceptedAt).toLocaleString() : 'Not accepted'}
                    </p>
                    {authorization.approvedAt && (
                        <p>
                            <span className="font-semibold text-slate-700">Approved:</span> {new Date(authorization.approvedAt).toLocaleString()}
                        </p>
                    )}
                    {authorization.approvedBy && (
                        <p>
                            <span className="font-semibold text-slate-700">Approved by:</span> {authorization.approvedBy}
                        </p>
                    )}
                </div>
            </div>
            {authorization.signatureUrl ? (
                <Dialog>
                    <div className="rounded-xl border border-slate-200 bg-white p-3">
                        <DialogTrigger asChild>
                            <button
                                type="button"
                                className="group relative h-32 w-full overflow-hidden rounded-lg border border-slate-200 bg-white"
                                aria-label="View creator signature"
                            >
                                <img
                                    src={authorization.signatureUrl}
                                    alt="Creator handwritten signature"
                                    className="h-full w-full object-contain p-3"
                                />
                                <span className="absolute inset-0 flex items-center justify-center bg-slate-950/0 transition group-hover:bg-slate-950/20">
                                    <span className="flex items-center gap-2 rounded-full bg-white/95 px-3 py-2 text-xs font-semibold opacity-0 shadow group-hover:opacity-100">
                                        <Maximize2 className="size-4" /> View signature
                                    </span>
                                </span>
                            </button>
                        </DialogTrigger>
                        <div className="mt-3 flex items-center justify-between gap-2">
                            <div>
                                <p className="text-sm font-semibold text-slate-900">Handwritten signature</p>
                                <p className="text-xs text-slate-500">
                                    {authorization.signatureSource ? title(authorization.signatureSource) : 'Provided'}
                                </p>
                            </div>
                            <AdminStatusBadge tone={authorization.acceptedAt ? 'success' : 'warning'}>
                                {authorization.acceptedAt ? 'Accepted' : 'Pending'}
                            </AdminStatusBadge>
                        </div>
                    </div>
                    <FullPreview
                        label="Creator handwritten signature"
                        name={authorization.signatureName ?? 'Invoice authorization'}
                        url={authorization.signatureUrl}
                        isPdf={false}
                    />
                </Dialog>
            ) : (
                <div className="rounded-xl border border-dashed border-red-200 bg-red-50/70 p-5">
                    <FileWarning className="size-5 text-red-500" />
                    <p className="mt-2 text-sm font-semibold text-red-800">Signature missing</p>
                    <p className="mt-1 text-xs leading-5 text-red-600">
                        The creator must draw or upload a signature before this GST section can be approved.
                    </p>
                </div>
            )}
        </div>
    );
}

function PayoutChangeReview({ change }: { change: PayoutChangeRequest }) {
    const [rejectOpen, setRejectOpen] = useState(false);
    const approveForm = useForm<{ note: string | null; payoutAccount?: string }>({ note: null });
    const rejectForm = useForm({ note: '' });
    const previewUrl = route('admin.payout-change-requests.proof', change.id);
    const isPdf = change.proofMimeType === 'application/pdf';
    const bankFields = (
        <>
            <Field label="New account holder" value={change.accountHolderName} />
            <Field label="New account number" value={change.accountNumber} />
            <Field label="New IFSC" value={change.ifsc} />
            <Field label="New bank" value={change.bankName} />
            <Field label="New UPI ID" value={change.upiId} />
        </>
    );
    const approve = () => approveForm.put(route('admin.payout-change-requests.approve', change.id), { preserveScroll: true });
    const reject = () =>
        rejectForm.put(route('admin.payout-change-requests.reject', change.id), {
            preserveScroll: true,
            onSuccess: () => setRejectOpen(false),
        });

    return (
        <div className="rounded-2xl border border-amber-200 bg-amber-50/60 p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div className="flex items-center gap-2">
                        <Landmark className="size-5 text-amber-700" />
                        <h3 className="font-bold text-slate-950">Requested payout replacement</h3>
                    </div>
                    <p className="mt-1 text-xs text-slate-500">
                        Submitted {change.submittedAt ? new Date(change.submittedAt).toLocaleString() : 'recently'}
                    </p>
                </div>
                <AdminStatusBadge tone="warning">Pending review</AdminStatusBadge>
            </div>

            <div className="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">{bankFields}</div>

            <div className="mt-5 grid gap-4 lg:grid-cols-[minmax(0,320px)_1fr] lg:items-end">
                <Dialog>
                    <div className="group relative h-40 overflow-hidden rounded-xl border border-amber-200 bg-white shadow-sm">
                        {isPdf ? (
                            <iframe
                                src={`${previewUrl}#toolbar=0&navpanes=0`}
                                title="Requested bank proof preview"
                                className="h-full w-full bg-white"
                            />
                        ) : (
                            <img src={previewUrl} alt="Requested bank proof" className="h-full w-full object-contain" />
                        )}
                        <DialogTrigger asChild>
                            <button
                                type="button"
                                className="absolute inset-0 flex items-center justify-center bg-slate-950/0 transition hover:bg-slate-950/25"
                                aria-label="Open requested bank proof"
                            >
                                <span className="flex items-center gap-2 rounded-full bg-white/95 px-3 py-2 text-xs font-semibold text-slate-900 opacity-0 shadow-lg transition group-hover:opacity-100">
                                    <Maximize2 className="size-4" /> View proof
                                </span>
                            </button>
                        </DialogTrigger>
                    </div>
                    <FullPreview label="Requested bank proof" name={change.proofName} url={previewUrl} isPdf={isPdf} details={bankFields} />
                </Dialog>

                <div className="flex flex-wrap justify-end gap-2">
                    <Button
                        type="button"
                        onClick={approve}
                        disabled={approveForm.processing || rejectForm.processing}
                        className="bg-emerald-600 hover:bg-emerald-700"
                    >
                        <Check className="size-4" /> Approve change
                    </Button>
                    <Dialog open={rejectOpen} onOpenChange={setRejectOpen}>
                        <DialogTrigger asChild>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={approveForm.processing || rejectForm.processing}
                                className="border-rose-200 text-rose-700 hover:bg-rose-50"
                            >
                                <MessageSquareWarning className="size-4" /> Reject
                            </Button>
                        </DialogTrigger>
                        <DialogContent className="rounded-2xl sm:max-w-md">
                            <DialogHeader>
                                <DialogTitle>Reject payout change</DialogTitle>
                                <DialogDescription>
                                    The current verified bank remains active. Explain what the seller needs to correct.
                                </DialogDescription>
                            </DialogHeader>
                            <textarea
                                autoFocus
                                className="min-h-28 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-rose-500"
                                value={rejectForm.data.note}
                                onChange={(event) => rejectForm.setData('note', event.target.value)}
                                placeholder="Example: Upload a clearer bank proof."
                            />
                            {rejectForm.errors.note && <p className="text-xs text-red-600">{rejectForm.errors.note}</p>}
                            <div className="flex justify-end gap-2">
                                <Button type="button" variant="outline" onClick={() => setRejectOpen(false)}>
                                    Cancel
                                </Button>
                                <Button type="button" onClick={reject} disabled={rejectForm.processing} className="bg-rose-600 hover:bg-rose-700">
                                    Reject request
                                </Button>
                            </div>
                        </DialogContent>
                    </Dialog>
                </div>
            </div>
            {approveForm.errors.payoutAccount && <p className="mt-3 text-xs text-red-600">{approveForm.errors.payoutAccount}</p>}
        </div>
    );
}

export default function SellerKycShow({ profile, statusOptions }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Overview', href: '/dashboard' },
        { title: 'Seller KYC', href: '/admin/seller-kyc' },
        { title: profile.seller.name || profile.legalName || 'Review', href: `/admin/seller-kyc/${profile.id}` },
    ];
    const form = useForm({ status: profile.status === 'verified' ? 'verified' : 'needs_action', note: profile.reviewNote ?? '' });
    const resetForm = useForm({ resetToken: profile.declaration.resetToken });
    const submit = () => form.put(route('admin.seller-kyc.review', profile.id), { preserveScroll: true });
    const document = (type: string) => profile.documents.find((item) => item.type === type);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Seller KYC · ${profile.seller.name || profile.legalName || 'Review'}`} />
            <div className="space-y-6 p-4 md:p-6">
                <AdminPageHeader
                    title="Seller KYC review"
                    description="Compare each seller detail with its supporting document before making a decision."
                    actions={
                        <Button asChild variant="outline" className="rounded-xl">
                            <Link href={route('admin.seller-kyc.index')}>
                                <ArrowLeft className="size-4" /> Back
                            </Link>
                        </Button>
                    }
                />
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                    <div>
                        <p className="font-semibold text-slate-950">{profile.seller.name || profile.legalName || 'Seller'}</p>
                        <p className="mt-1 text-xs text-slate-500">
                            {profile.seller.mobile || 'No mobile'} · {profile.seller.email || 'No email'}
                        </p>
                    </div>
                    <AdminStatusBadge tone={profile.status === 'verified' ? 'success' : profile.status === 'under_review' ? 'warning' : 'neutral'}>
                        {title(profile.status)}
                    </AdminStatusBadge>
                </div>
                <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="space-y-6">
                        <ReviewSection
                            profile={profile}
                            section="identity"
                            review={profile.sectionReviews.identity}
                            title="Identity verification"
                            description="Match the seller's identity and PAN details with the uploaded PAN card."
                            icon={UserRoundCheck}
                            fields={
                                <>
                                    <Field label="Account" value={profile.seller.name} />
                                    <Field label="Seller type" value={profile.sellerType ? title(profile.sellerType) : null} />
                                    <Field label="Legal name" value={profile.legalName} />
                                    <Field label="Business name" value={profile.businessName} />
                                    <Field label="PAN" value={profile.pan} />
                                    <Field label="Date of birth / incorporation" value={profile.birthOrIncorporationDate} />
                                </>
                            }
                            document={
                                <div className="max-w-sm">
                                    <DocumentReview
                                        document={document('pan_card')}
                                        label="PAN card"
                                        required
                                        emptyMessage="Required PAN card has not been uploaded."
                                    />
                                </div>
                            }
                        />
                        <ReviewSection
                            profile={profile}
                            section="address"
                            review={profile.sectionReviews.address}
                            title="Address verification"
                            description="Review the declared address and compare it with the Aadhaar front and back images."
                            icon={MapPin}
                            fields={
                                <>
                                    <Field
                                        label="Address"
                                        value={[profile.address.addressLine1, profile.address.addressLine2].filter(Boolean).join(', ')}
                                    />
                                    <Field label="City" value={profile.address.city} />
                                    <Field label="State code" value={profile.taxStateCode} />
                                    <Field label="PIN code" value={profile.address.postalCode} />
                                </>
                            }
                            document={
                                <div className="grid gap-4 md:grid-cols-2 xl:max-w-3xl">
                                    <DocumentReview
                                        document={document('aadhaar_front')}
                                        label="Aadhaar front"
                                        required
                                        emptyMessage="Required Aadhaar front has not been uploaded."
                                    />
                                    <DocumentReview
                                        document={document('aadhaar_back')}
                                        label="Aadhaar back"
                                        required
                                        emptyMessage="Required Aadhaar back has not been uploaded."
                                    />
                                </div>
                            }
                        />
                        <ReviewSection
                            profile={profile}
                            section="bank"
                            review={profile.sectionReviews.bank}
                            title="Payout bank verification"
                            description="Match payout details with the passbook front page or cancelled cheque."
                            icon={Landmark}
                            fields={
                                <>
                                    <Field label="Account holder" value={profile.bank.accountHolderName} />
                                    <Field label="Account number" value={profile.bank.accountNumber} />
                                    <Field label="IFSC" value={profile.bank.ifsc} />
                                    <Field label="Bank" value={profile.bank.bankName} />
                                    <Field label="UPI ID" value={profile.bank.upiId} />
                                    <Field label="Bank status" value={profile.bank.status ? title(profile.bank.status) : null} />
                                </>
                            }
                            document={
                                <div className="space-y-5">
                                    <div className="max-w-sm">
                                        <DocumentReview
                                            document={document('bank_proof')}
                                            label="Current bank proof"
                                            required
                                            emptyMessage="Required passbook or cancelled-cheque proof has not been uploaded."
                                        />
                                    </div>
                                    {profile.payoutChangeRequest && <PayoutChangeReview change={profile.payoutChangeRequest} />}
                                    {profile.payoutHistory?.length > 0 && (
                                        <div className="mt-4 space-y-2 border-t pt-4">
                                            <h3 className="text-sm font-semibold">Payout history</h3>
                                            {profile.payoutHistory.map((record) => (
                                                <div key={record.id} className="flex flex-wrap justify-between gap-2 text-sm">
                                                    <span>
                                                        {record.bankName || 'Bank account'}
                                                        {record.lastFour && ` · •••• ${record.lastFour}`}
                                                    </span>
                                                    {record.replacedAt && (
                                                        <span className="text-muted-foreground">
                                                            Replaced {new Date(record.replacedAt).toLocaleDateString('en-IN')}
                                                        </span>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            }
                        />
                        <ReviewSection
                            profile={profile}
                            section="gst"
                            review={profile.sectionReviews.gst}
                            title="GST registration"
                            description={
                                profile.gstRegistered
                                    ? 'The seller declared GST registration. Review the GSTIN and certificate if provided.'
                                    : 'The seller declared that they are not GST registered.'
                            }
                            icon={ReceiptText}
                            fields={
                                <>
                                    <Field label="GST registration" value={profile.gstRegistered ? 'Registered' : 'Not registered'} />
                                    {profile.gstRegistered && <Field label="GSTIN" value={profile.gstin} />}
                                </>
                            }
                            document={
                                <div className="space-y-4">
                                    {profile.gstRegistered ? (
                                        <>
                                            <div className="max-w-sm">
                                                <DocumentReview
                                                    document={document('gst_certificate')}
                                                    label="GST certificate"
                                                    required
                                                    emptyMessage="Required GST certificate was not provided."
                                                />
                                            </div>
                                            <InvoiceAuthorizationReview authorization={profile.invoiceAuthorization} />
                                        </>
                                    ) : (
                                        <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                                            No GST document is required for this seller.
                                        </div>
                                    )}
                                </div>
                            }
                        />
                        <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <h2 className="text-lg font-bold text-slate-950">Seller declaration &amp; signature</h2>
                                {profile.declaration.signed && profile.status !== 'verified' ? (
                                    <SectionDecision profileId={profile.id} section="declaration" review={profile.sectionReviews.declaration} />
                                ) : (
                                    <AdminStatusBadge tone={profile.declaration.signed ? 'success' : 'warning'}>
                                        {profile.declaration.signed ? 'Signed' : 'Awaiting signature'}
                                    </AdminStatusBadge>
                                )}
                            </div>
                            <p className="mt-4 text-sm leading-6 text-slate-700">{profile.declaration.text}</p>
                            {profile.declaration.previewUrl && (
                                <Dialog>
                                    <DialogTrigger asChild>
                                        <button type="button" className="mt-4 block w-full max-w-sm text-left">
                                            <img
                                                src={profile.declaration.previewUrl}
                                                alt="Seller signature"
                                                className="h-28 w-full rounded-lg border object-contain"
                                            />
                                            <span className="mt-2 block text-sm text-indigo-700">
                                                View signature ·{' '}
                                                {profile.declaration.acceptedAt && new Date(profile.declaration.acceptedAt).toLocaleString('en-IN')}
                                            </span>
                                        </button>
                                    </DialogTrigger>
                                    <FullPreview
                                        label="Seller signature"
                                        name={profile.legalName ?? profile.seller.name ?? ''}
                                        url={profile.declaration.previewUrl}
                                        isPdf={false}
                                        details={
                                            <>
                                                <Field label="Seller" value={profile.legalName} />
                                                <Field label="Declaration" value={profile.declaration.text} />
                                                <Field
                                                    label="Signed"
                                                    value={
                                                        profile.declaration.acceptedAt &&
                                                        new Date(profile.declaration.acceptedAt).toLocaleString('en-IN')
                                                    }
                                                />
                                            </>
                                        }
                                    />
                                </Dialog>
                            )}
                            {profile.declaration.resetToken && (
                                <div className="mt-4">
                                    {resetForm.processing ? (
                                        <p className="text-sm text-slate-600">Resetting signature…</p>
                                    ) : (
                                        <ConfirmDelete
                                            title="Reset seller signature?"
                                            description={`${profile.seller.name || profile.seller.id} must sign the declaration again before adding designs. Their KYC approval, payout access and invoice authorization will stay intact.`}
                                            triggerLabel="Reset signature"
                                            confirmLabel="Reset signature"
                                            triggerIcon={RotateCcw}
                                            onConfirm={() =>
                                                resetForm.post(route('admin.seller-kyc.declaration.reset', profile.id), { preserveScroll: true })
                                            }
                                        />
                                    )}
                                    {resetForm.errors.resetToken && (
                                        <p role="alert" className="mt-2 text-sm text-rose-700">
                                            {resetForm.errors.resetToken}
                                        </p>
                                    )}
                                </div>
                            )}
                        </section>
                    </div>
                    <aside className="space-y-6 xl:sticky xl:top-6 xl:self-start">
                        <section className="rounded-2xl border border-indigo-100 bg-indigo-50/50 p-6">
                            <div className="flex items-center gap-2">
                                <ShieldCheck className="size-5 text-indigo-600" />
                                <h2 className="font-bold text-slate-950">Final KYC decision</h2>
                            </div>
                            <p className="mt-2 text-xs leading-5 text-slate-500">Every section must be approved before the seller can be verified.</p>
                            <div className="mt-5 space-y-4">
                                <div>
                                    <Label>Status</Label>
                                    <Select value={form.data.status} onValueChange={(value) => form.setData('status', value)}>
                                        <SelectTrigger className="mt-2 bg-white">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {statusOptions.map((status) => (
                                                <SelectItem key={status} value={status}>
                                                    {title(status)}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {form.errors.status && <p className="mt-1 text-xs text-red-600">{form.errors.status}</p>}
                                </div>
                                <div>
                                    <Label htmlFor="review-note">Review note</Label>
                                    <textarea
                                        id="review-note"
                                        className="mt-2 min-h-28 w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-sm outline-none focus:border-indigo-500"
                                        value={form.data.note}
                                        onChange={(event) => form.setData('note', event.target.value)}
                                        placeholder="Explain any action the seller must take."
                                    />
                                    {form.errors.note && <p className="mt-1 text-xs text-red-600">{form.errors.note}</p>}
                                </div>
                                <Button onClick={submit} disabled={form.processing} className="w-full bg-indigo-600 hover:bg-indigo-700">
                                    Save final decision
                                </Button>
                            </div>
                        </section>
                        <section className="rounded-2xl border border-slate-200 bg-white p-6">
                            <h2 className="font-bold text-slate-950">Review history</h2>
                            <div className="mt-4 space-y-4">
                                {profile.events.map((event) => (
                                    <div key={event.id} className="border-l-2 border-slate-200 pl-4">
                                        <p className="text-sm font-semibold text-slate-800">
                                            {title(event.type)} · {title(event.to)}
                                        </p>
                                        <p className="mt-1 text-xs text-slate-400">
                                            {event.actor || 'Seller'} · {event.createdAt ? new Date(event.createdAt).toLocaleString() : ''}
                                        </p>
                                        {event.note && <p className="mt-1 text-xs leading-5 text-slate-600">{event.note}</p>}
                                    </div>
                                ))}
                            </div>
                        </section>
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
