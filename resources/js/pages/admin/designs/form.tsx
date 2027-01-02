import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { MarketplacePricingPreview } from '@/components/marketplace-pricing-preview';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useDesignUploads } from '@/hooks/use-design-uploads';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    FileArchive,
    Layers3,
    LoaderCircle,
    Plus,
    Save,
    Sparkles,
    Tag,
    Trash2,
    TriangleAlert,
    UserRound,
    X,
} from 'lucide-react';
import { type FormEventHandler, useEffect, useRef, useState } from 'react';

type OwnerOption = { id: string; label: string };
type TypeOption = { id: string; name: string };
type CategoryOption = { id: string; name: string; types: TypeOption[] };
type MachineTypeOption = { id: string; name: string; categories: CategoryOption[] };
type DesignFieldKey =
    | 'title'
    | 'machineType'
    | 'category'
    | 'designTypes'
    | 'designSpecifications'
    | 'sequenceType'
    | 'designFileType'
    | 'previewImages'
    | 'stitchFiles'
    | 'pricing';
type SpecificationFieldKey = 'image' | 'nameOrNumber' | 'stitchCount' | 'needle' | 'area' | 'height' | 'width';
type DesignFormConfig = Record<DesignFieldKey, boolean> & {
    required: Record<DesignFieldKey, boolean>;
    specificationModes: { designProperty: boolean; technicalSpecifications: boolean };
    specificationFields: Record<SpecificationFieldKey, boolean> & { required: Record<SpecificationFieldKey, boolean> };
};
type MachineOption = { id: string; name: string; designFormConfig: DesignFormConfig; machineTypes: MachineTypeOption[] };
type FileTypeOption = { id: string; name: string; extension: string; machineIds: string[] };
type Channel = 'A' | 'B' | 'C' | 'D' | 'E' | 'F' | 'G' | 'H';
type ChannelCounts = Partial<Record<Channel, number | null>>;
const channelKeys = ['sequinUsed', 'beadUsed'] as const;
const channels: Channel[] = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

function ChannelRows({
    values,
    onChange,
}: {
    values: MachineScreenData['values'];
    onChange: (key: (typeof channelKeys)[number], counts: ChannelCounts | null) => void;
}) {
    return (
        <div className="mt-5 space-y-4">
            {channelKeys.map((key) => (
                <fieldset key={key}>
                    <legend className="mb-2 text-sm font-semibold">{key === 'sequinUsed' ? 'Sequin Used' : 'Bead Used'}</legend>
                    <div className="grid grid-cols-4 gap-2 sm:grid-cols-8">
                        {channels.map((channel) => (
                            <label key={channel} className="grid gap-1 text-sm">
                                {channel}
                                <Input
                                    type="text"
                                    inputMode="numeric"
                                    placeholder="—"
                                    className={inputClass}
                                    value={values[key]?.[channel] ?? ''}
                                    onChange={(event) => {
                                        const text = event.target.value;
                                        if (!/^\d*$/.test(text) || !Number.isSafeInteger(Number(text))) return;
                                        const counts = { ...values[key], [channel]: text === '' ? null : Number(text) };
                                        onChange(key, Object.values(counts).some((count) => count != null) ? counts : null);
                                    }}
                                />
                            </label>
                        ))}
                    </div>
                </fieldset>
            ))}
        </div>
    );
}

type MachineScreenValues = {
    sequinUsed?: ChannelCounts | null;
    beadUsed?: ChannelCounts | null;
    designName: string | null;
    fileExtension: string | null;
    currentStitchCount: number | null;
    totalStitchCount: number | null;
    needle: number | null;
    areaMm: number | null;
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
type MachineScreenData = {
    model: string;
    sourceFileName: string | null;
    extractedAt: string;
    values: Partial<MachineScreenValues>;
};
type MachineScreenResponse = {
    file: { name: string };
    model: string;
    extraction: MachineScreenValues;
};
type VariantInput = {
    typeId: string;
    customTypeName: string;
    image: File | null;
    imageUri: string | null;
    imageName: string | null;
    removeImage: boolean;
    machineScreenData: MachineScreenData | null;
    specificationMode: 'design_property' | 'technical';
    nameOrNumber: string;
    stitchCount: string;
    needle: string;
    area: string;
    height: string;
    width: string;
};
type DesignForm = {
    id?: string;
    title?: string;
    ownerId?: string;
    machineId?: string | null;
    machineTypeId?: string | null;
    categoryId?: string | null;
    designFileTypeId?: string | null;
    sequenceType?: string;
    priceRupees: string;
    variants?: Array<Omit<VariantInput, 'image' | 'removeImage'>>;
    images?: { name: string; uri: string; thumbnailUri?: string | null }[];
    files?: { name: string }[];
};
type Props = {
    design: DesignForm | null;
    owners: OwnerOption[];
    canChooseSeller: boolean;
    catalog: MachineOption[];
    defaultDesignFormConfig: DesignFormConfig;
    fileTypes: FileTypeOption[];
    machineScreenExtractionEnabled: boolean;
};

const uniqueCategories = (categories: CategoryOption[]) => Array.from(new Map(categories.map((category) => [category.id, category])).values());

const selectClass = 'h-11 rounded-xl border-slate-200 dark:border-slate-700';
const inputClass = 'h-11 rounded-xl border-slate-200 focus-visible:border-indigo-500 dark:border-slate-700';
const machineScreenFields: Array<{ key: keyof MachineScreenValues; label: string; type: 'text' | 'number'; step?: string }> = [
    { key: 'designName', label: 'Name or number', type: 'text' },
    { key: 'totalStitchCount', label: 'Stitch count', type: 'number' },
    { key: 'needle', label: 'Needle', type: 'number' },
    { key: 'areaMm', label: 'Area (mm)', type: 'number', step: '0.01' },
    { key: 'heightMm', label: 'Height (mm)', type: 'number', step: '0.01' },
    { key: 'widthMm', label: 'Width (mm)', type: 'number', step: '0.01' },
];

const defaultSpecificationMode = (config?: DesignFormConfig): VariantInput['specificationMode'] =>
    config?.specificationModes.technicalSpecifications ? 'technical' : 'design_property';

const emptyVariant = (typeId: string, specificationMode: VariantInput['specificationMode'] = 'technical'): VariantInput => ({
    typeId,
    customTypeName: '',
    image: null,
    imageUri: null,
    imageName: null,
    removeImage: false,
    machineScreenData: null,
    specificationMode,
    nameOrNumber: '',
    stitchCount: '0',
    needle: '0',
    area: '0',
    height: '0',
    width: '0',
});

function onlyOption<T>(options?: T[]): T | undefined {
    return options?.length === 1 ? options[0] : undefined;
}

export default function AdminDesignForm({
    design,
    owners,
    canChooseSeller,
    catalog,
    defaultDesignFormConfig,
    fileTypes,
    machineScreenExtractionEnabled,
}: Props) {
    const initialMachine =
        catalog.find((machine) => machine.id === design?.machineId || machine.machineTypes.some((type) => type.id === design?.machineTypeId)) ??
        onlyOption(catalog);
    const initialConfig = initialMachine?.designFormConfig;
    const initialMachineType = initialConfig?.machineType
        ? (initialMachine?.machineTypes.find((type) => type.id === design?.machineTypeId) ?? onlyOption(initialMachine?.machineTypes))
        : undefined;
    const initialCategories = initialConfig?.machineType
        ? (initialMachineType?.categories ?? [])
        : uniqueCategories(initialMachine?.machineTypes.flatMap((type) => type.categories) ?? []);
    const initialCategory =
        initialCategories.find((category) => category.id === design?.categoryId) ??
        (initialConfig?.category ? onlyOption(initialCategories) : undefined);
    const initialFileTypes = fileTypes.filter((fileType) => fileType.machineIds.includes(initialMachine?.id ?? ''));
    const initialFileType = initialConfig?.designFileType
        ? (initialFileTypes.find((fileType) => fileType.id === design?.designFileTypeId) ?? onlyOption(initialFileTypes))
        : undefined;
    const editing = Boolean(design?.id);
    const [pendingSpecificationMode, setPendingSpecificationMode] = useState<VariantInput['specificationMode'] | null>(null);
    const [extractingVariantIndex, setExtractingVariantIndex] = useState<number | null>(null);
    const [extractionError, setExtractionError] = useState<{ variantIndex: number; message: string } | null>(null);
    const [machineScreenReview, setMachineScreenReview] = useState<{ variantIndex: number; data: MachineScreenData } | null>(null);
    const initialSpecificationMode = design?.variants?.[0]?.specificationMode ?? defaultSpecificationMode(initialConfig);
    const [emptySelectionMode, setEmptySelectionMode] = useState(initialSpecificationMode);
    const [customTypeDraft, setCustomTypeDraft] = useState<string | null>(null);
    const [customTypeError, setCustomTypeError] = useState('');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Overview', href: '/dashboard' },
        { title: 'Designs', href: '/admin/designs' },
        { title: editing ? 'Edit design' : 'Add design', href: '#' },
    ];
    const form = useForm({
        ownerId: design?.ownerId ?? onlyOption(owners)?.id ?? '',
        title: design?.title ?? '',
        machineId: initialMachine?.id ?? '',
        machineTypeId: initialMachineType?.id ?? '',
        categoryId: initialCategory?.id ?? '',
        designFileTypeId: initialFileType?.id ?? '',
        sequenceType: design?.sequenceType?.toString() ?? '0',
        priceRupees: design?.priceRupees ?? '',
        variants: design?.variants?.length
            ? design.variants.map<VariantInput>((variant) => ({
                  ...variant,
                  specificationMode: initialSpecificationMode,
                  customTypeName: variant.customTypeName ?? '',
                  image: null,
                  imageUri: variant.imageUri ?? null,
                  imageName: variant.imageName ?? null,
                  removeImage: false,
                  stitchCount: variant.stitchCount.toString(),
                  needle: variant.needle.toString(),
                  area: variant.area.toString(),
                  height: variant.height.toString(),
                  width: variant.width.toString(),
              }))
            : [],
        previewImages: [] as File[],
        stitchFiles: [] as File[],
    });
    const { data, setData, post, errors } = form;
    const uploads = useDesignUploads<string>();
    const [preparing, setPreparing] = useState(false);
    const [saveError, setSaveError] = useState('');
    const processing = preparing || form.processing;
    const accessErrors = errors as Record<string, string | undefined>;
    const readingMachineScreen = extractingVariantIndex !== null;
    const deselectedVariants = useRef(new Map<string, VariantInput>());
    const selectedMachine = catalog.find((machine) => machine.id === data.machineId);
    const config = selectedMachine?.designFormConfig ?? defaultDesignFormConfig;
    const machineTypes = selectedMachine?.machineTypes ?? [];
    const categories = config?.machineType
        ? (machineTypes.find((type) => type.id === data.machineTypeId)?.categories ?? [])
        : uniqueCategories(machineTypes.flatMap((type) => type.categories));
    const types = categories.find((category) => category.id === data.categoryId)?.types ?? [];
    const availableFileTypes = fileTypes.filter((fileType) => fileType.machineIds.includes(data.machineId));
    const specificationMode = data.variants[0]?.specificationMode ?? emptySelectionMode;

    const closeCustomType = () => {
        setCustomTypeDraft(null);
        setCustomTypeError('');
    };

    const selectMachine = (machineId: string) => {
        closeCustomType();
        deselectedVariants.current.clear();
        setExtractionError(null);
        const machine = catalog.find((item) => item.id === machineId);
        const machineConfig = machine?.designFormConfig;
        setEmptySelectionMode(defaultSpecificationMode(machineConfig));
        const machineType = machineConfig?.machineType ? onlyOption(machine?.machineTypes) : undefined;
        const availableCategories = machineConfig?.machineType
            ? (machineType?.categories ?? [])
            : uniqueCategories(machine?.machineTypes.flatMap((type) => type.categories) ?? []);
        const category = machineConfig?.category ? onlyOption(availableCategories) : undefined;
        const fileTypeId = onlyOption(fileTypes.filter((fileType) => fileType.machineIds.includes(machineId)))?.id ?? '';
        setData((current) => ({
            ...current,
            machineId,
            title: machineConfig?.title ? current.title : '',
            machineTypeId: machineConfig?.machineType ? (machineType?.id ?? '') : '',
            categoryId: category?.id ?? '',
            variants: [],
            designFileTypeId: machineConfig?.designFileType ? fileTypeId : '',
            sequenceType: machineConfig?.sequenceType ? current.sequenceType : '',
        }));
    };
    const selectMachineType = (machineTypeId: string) => {
        closeCustomType();
        deselectedVariants.current.clear();
        setExtractionError(null);
        setEmptySelectionMode(defaultSpecificationMode(config));
        const category = config?.category ? onlyOption(machineTypes.find((type) => type.id === machineTypeId)?.categories) : undefined;
        setData((current) => ({
            ...current,
            machineTypeId,
            categoryId: category?.id ?? '',
            variants: [],
        }));
    };
    const selectCategory = (categoryId: string) => {
        closeCustomType();
        deselectedVariants.current.clear();
        setExtractionError(null);
        setEmptySelectionMode(defaultSpecificationMode(config));
        setData((current) => ({
            ...current,
            categoryId,
            variants: [],
        }));
    };
    const appendVariant = (variant: VariantInput) => {
        const first = data.variants[0];
        const next = first ? { ...variant, nameOrNumber: first.nameOrNumber, needle: first.needle, area: first.area } : variant;
        setData('variants', [...data.variants, next]);
    };
    const toggleType = (typeId: string) => {
        const selectedIndex = data.variants.findIndex((variant) => variant.typeId === typeId);
        if (selectedIndex >= 0) {
            deselectedVariants.current.set(typeId, data.variants[selectedIndex]);
            removeVariant(selectedIndex);
            return;
        }
        const draft = deselectedVariants.current.get(typeId);
        appendVariant(draft?.specificationMode === specificationMode ? draft : emptyVariant(typeId, specificationMode));
        form.clearErrors('variants');
    };
    const addCustomType = () => {
        if (customTypeDraft === null) return;
        const name = customTypeDraft.trim().replace(/\s+/g, ' ');
        if (!name) {
            setCustomTypeError('Enter a design type name.');
            return;
        }

        const normalizedName = name.toLowerCase();
        const alreadyExists =
            types.some((type) => type.name.trim().toLowerCase() === normalizedName) ||
            data.variants.some((variant) => variant.customTypeName.trim().replace(/\s+/g, ' ').toLowerCase() === normalizedName);
        if (alreadyExists) {
            setCustomTypeError('This design type name already exists. Enter a different name.');
            return;
        }

        appendVariant({ ...emptyVariant('', specificationMode), customTypeName: name });
        form.clearErrors('variants');
        closeCustomType();
    };
    const removeVariant = (index: number) => {
        if (data.variants.length === 1) setEmptySelectionMode(specificationMode);
        setData(
            'variants',
            data.variants.filter((_, variantIndex) => variantIndex !== index),
        );
        setExtractionError(null);
        form.clearErrors('variants', ...(Object.keys(errors).filter((key) => key.startsWith('variants.')) as (keyof typeof data)[]));
    };
    const updateVariant = <K extends keyof VariantInput>(index: number, field: K, value: VariantInput[K]) => {
        const shared = index === 0 && ['nameOrNumber', 'needle', 'area'].includes(field);
        setData(
            'variants',
            data.variants.map((variant, variantIndex) => (shared || variantIndex === index ? { ...variant, [field]: value } : variant)),
        );
    };
    const updateVariantFields = (index: number, fields: Partial<VariantInput>) => {
        setData(
            'variants',
            data.variants.map((variant, variantIndex) => (variantIndex === index ? { ...variant, ...fields } : variant)),
        );
    };
    const extractMachineScreen = async (index: number) => {
        const image = data.variants[index]?.image;

        if (!image) {
            setExtractionError({ variantIndex: index, message: 'Select a new machine-screen image before reading its details.' });
            return;
        }

        setExtractingVariantIndex(index);
        setExtractionError(null);
        const body = new FormData();
        body.append('machineScreen', image);

        try {
            const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
            const response = await fetch(route('admin.designs.extract-machine-screen'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
                body,
            });
            const payload = (await response.json()) as MachineScreenResponse & { message?: string; errors?: { machineScreen?: string[] } };

            if (!response.ok) {
                throw new Error(payload.errors?.machineScreen?.[0] ?? payload.message ?? 'Machine-screen details could not be read.');
            }

            setMachineScreenReview({
                variantIndex: index,
                data: {
                    model: payload.model,
                    sourceFileName: payload.file.name,
                    extractedAt: new Date().toISOString(),
                    values: payload.extraction,
                },
            });
        } catch (error) {
            setExtractionError({
                variantIndex: index,
                message: error instanceof Error ? error.message : 'Machine-screen details could not be read.',
            });
        } finally {
            setExtractingVariantIndex(null);
        }
    };
    const reviewSavedMachineScreen = (index: number) => {
        const variant = data.variants[index];
        setMachineScreenReview({
            variantIndex: index,
            data: variant.machineScreenData ?? {
                model: 'manual',
                sourceFileName: variant.image?.name ?? variant.imageName,
                extractedAt: new Date().toISOString(),
                values: {},
            },
        });
    };
    const updateMachineScreenReview = (key: keyof MachineScreenValues, rawValue: string, type: 'text' | 'number') => {
        setMachineScreenReview((current) => {
            if (!current) return current;

            return {
                ...current,
                data: {
                    ...current.data,
                    values: {
                        ...current.data.values,
                        [key]: rawValue === '' ? null : type === 'number' ? Number(rawValue) : rawValue,
                    },
                },
            };
        });
    };
    const applyMachineScreenReview = () => {
        if (!machineScreenReview) return;
        updateVariant(machineScreenReview.variantIndex, 'machineScreenData', machineScreenReview.data);
        setMachineScreenReview(null);
    };
    const requestSpecificationMode = (mode: VariantInput['specificationMode']) => {
        if (mode === specificationMode) return;

        const hasDiscardedData = data.variants.some((variant) =>
            mode === 'design_property'
                ? [variant.stitchCount, variant.needle, variant.area, variant.height, variant.width].some((value) => value.trim() !== '')
                : Boolean(variant.image || variant.imageUri),
        );
        if (hasDiscardedData) {
            setPendingSpecificationMode(mode);
            return;
        }

        commitSpecificationMode(mode);
    };

    const commitSpecificationMode = (mode: VariantInput['specificationMode']) => {
        setPendingSpecificationMode(null);
        deselectedVariants.current.clear();
        setEmptySelectionMode(mode);

        setData(
            'variants',
            data.variants.map((variant) => ({
                ...variant,
                specificationMode: mode,
                ...(mode === 'design_property'
                    ? { stitchCount: '', needle: '', area: '', height: '', width: '' }
                    : {
                          image: null,
                          imageUri: null,
                          imageName: null,
                          removeImage: Boolean(variant.imageUri || variant.image),
                          machineScreenData: null,
                      }),
            })),
        );
    };
    const stitchFileCount = data.stitchFiles.length || (design?.files?.length ?? 0);
    const missingSpecificationCount = stitchFileCount - data.variants.length;
    const specificationCountError =
        config?.designSpecifications && config.stitchFiles && missingSpecificationCount > 0
            ? `You attached ${stitchFileCount} stitch file${stitchFileCount === 1 ? '' : 's'}. Add ${missingSpecificationCount} more design specification${missingSpecificationCount === 1 ? '' : 's'} to continue.`
            : undefined;

    const requestJson = async (url: string, body: FormData | string, signal?: AbortSignal) => {
        const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                ...(typeof body === 'string' ? { 'Content-Type': 'application/json' } : {}),
            },
            body,
            signal,
        });
        const result = await response.json().catch(() => null);
        if (!response.ok) {
            const messages = Object.entries<string[]>(result?.errors ?? {});
            if (typeof body === 'string') {
                messages.forEach(([key, values]) => form.setError(key as keyof typeof data, values[0]));
            }
            throw new Error(messages[0]?.[1][0] || result?.message || 'Unable to save the design. Please try again.');
        }
        return result;
    };
    const stageFile = (kind: 'previewImages' | 'stitchFiles') => async (file: File, signal: AbortSignal) => {
        const body = new FormData();
        body.append('file', file);
        const result = await requestJson(route('admin.designs.stage', { kind, design: design?.id }), body, signal);
        if (!result?.token) throw new Error('The file upload did not finish. Please retry.');
        return result.token as string;
    };
    const submit: FormEventHandler = async (event) => {
        event.preventDefault();
        if (processing || specificationCountError || customTypeDraft !== null) return;
        setPreparing(true);
        setSaveError('');
        form.clearErrors();
        try {
            const previews = config.previewImages ? data.previewImages : [];
            const stitches = config.stitchFiles ? data.stitchFiles : [];
            const result = await requestJson(
                route('admin.designs.validate', { design: design?.id }),
                JSON.stringify({
                    ...data,
                    previewImages: undefined,
                    stitchFiles: undefined,
                    variants: data.variants.map((variant) => ({ ...variant, image: undefined })),
                    previewCount: previews.length,
                    stitchCount: stitches.length,
                    pendingImages: data.variants.flatMap((variant, index) => (variant.image ? [index] : [])),
                }),
            );
            if (!result?.valid) throw new Error('Could not validate the design. Please retry.');
            const previewTask = !previews.length
                ? Promise.resolve([])
                : uploads.error
                  ? uploads.selectPreviews(previews, stageFile('previewImages'))
                  : uploads.previews.current;
            const [previewImages, stitchFiles] = await Promise.allSettled([previewTask, uploads.upload(stitches, stageFile('stitchFiles'))]);
            if (previewImages.status === 'rejected') throw previewImages.reason;
            if (stitchFiles.status === 'rejected') {
                form.setError('stitchFiles', stitchFiles.reason.message);
                throw stitchFiles.reason;
            }
            form.transform((payload) => ({
                ...payload,
                previewImages: [],
                stitchFiles: [],
                staged: { previewImages: previewImages.value, stitchFiles: stitchFiles.value },
                ...(editing ? { _method: 'put' } : {}),
            }));
            post(editing ? route('admin.designs.update', design?.id) : route('admin.designs.store'), {
                forceFormData: true,
                preserveState: true,
                preserveScroll: true,
                onError: (messages) => {
                    setSaveError(Object.values(messages)[0] || 'Check the highlighted fields.');
                    if (messages.previewImages) uploads.invalidatePreviews();
                },
            });
        } catch (failure) {
            setSaveError(failure instanceof Error ? failure.message : 'Unable to save the design. Please try again.');
        } finally {
            setPreparing(false);
        }
    };
    const cannotSubmit =
        processing ||
        customTypeDraft !== null ||
        Boolean(specificationCountError) ||
        !data.ownerId ||
        !data.machineId ||
        Boolean(config?.required.title && !data.title.trim()) ||
        Boolean(config?.required.machineType && !data.machineTypeId) ||
        Boolean(config?.required.category && !data.categoryId) ||
        Boolean(config?.required.designTypes && !data.variants.length) ||
        Boolean(config?.required.designFileType && !data.designFileTypeId);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={editing ? 'Edit design' : 'Add design'} />
            <Dialog open={pendingSpecificationMode !== null} onOpenChange={(open) => !open && setPendingSpecificationMode(null)}>
                <DialogContent className="rounded-2xl sm:max-w-md">
                    <DialogHeader>
                        <div className="mb-2 flex size-11 items-center justify-center rounded-xl bg-amber-50 text-amber-600 dark:bg-amber-950/40 dark:text-amber-300">
                            <TriangleAlert className="size-5" />
                        </div>
                        <DialogTitle className="text-left">
                            Change to {pendingSpecificationMode === 'design_property' ? 'Design property' : 'Technical specifications'}?
                        </DialogTitle>
                        <DialogDescription className="text-left leading-6">
                            This global switch applies to{' '}
                            {data.variants
                                .map((variant, index) => {
                                    const type = types.find((option) => option.id === variant.typeId);
                                    return type?.name || variant.customTypeName || `Custom type ${index + 1}`;
                                })
                                .join(', ')}
                            . The entered{' '}
                            {pendingSpecificationMode === 'design_property'
                                ? 'stitch count, needle, area, height and width'
                                : 'design property images'}{' '}
                            will be removed. You will need to enter the required fields again.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" className="rounded-xl" onClick={() => setPendingSpecificationMode(null)}>
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            className="rounded-xl bg-amber-600 font-semibold text-white hover:bg-amber-700"
                            onClick={() => pendingSpecificationMode && commitSpecificationMode(pendingSpecificationMode)}
                        >
                            Change mode
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <Dialog open={machineScreenReview !== null} onOpenChange={(open) => !open && setMachineScreenReview(null)}>
                <DialogContent className="max-h-[90vh] overflow-y-auto rounded-2xl sm:max-w-3xl">
                    <DialogHeader>
                        <div className="mb-2 flex size-11 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950/40 dark:text-indigo-300">
                            <Sparkles className="size-5" />
                        </div>
                        <DialogTitle className="text-left">Review machine-screen details</DialogTitle>
                        <DialogDescription className="text-left leading-6">
                            Check the counts against the image. Leave unknown channels blank and enter 0 for confirmed zeros.
                        </DialogDescription>
                    </DialogHeader>
                    {machineScreenReview ? (
                        <div className="space-y-5 py-2">
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-900">
                                <div>
                                    <p className="font-semibold text-slate-900 dark:text-white">
                                        {machineScreenReview.data.sourceFileName ?? 'Machine-screen image'}
                                    </p>
                                    <p className="text-xs text-slate-500">
                                        {machineScreenReview.data.model === 'manual'
                                            ? 'Manual entry'
                                            : `Detected with ${machineScreenReview.data.model}`}
                                    </p>
                                </div>
                                {machineScreenReview.data.model !== 'manual' && (
                                    <span className="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">
                                        {Math.round((machineScreenReview.data.values.confidence ?? 0) * 100)}% confidence
                                    </span>
                                )}
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {machineScreenFields.map((field) => (
                                    <div key={field.key} className="grid gap-2">
                                        <Label htmlFor={`machine-screen-${field.key}`}>{field.label}</Label>
                                        <Input
                                            id={`machine-screen-${field.key}`}
                                            type={field.type}
                                            step={field.step}
                                            min={field.type === 'number' && !['xPositionMm', 'yPositionMm'].includes(field.key) ? '0' : undefined}
                                            value={(machineScreenReview.data.values[field.key] as string | number | null) ?? ''}
                                            placeholder="Not detected"
                                            onChange={(event) => updateMachineScreenReview(field.key, event.target.value, field.type)}
                                            className={inputClass}
                                        />
                                    </div>
                                ))}
                            </div>
                            <ChannelRows
                                values={machineScreenReview.data.values}
                                onChange={(key, counts) =>
                                    setMachineScreenReview(
                                        (current) =>
                                            current && {
                                                ...current,
                                                data: { ...current.data, values: { ...current.data.values, [key]: counts } },
                                            },
                                    )
                                }
                            />
                            {machineScreenReview.data.values.warnings?.length ? (
                                <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                                    <p className="mb-2 font-semibold">Please verify</p>
                                    <ul className="list-disc space-y-1 pl-5">
                                        {machineScreenReview.data.values.warnings.map((warning, index) => (
                                            <li key={`${warning}-${index}`}>{warning}</li>
                                        ))}
                                    </ul>
                                </div>
                            ) : null}
                        </div>
                    ) : null}
                    <DialogFooter>
                        <Button type="button" variant="outline" className="rounded-xl" onClick={() => setMachineScreenReview(null)}>
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            className="rounded-xl bg-indigo-600 font-semibold text-white hover:bg-indigo-700"
                            onClick={applyMachineScreenReview}
                        >
                            <CheckCircle2 className="size-4" /> Use reviewed details
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <div className="mx-auto max-w-4xl space-y-6 p-4 md:p-6">
                <AdminPageHeader
                    title={editing ? 'Edit design' : 'Add design'}
                    description="Configure the seller, catalog classification, pricing, preview, and stitch file."
                    actions={
                        <Button variant="outline" asChild className="rounded-xl">
                            <Link href={route('admin.designs.index')}>
                                <ArrowLeft className="size-4" /> Back
                            </Link>
                        </Button>
                    }
                />
                <form inert={processing} onSubmit={submit} className="space-y-5">

                    <InputError message={accessErrors.kyc || accessErrors.declaration} />
                    {canChooseSeller || config?.title ? (
                        <AdminFormPanel
                            title={canChooseSeller ? 'Seller' : 'Design details'}
                            description={
                                canChooseSeller ? 'Choose the marketplace user who owns this design.' : 'Enter the enabled design details.'
                            }
                            icon={UserRound}
                        >
                            <div className={`grid gap-5 ${config?.title ? 'sm:grid-cols-2' : ''}`}>
                                {canChooseSeller ? (
                                    <div className="grid gap-2">
                                        <Label>
                                            Seller <RequiredMark />
                                        </Label>
                                        <Select value={data.ownerId} onValueChange={(value) => setData('ownerId', value)}>
                                            <SelectTrigger className={selectClass}>
                                                <SelectValue placeholder="Select user" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {owners.map((owner) => (
                                                    <SelectItem key={owner.id} value={owner.id}>
                                                        {owner.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors.ownerId} />
                                        {!owners.length ? (
                                            <p className="text-sm text-amber-700">Create a marketplace user before adding designs.</p>
                                        ) : null}
                                    </div>
                                ) : null}
                                {config?.title ? (
                                    <div className="grid gap-2">
                                        <Label htmlFor="title">Title {config.required.title ? <RequiredMark /> : null}</Label>
                                        <Input
                                            id="title"
                                            disabled={!selectedMachine}
                                            value={data.title}
                                            maxLength={120}
                                            required={config.required.title}
                                            onChange={(event) => setData('title', event.target.value)}
                                            placeholder="Enter design title"
                                            className={inputClass}
                                        />
                                        <InputError message={errors.title} />
                                    </div>
                                ) : null}
                            </div>
                        </AdminFormPanel>
                    ) : null}

                    <AdminFormPanel title="Catalog classification" icon={Layers3}>
                        <div className="grid gap-5 sm:grid-cols-3">
                            <SelectField
                                label="Machine"
                                value={data.machineId}
                                onChange={selectMachine}
                                options={catalog}
                                error={errors.machineId}
                                disabled={readingMachineScreen}
                                required
                            />
                            {config?.machineType ? (
                                <SelectField
                                    key={`machine-type-${data.machineId}`}
                                    label="Machine type"
                                    value={data.machineTypeId}
                                    onChange={selectMachineType}
                                    options={machineTypes}
                                    error={errors.machineTypeId}
                                    disabled={readingMachineScreen || !machineTypes.length}
                                    required={config.required.machineType}
                                />
                            ) : null}
                            {config?.category ? (
                                <SelectField
                                    key={`category-${data.machineId}-${data.machineTypeId}`}
                                    label="Category"
                                    value={data.categoryId}
                                    onChange={selectCategory}
                                    options={categories}
                                    error={errors.categoryId}
                                    disabled={readingMachineScreen || !categories.length}
                                    required={config.required.category}
                                />
                            ) : null}
                        </div>
                        {!catalog.length ? (
                            <p className="mt-4 text-sm text-amber-700">Add active catalog options before creating designs.</p>
                        ) : null}
                        {catalog.length > 0 && !selectedMachine && (
                            <p className="mt-4 text-sm text-slate-500">Choose a machine to enable the design fields.</p>
                        )}
                    </AdminFormPanel>

                    {config?.previewImages || config?.stitchFiles ? (
                        <AdminFormPanel title="Images & files" icon={FileArchive}>
                            <div className="grid gap-5 lg:grid-cols-2">
                                {config?.previewImages ? (
                                    <div className="min-w-0 space-y-2">
                                        {design?.images?.length ? (
                                            <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                                                {design.images.map((image, index) => (
                                                    <div key={`${image.name}-${index}`} className="min-w-0">
                                                        <img
                                                            src={image.thumbnailUri ?? image.uri}
                                                            alt={image.name}
                                                            className="h-28 w-full rounded-xl object-cover ring-1 ring-slate-200 dark:ring-slate-700"
                                                        />
                                                        <p className="mt-1 truncate text-xs text-slate-500" title={image.name}>
                                                            {image.name}
                                                        </p>
                                                    </div>
                                                ))}
                                            </div>
                                        ) : null}
                                        <Label htmlFor="previewImages">
                                            Preview images {!editing && config.required.previewImages ? <RequiredMark /> : null}
                                        </Label>
                                        {editing ? (
                                            <p className="text-xs text-slate-500">New images replace the current preview images.</p>
                                        ) : null}
                                        <Input
                                            id="previewImages"
                                            disabled={!selectedMachine}
                                            type="file"
                                            multiple
                                            accept="image/jpeg,image/png,image/webp"
                                            required={!editing && config.required.previewImages}
                                            onChange={(event) => {
                                                const files = Array.from(event.target.files ?? []);
                                                setData('previewImages', files);
                                                form.clearErrors('previewImages');
                                                setSaveError('');
                                                uploads.selectPreviews(files, stageFile('previewImages'));
                                            }}
                                            className={inputClass}
                                        />
                                        {data.previewImages.length ? (
                                            <ul className="mt-3 space-y-1 text-xs text-slate-500">
                                                {data.previewImages.map((image, index) => (
                                                    <li key={`${image.name}-${index}`} className="truncate">
                                                        {image.name}
                                                    </li>
                                                ))}
                                            </ul>
                                        ) : null}
                                        <p className="mt-2 text-xs text-slate-500">Maximum 20 images, 5 MB per image.</p>
                                        {uploads.checking && (
                                            <p role="status" className="mt-2 text-xs text-slate-500">
                                                Checking preview images…
                                            </p>
                                        )}
                                        <InputError message={uploads.error || errors.previewImages} className="mt-2" />
                                    </div>
                                ) : null}
                                {config?.stitchFiles ? (
                                    <div className="min-w-0 space-y-2">
                                        {editing && design?.files?.length ? (
                                            <div className="mb-4 rounded-xl bg-slate-50 p-3 dark:bg-slate-800/70">
                                                <p className="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">Current files</p>
                                                <ul className="space-y-1 text-sm text-slate-700 dark:text-slate-200">
                                                    {design.files.map((file, index) => (
                                                        <li key={`${file.name}-${index}`}>{file.name}</li>
                                                    ))}
                                                </ul>
                                            </div>
                                        ) : null}
                                        <Label htmlFor="stitchFiles">
                                            Stitch files {!editing && config.required.stitchFiles ? <RequiredMark /> : null}
                                        </Label>
                                        {editing ? <p className="text-xs text-slate-500">New files replace the current stitch files.</p> : null}
                                        <Input
                                            id="stitchFiles"
                                            disabled={!selectedMachine}
                                            type="file"
                                            multiple
                                            required={!editing && config.required.stitchFiles}
                                            onChange={(event) => {
                                                setData('stitchFiles', Array.from(event.target.files ?? []));
                                                form.clearErrors('variants', 'stitchFiles');
                                            }}
                                            className={inputClass}
                                        />
                                        <p className="mt-2 text-xs text-slate-500">Maximum 20 files.</p>
                                        <InputError message={errors.stitchFiles} className="mt-2" />
                                    </div>
                                ) : null}
                            </div>
                        </AdminFormPanel>
                    ) : null}

                    {config?.designTypes ? (
                        <AdminFormPanel title="Design types" icon={Layers3}>
                            <fieldset className="grid gap-3" disabled={readingMachineScreen || !selectedMachine}>
                                <div className="flex items-center justify-between gap-3">
                                    <p className="text-sm text-slate-600 dark:text-slate-300">
                                        Select all that apply {config.required.designTypes ? <RequiredMark /> : null}
                                    </p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="rounded-xl"
                                        aria-expanded={customTypeDraft !== null}
                                        onClick={() => setCustomTypeDraft('')}
                                        disabled={customTypeDraft !== null}
                                    >
                                        <Plus className="size-4" /> Add custom type
                                    </Button>
                                </div>
                                {customTypeDraft !== null ? (
                                    <div className="grid gap-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                                        <Label htmlFor="new-custom-type-name">Custom design type name</Label>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Input
                                                id="new-custom-type-name"
                                                autoFocus
                                                value={customTypeDraft}
                                                placeholder="e.g. Sleeve Border"
                                                maxLength={120}
                                                aria-invalid={Boolean(customTypeError)}
                                                aria-describedby={customTypeError ? 'new-custom-type-error' : undefined}
                                                className={`${inputClass} w-full sm:flex-1`}
                                                onChange={(event) => {
                                                    setCustomTypeDraft(event.target.value);
                                                    setCustomTypeError('');
                                                }}
                                                onKeyDown={(event) => {
                                                    if (event.nativeEvent.isComposing) return;
                                                    if (event.key === 'Enter') {
                                                        event.preventDefault();
                                                        addCustomType();
                                                    } else if (event.key === 'Escape') {
                                                        event.preventDefault();
                                                        closeCustomType();
                                                    }
                                                }}
                                            />
                                            <Button type="button" size="sm" onClick={addCustomType}>
                                                Add
                                            </Button>
                                            <Button type="button" size="sm" variant="ghost" onClick={closeCustomType}>
                                                Cancel
                                            </Button>
                                        </div>
                                        <InputError id="new-custom-type-error" role="alert" message={customTypeError} />
                                    </div>
                                ) : null}
                                <div className="flex flex-wrap gap-2">
                                    {types.map((type) => {
                                        const selected = data.variants.some((variant) => variant.typeId === type.id);

                                        return (
                                            <button
                                                key={type.id}
                                                type="button"
                                                aria-pressed={selected}
                                                onClick={() => toggleType(type.id)}
                                                className={`rounded-full border px-4 py-2 text-sm font-semibold transition ${
                                                    selected
                                                        ? 'border-indigo-600 bg-indigo-600 text-white shadow-sm'
                                                        : 'border-slate-200 bg-white text-slate-600 hover:border-indigo-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300'
                                                }`}
                                            >
                                                {type.name}
                                            </button>
                                        );
                                    })}
                                    {data.variants.map((variant, index) =>
                                        variant.typeId ? null : (
                                            <button
                                                key={`custom-tab-${index}`}
                                                type="button"
                                                aria-pressed
                                                onClick={() => removeVariant(index)}
                                                className="rounded-full border border-indigo-600 bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition"
                                            >
                                                {variant.customTypeName || `Custom type ${index + 1}`}
                                            </button>
                                        ),
                                    )}
                                </div>
                                <InputError message={specificationCountError ?? errors.variants} />
                            </fieldset>
                        </AdminFormPanel>
                    ) : null}

                    {!selectedMachine && (
                        <AdminFormPanel title="Design specifications" icon={Layers3}>
                            <p className="text-sm text-slate-500">Select design types to enter their specifications.</p>
                        </AdminFormPanel>
                    )}
                    {config?.designSpecifications && data.variants.length ? (
                        <>
                            {config.specificationModes.designProperty && config.specificationModes.technicalSpecifications ? (
                                <div className="flex justify-end">
                                    <div className="inline-flex items-center gap-3 text-sm font-semibold text-slate-700 dark:text-slate-200">
                                        <button
                                            type="button"
                                            role="switch"
                                            aria-checked={specificationMode === 'design_property'}
                                            aria-label="Use design property mode for all selected design types"
                                            disabled={readingMachineScreen}
                                            onClick={() =>
                                                requestSpecificationMode(
                                                    specificationMode === 'design_property' ? 'technical' : 'design_property',
                                                )
                                            }
                                            className={`relative h-6 w-11 rounded-full transition ${specificationMode === 'design_property' ? 'bg-indigo-600' : 'bg-slate-300 dark:bg-slate-600'}`}
                                        >
                                            <span
                                                className={`absolute top-1 size-4 rounded-full bg-white shadow-sm transition ${specificationMode === 'design_property' ? 'left-6' : 'left-1'}`}
                                            />
                                        </button>
                                        <span>Design property</span>
                                    </div>
                                </div>
                            ) : null}
                            <AdminFormPanel
                                title="Design type specifications"
                                description="Enter specifications and one image for every catalog or custom design type."
                                icon={Layers3}
                            >
                                <fieldset className="grid gap-4" disabled={readingMachineScreen}>
                                    {data.variants.map((variant, index) => {
                                        const type = types.find((option) => option.id === variant.typeId);
                                        const isCustom = !variant.typeId;
                                        const fieldError = (field: keyof VariantInput) =>
                                            (errors as Record<string, string>)[`variants.${index}.${field}`];

                                        return (
                                            <div
                                                key={variant.typeId || `custom-${index}`}
                                                className="rounded-2xl border border-slate-200 p-4 dark:border-slate-700"
                                            >
                                                <div className="mb-4 flex items-center justify-between gap-3">
                                                    <h3 className="font-semibold text-slate-900 dark:text-white">
                                                        {type?.name || variant.customTypeName || 'Custom design type'}
                                                    </h3>
                                                    {isCustom ? (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            className="text-red-600 hover:text-red-700"
                                                            onClick={() => removeVariant(index)}
                                                        >
                                                            <Trash2 className="size-4" /> Remove
                                                        </Button>
                                                    ) : null}
                                                </div>
                                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                                    {isCustom ? (
                                                        <VariantField
                                                            label="Custom design type name"
                                                            value={variant.customTypeName}
                                                            onChange={(value) => updateVariant(index, 'customTypeName', value)}
                                                            error={fieldError('customTypeName')}
                                                        />
                                                    ) : null}
                                                    {config.specificationFields.nameOrNumber ? (
                                                        <VariantField
                                                            label="Name or number"
                                                            value={variant.nameOrNumber}
                                                            onChange={(value) => updateVariant(index, 'nameOrNumber', value)}
                                                            error={fieldError('nameOrNumber')}
                                                            required={config.specificationFields.required.nameOrNumber}
                                                        />
                                                    ) : null}
                                                    {variant.specificationMode === 'technical' && config.specificationFields.stitchCount ? (
                                                        <VariantField
                                                            label="Stitch count"
                                                            type="number"
                                                            min="0"
                                                            value={variant.stitchCount}
                                                            onChange={(value) => updateVariant(index, 'stitchCount', value)}
                                                            error={fieldError('stitchCount')}
                                                            required={config.specificationFields.required.stitchCount}
                                                        />
                                                    ) : null}
                                                    {variant.specificationMode === 'technical' && config.specificationFields.needle ? (
                                                        <VariantField
                                                            label="Needle"
                                                            type="number"
                                                            min="0"
                                                            value={variant.needle}
                                                            onChange={(value) => updateVariant(index, 'needle', value)}
                                                            error={fieldError('needle')}
                                                            required={config.specificationFields.required.needle}
                                                        />
                                                    ) : null}
                                                    {variant.specificationMode === 'technical' && config.specificationFields.area ? (
                                                        <VariantField
                                                            label="Area"
                                                            type="number"
                                                            min="0"
                                                            step="0.01"
                                                            suffix="mm"
                                                            value={variant.area}
                                                            onChange={(value) => updateVariant(index, 'area', value)}
                                                            error={fieldError('area')}
                                                            required={config.specificationFields.required.area}
                                                        />
                                                    ) : null}
                                                    {variant.specificationMode === 'technical' && config.specificationFields.height ? (
                                                        <VariantField
                                                            label="Height"
                                                            type="number"
                                                            min="0"
                                                            step="0.01"
                                                            suffix="mm"
                                                            value={variant.height}
                                                            onChange={(value) => updateVariant(index, 'height', value)}
                                                            error={fieldError('height')}
                                                            required={config.specificationFields.required.height}
                                                        />
                                                    ) : null}
                                                    {variant.specificationMode === 'technical' && config.specificationFields.width ? (
                                                        <VariantField
                                                            label="Width"
                                                            type="number"
                                                            min="0"
                                                            step="0.01"
                                                            suffix="mm"
                                                            value={variant.width}
                                                            onChange={(value) => updateVariant(index, 'width', value)}
                                                            error={fieldError('width')}
                                                            required={config.specificationFields.required.width}
                                                        />
                                                    ) : null}
                                                    {variant.specificationMode === 'design_property' && config.specificationFields.image ? (
                                                        <VariantImageField
                                                            id={`variant-image-${index}`}
                                                            image={variant.image}
                                                            imageUri={variant.imageUri}
                                                            imageName={variant.imageName}
                                                            removed={variant.removeImage}
                                                            extractionEnabled={machineScreenExtractionEnabled}
                                                            machineScreenData={variant.machineScreenData}
                                                            extracting={extractingVariantIndex === index}
                                                            extractionError={
                                                                extractionError?.variantIndex === index ? extractionError.message : null
                                                            }
                                                            required
                                                            error={fieldError('image')}
                                                            onChange={(image) => {
                                                                setExtractionError(null);
                                                                updateVariantFields(index, {
                                                                    image,
                                                                    removeImage: false,
                                                                    machineScreenData: null,
                                                                });
                                                            }}
                                                            onRemove={() =>
                                                                updateVariantFields(index, {
                                                                    image: null,
                                                                    removeImage: Boolean(variant.imageUri),
                                                                    machineScreenData: null,
                                                                })
                                                            }
                                                            onExtract={() => extractMachineScreen(index)}
                                                            onReview={() => reviewSavedMachineScreen(index)}
                                                            onRemoveMachineScreenData={() => updateVariant(index, 'machineScreenData', null)}
                                                        />
                                                    ) : null}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </fieldset>
                            </AdminFormPanel>
                        </>
                    ) : null}

                    {config?.sequenceType ? (
                        <AdminFormPanel
                            title="Design measurement"
                            description="This sequence value applies once to the complete design."
                            icon={Layers3}
                        >
                            <div className="max-w-xs">
                                <VariantField
                                    label="Sequence type"
                                    disabled={!selectedMachine}
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    suffix="mm"
                                    value={data.sequenceType}
                                    onChange={(value) => setData('sequenceType', value)}
                                    error={errors.sequenceType}
                                    required={config.required.sequenceType}
                                />
                            </div>
                        </AdminFormPanel>
                    ) : null}

                    {config?.pricing || config?.designFileType ? (
                        <AdminFormPanel
                            title="Pricing and format"
                            description="Set the marketplace price before GST. Creator earning, TDH margin and buyer GST are calculated automatically."
                            icon={Tag}
                        >
                            <div className="grid gap-5 sm:grid-cols-2">
                                {config?.designFileType ? (
                                    <div className="self-start">
                                        <SelectField
                                            label="File type"
                                            value={data.designFileTypeId}
                                            onChange={(value) => setData('designFileTypeId', value)}
                                            options={availableFileTypes.map((item) => ({ ...item, name: `${item.name} (.${item.extension})` }))}
                                            error={errors.designFileTypeId}
                                            disabled={!availableFileTypes.length}
                                            required={config.required.designFileType}
                                        />
                                    </div>
                                ) : null}
                                {config?.pricing ? (
                                    <div className="grid gap-2">
                                        <Label htmlFor="priceRupees">
                                            Selling price (INR) {config.required.pricing ? <RequiredMark /> : null}
                                        </Label>
                                        <Input
                                            id="priceRupees"
                                            disabled={!selectedMachine}
                                            type="number"
                                            step="0.01"
                                            min="1"
                                            value={data.priceRupees}
                                            onChange={(event) => setData('priceRupees', event.target.value)}
                                            required={config.required.pricing}
                                            className={inputClass}
                                        />
                                        <InputError message={errors.priceRupees} />
                                    </div>
                                ) : null}
                                {config?.pricing && selectedMachine ? (
                                    <div className="sm:col-span-2">
                                        <MarketplacePricingPreview priceRupees={data.priceRupees} sellerId={data.ownerId} wide />
                                    </div>
                                ) : null}
                                {selectedMachine && config?.designFileType && !availableFileTypes.length ? (
                                    <p className="text-sm text-amber-700">No active file type is connected to this machine.</p>
                                ) : null}
                            </div>
                        </AdminFormPanel>
                    ) : null}

                    {saveError && (
                        <p role="alert" className="text-sm text-red-600">
                            {saveError}
                        </p>
                    )}
                    <div className="flex justify-end gap-3">
                        <Button variant="outline" asChild className="rounded-xl">
                            <Link href={route('admin.designs.index')}>Cancel</Link>
                        </Button>
                        <Button
                            type="submit"
                            disabled={cannotSubmit || readingMachineScreen}
                            className="rounded-xl bg-indigo-600 px-5 font-semibold hover:bg-indigo-700"
                        >
                            {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                            {processing ? 'Saving...' : editing ? 'Save changes' : 'Create design'}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}

type VariantImageFieldProps = {
    id: string;
    image: File | null;
    imageUri: string | null;
    imageName: string | null;
    removed: boolean;
    extractionEnabled: boolean;
    machineScreenData: MachineScreenData | null;
    extracting: boolean;
    extractionError: string | null;
    required: boolean;
    error?: string;
    onChange: (image: File | null) => void;
    onRemove: () => void;
    onExtract: () => void;
    onReview: () => void;
    onRemoveMachineScreenData: () => void;
};

function VariantImageField({
    id,
    image,
    imageUri,
    imageName,
    removed,
    extractionEnabled,
    machineScreenData,
    extracting,
    extractionError,
    required,
    error,
    onChange,
    onRemove,
    onExtract,
    onReview,
    onRemoveMachineScreenData,
}: VariantImageFieldProps) {
    const inputRef = useRef<HTMLInputElement>(null);
    const [selectedPreview, setSelectedPreview] = useState<string | null>(null);

    useEffect(() => {
        if (!image) {
            setSelectedPreview(null);

            return;
        }

        const objectUrl = URL.createObjectURL(image);
        setSelectedPreview(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
    }, [image]);

    const previewUri = selectedPreview ?? (!removed ? imageUri : null);
    const displayName = image?.name ?? imageName ?? 'Design type image';

    const remove = () => {
        if (inputRef.current) inputRef.current.value = '';
        onRemove();
    };

    return (
        <div className="grid gap-2 sm:col-span-2 lg:col-span-3">
            <Label htmlFor={id}>Image {required ? <span className="text-red-500">*</span> : null}</Label>
            {previewUri ? (
                <div className="relative w-fit rounded-2xl border border-slate-200 bg-slate-50 p-2 dark:border-slate-700 dark:bg-slate-800/70">
                    <img src={previewUri} alt={displayName} className="h-32 w-32 rounded-xl object-cover" />
                    <button
                        type="button"
                        aria-label="Remove design type image"
                        title="Remove image"
                        onClick={remove}
                        className="absolute -top-2 -right-2 grid size-7 place-items-center rounded-full bg-red-600 text-white shadow-md transition hover:bg-red-700 focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <X className="size-4" />
                    </button>
                    <p className="mt-2 max-w-32 truncate px-1 text-xs text-slate-600 dark:text-slate-300" title={displayName}>
                        {displayName}
                    </p>
                </div>
            ) : removed ? (
                <p className="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-700 dark:bg-amber-950/30 dark:text-amber-300">
                    Image marked for removal. Select another image to replace it.
                </p>
            ) : null}
            <Input
                ref={inputRef}
                id={id}
                type="file"
                accept="image/*"
                required={required && !image && (!imageUri || removed)}
                onChange={(event) => onChange(event.target.files?.[0] ?? null)}
                className={inputClass}
            />
            <p className="text-xs text-slate-500">Select one image file. No file-size limit is applied.</p>
            <InputError message={error} />
            {extractionEnabled || machineScreenData || previewUri ? (
                <div className="mt-2 rounded-2xl border border-indigo-100 bg-indigo-50/60 p-4 dark:border-indigo-900 dark:bg-indigo-950/20">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <div className="flex items-center gap-2 font-semibold text-slate-900 dark:text-white">
                                {machineScreenData ? (
                                    <CheckCircle2 className="size-4 text-emerald-600" />
                                ) : (
                                    <Sparkles className="size-4 text-indigo-600" />
                                )}
                                {machineScreenData ? 'Machine details added' : 'Read machine-screen details'}
                            </div>
                            <p className="mt-1 text-xs leading-5 text-slate-600 dark:text-slate-300">
                                {machineScreenData
                                    ? 'Reviewed details will be saved with this design type.'
                                    : 'Optional. Use this only when the selected image shows a machine screen.'}
                            </p>
                        </div>
                        {machineScreenData ? (
                            <div className="flex shrink-0 flex-wrap gap-2">
                                <Button type="button" variant="outline" size="sm" className="rounded-lg" onClick={onReview}>
                                    Review details
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="rounded-lg text-red-600 hover:text-red-700"
                                    onClick={onRemoveMachineScreenData}
                                >
                                    Remove
                                </Button>
                            </div>
                        ) : (
                            <div className="flex flex-wrap gap-2">
                                {previewUri && (
                                    <Button type="button" variant="outline" size="sm" disabled={extracting} onClick={onReview}>
                                        Enter manually
                                    </Button>
                                )}
                                {extractionEnabled && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        className="shrink-0 rounded-lg"
                                        disabled={!image || extracting}
                                        onClick={onExtract}
                                    >
                                        {extracting ? <LoaderCircle className="size-4 animate-spin" /> : <Sparkles className="size-4" />}
                                        {extracting ? 'Reading...' : 'Read details'}
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>
                    {extractionEnabled && !machineScreenData && !image ? (
                        <p className="mt-3 text-xs text-slate-500">Select a new image to enable extraction.</p>
                    ) : null}
                    {extractionError ? <p className="mt-3 text-xs font-medium text-red-600">{extractionError}</p> : null}
                </div>
            ) : null}
        </div>
    );
}

type SelectFieldProps = {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { id: string; name: string }[];
    error?: string;
    disabled?: boolean;
    required?: boolean;
};

function SelectField({ label, value, onChange, options, error, disabled = false, required = false }: SelectFieldProps) {
    return (
        <div className="grid gap-2">
            <Label>
                {label} {required ? <RequiredMark /> : null}
            </Label>
            <Select value={value} onValueChange={onChange} disabled={disabled}>
                <SelectTrigger className={selectClass}>
                    <SelectValue placeholder={`Select ${label.toLowerCase()}`} />
                </SelectTrigger>
                <SelectContent>
                    {options.map((option) => (
                        <SelectItem key={option.id} value={option.id}>
                            {option.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={error} />
        </div>
    );
}

type VariantFieldProps = {
    disabled?: boolean;
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    type?: 'text' | 'number';
    min?: string;
    step?: string;
    suffix?: string;
    required?: boolean;
};

function VariantField({ label, value, onChange, error, type = 'text', min, step, suffix, required = true, disabled = false }: VariantFieldProps) {
    return (
        <div className="grid gap-2">
            <Label>
                {label} {required ? <RequiredMark /> : null}
            </Label>
            <div className="relative">
                <Input
                    type={type}
                    disabled={disabled}
                    min={min}
                    step={step}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    placeholder={type === 'number' ? '0' : 'Enter name or number'}
                    required={required}
                    className={`${inputClass} ${suffix ? 'pr-14' : ''}`}
                />
                {suffix ? (
                    <span className="pointer-events-none absolute inset-y-0 right-0 flex items-center border-l border-slate-200 px-3 text-sm font-medium text-slate-500 dark:border-slate-700">
                        {suffix}
                    </span>
                ) : null}
            </div>
            <InputError message={error} />
        </div>
    );
}

function RequiredMark() {
    return (
        <span className="text-red-500" aria-hidden="true">
            *
        </span>
    );
}
