import { AdminFormPanel } from '@/components/admin/admin-form-panel';
import { AdminPageHeader } from '@/components/admin/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, Cog, GripVertical, ImageIcon, Layers3, LoaderCircle, Save, Trash2, Upload } from 'lucide-react';
import { type ChangeEvent, type FormEventHandler, useRef, useState } from 'react';

type Option = { id: string; name: string };
type MachineTypeForm = {
    id: string;
    machineId: string | null;
    name: string;
    imageUri: string | null;
    categoryIds: string[];
    isActive: boolean;
    sortOrder: number;
};
type MachineTypeFormData = {
    machineId: string;
    name: string;
    image: File | null;
    removeImage: boolean;
    categoryIds: string[];
    isActive: boolean;
    sortOrder: number;
    _method: 'post' | 'put';
};
type Props = { machineType: MachineTypeForm | null; machines: Option[]; categories: Option[]; nextSortOrders: Record<string, number> };

export default function AdminMachineTypeForm({ machineType, machines, categories, nextSortOrders }: Props) {
    const editing = Boolean(machineType?.id);
    const [draggedCategoryId, setDraggedCategoryId] = useState<string | null>(null);
    const [imagePreview, setImagePreview] = useState<string | null>(machineType?.imageUri ?? null);
    const imageInput = useRef<HTMLInputElement>(null);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Overview', href: '/dashboard' },
        { title: 'Machine Types', href: '/admin/machine-types' },
        { title: editing ? 'Edit machine type' : 'Add machine type', href: '#' },
    ];
    const { data, setData, post, processing, errors } = useForm<MachineTypeFormData>({
        machineId: machineType?.machineId ?? machines[0]?.id ?? '',
        name: machineType?.name ?? '',
        image: null,
        removeImage: false,
        categoryIds: machineType?.categoryIds ?? [],
        isActive: machineType?.isActive ?? true,
        sortOrder: machineType?.sortOrder ?? nextSortOrders[machineType?.machineId ?? machines[0]?.id ?? ''] ?? 1,
        _method: editing ? 'put' : 'post',
    });
    const allCategoryIds = categories.map((category) => category.id);
    const allCategoriesSelected = categories.length > 0 && allCategoryIds.every((id) => data.categoryIds.includes(id));
    const someCategoriesSelected = data.categoryIds.length > 0 && !allCategoriesSelected;
    const orderedCategories = [
        ...data.categoryIds
            .map((categoryId) => categories.find((category) => category.id === categoryId))
            .filter((category): category is Option => Boolean(category)),
        ...categories.filter((category) => !data.categoryIds.includes(category.id)),
    ];
    const toggleCategory = (id: string, checked: boolean) =>
        setData('categoryIds', checked ? Array.from(new Set([...data.categoryIds, id])) : data.categoryIds.filter((value) => value !== id));
    const toggleAllCategories = (checked: boolean) => setData('categoryIds', checked ? allCategoryIds : []);
    const moveCategory = (categoryId: string, nextIndex: number) => {
        const currentIndex = data.categoryIds.indexOf(categoryId);
        if (currentIndex < 0 || nextIndex < 0 || nextIndex >= data.categoryIds.length || currentIndex === nextIndex) return;

        const orderedIds = [...data.categoryIds];
        orderedIds.splice(currentIndex, 1);
        orderedIds.splice(nextIndex, 0, categoryId);
        setData('categoryIds', orderedIds);
    };
    const dropCategory = (targetCategoryId: string) => {
        if (draggedCategoryId === null) return;
        moveCategory(draggedCategoryId, data.categoryIds.indexOf(targetCategoryId));
        setDraggedCategoryId(null);
    };
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(editing && machineType?.id ? route('admin.machine-types.update', machineType.id) : route('admin.machine-types.store'), {
            forceFormData: true,
        });
    };

    const selectImage = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0] ?? null;

        if (!file) return;

        setData('image', file);
        setData('removeImage', false);

        const reader = new FileReader();
        reader.onload = () => setImagePreview(typeof reader.result === 'string' ? reader.result : null);
        reader.readAsDataURL(file);
    };

    const removeImage = () => {
        setData('image', null);
        setData('removeImage', true);
        setImagePreview(null);

        if (imageInput.current) imageInput.current.value = '';
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={editing ? 'Edit machine type' : 'Add machine type'} />
            <div className="mx-auto max-w-4xl space-y-6 p-4 md:p-6">
                <AdminPageHeader
                    title={editing ? 'Edit machine type' : 'Add machine type'}
                    description="Choose its parent machine and compatible design categories."
                    actions={
                        <Button variant="outline" asChild className="rounded-xl">
                            <Link href={route('admin.machine-types.index')}>
                                <ArrowLeft className="size-4" /> Back
                            </Link>
                        </Button>
                    }
                />

                <form onSubmit={submit} className="space-y-5">
                    <AdminFormPanel title="Machine type details" description="Set the parent machine, catalog name and display order." icon={Cog}>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label>Parent machine</Label>
                                <Select
                                    value={data.machineId}
                                    onValueChange={(value) => {
                                        setData('machineId', value);
                                        if (!editing) setData('sortOrder', nextSortOrders[value] ?? 1);
                                    }}
                                >
                                    <SelectTrigger className="h-11 rounded-xl border-slate-200 dark:border-slate-700">
                                        <SelectValue placeholder="Select machine" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {machines.map((machine) => (
                                            <SelectItem key={machine.id} value={machine.id}>
                                                {machine.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.machineId} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Machine type name</Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(event) => setData('name', event.target.value)}
                                    required
                                    autoFocus
                                    placeholder="e.g. Multi Head"
                                    className="h-11 rounded-xl border-slate-200 focus-visible:border-indigo-500 dark:border-slate-700"
                                />
                                <InputError message={errors.name} />
                            </div>
                        </div>
                        <div className="mt-5 grid gap-5 sm:grid-cols-[180px_1fr]">
                            <div className="grid gap-2">
                                <Label htmlFor="sortOrder">Position</Label>
                                <Input
                                    id="sortOrder"
                                    type="number"
                                    min={1}
                                    value={data.sortOrder}
                                    onChange={(event) => setData('sortOrder', Number(event.target.value))}
                                    className="h-11 rounded-xl border-slate-200 focus-visible:border-indigo-500 dark:border-slate-700"
                                />
                                <InputError message={errors.sortOrder} />
                            </div>
                            <label className="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                                <Checkbox
                                    checked={data.isActive}
                                    onCheckedChange={(value) => setData('isActive', value === true)}
                                    className="mt-0.5"
                                />
                                <span>
                                    <span className="block text-sm font-semibold text-slate-800 dark:text-slate-100">Active in catalog</span>
                                    <span className="mt-1 block text-xs text-slate-500">Show this type in admin and mobile selections.</span>
                                </span>
                            </label>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="Machine type image"
                        description="Upload the image shown for this machine type in the admin, website and mobile catalog."
                        icon={ImageIcon}
                    >
                        <div className="flex flex-col gap-5 sm:flex-row sm:items-center">
                            <div className="flex size-32 shrink-0 items-center justify-center overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-900">
                                {imagePreview ? (
                                    <img src={imagePreview} alt="Machine type preview" className="size-full object-cover" />
                                ) : (
                                    <ImageIcon className="size-8 text-slate-300" />
                                )}
                            </div>
                            <div className="space-y-3">
                                <input
                                    ref={imageInput}
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    className="hidden"
                                    onChange={selectImage}
                                />
                                <div className="flex flex-wrap gap-2">
                                    <Button type="button" variant="outline" className="rounded-xl" onClick={() => imageInput.current?.click()}>
                                        <Upload className="size-4" /> {imagePreview ? 'Change image' : 'Choose image'}
                                    </Button>
                                    {imagePreview ? (
                                        <Button type="button" variant="outline" className="rounded-xl text-red-600" onClick={removeImage}>
                                            <Trash2 className="size-4" /> Remove
                                        </Button>
                                    ) : null}
                                </div>
                                <p className="text-xs text-slate-500">JPG, PNG or WebP. Maximum size 5 MB.</p>
                                <InputError message={errors.image} />
                            </div>
                        </div>
                    </AdminFormPanel>

                    <AdminFormPanel
                        title="Compatible categories"
                        description="Select compatible categories and arrange their display order for this machine type."
                        icon={Layers3}
                    >
                        {categories.length > 0 && (
                            <div className="mb-4 flex items-center justify-between gap-4 rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 dark:border-indigo-900 dark:bg-indigo-950/20">
                                <label className="flex cursor-pointer items-center gap-3">
                                    <Checkbox
                                        id="select-all-categories"
                                        checked={allCategoriesSelected ? true : someCategoriesSelected ? 'indeterminate' : false}
                                        onCheckedChange={(value) => toggleAllCategories(value === true)}
                                    />
                                    <span>
                                        <span className="block text-sm font-semibold text-slate-800 dark:text-slate-100">Select all categories</span>
                                        <span className="mt-0.5 block text-xs text-slate-500">
                                            {data.categoryIds.length} of {categories.length} selected
                                        </span>
                                    </span>
                                </label>
                                {data.categoryIds.length > 0 && (
                                    <Button type="button" variant="ghost" size="sm" onClick={() => toggleAllCategories(false)}>
                                        Clear all
                                    </Button>
                                )}
                            </div>
                        )}
                        {categories.length > 0 ? (
                            <div className="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-700 dark:bg-slate-900/40">
                                <div className="mb-3">
                                    <p className="text-sm font-semibold text-slate-800 dark:text-slate-100">Categories and display order</p>
                                    <p className="mt-1 text-xs text-slate-500">
                                        Select categories here. Drag selected rows or use the arrows to arrange their display order.
                                    </p>
                                </div>
                                <div className="space-y-2">
                                    {orderedCategories.map((category) => {
                                        const selectedIndex = data.categoryIds.indexOf(category.id);
                                        const selected = selectedIndex >= 0;

                                        return (
                                            <div
                                                key={category.id}
                                                draggable={selected}
                                                onDragStart={() => selected && setDraggedCategoryId(category.id)}
                                                onDragEnd={() => setDraggedCategoryId(null)}
                                                onDragOver={(event) => selected && event.preventDefault()}
                                                onDrop={() => selected && dropCategory(category.id)}
                                                className={`flex items-center gap-3 rounded-xl border bg-white p-3 transition dark:bg-slate-900 ${
                                                    draggedCategoryId === category.id
                                                        ? 'border-indigo-400 opacity-60'
                                                        : selected
                                                          ? 'border-indigo-200 dark:border-indigo-900'
                                                          : 'border-slate-200 dark:border-slate-700'
                                                }`}
                                            >
                                                <Checkbox
                                                    id={`category-${category.id}`}
                                                    checked={selected}
                                                    onCheckedChange={(value) => toggleCategory(category.id, value === true)}
                                                    aria-label={`Select ${category.name}`}
                                                />
                                                <GripVertical
                                                    className={`size-4 ${selected ? 'cursor-grab text-slate-400' : 'text-slate-200 dark:text-slate-700'}`}
                                                />
                                                {selected ? (
                                                    <span className="flex size-7 items-center justify-center rounded-lg bg-indigo-50 text-xs font-bold text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300">
                                                        {selectedIndex + 1}
                                                    </span>
                                                ) : (
                                                    <span className="flex size-7 items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-400 dark:bg-slate-800">
                                                        —
                                                    </span>
                                                )}
                                                <label
                                                    htmlFor={`category-${category.id}`}
                                                    className="min-w-0 flex-1 cursor-pointer truncate text-sm font-semibold text-slate-700 dark:text-slate-200"
                                                >
                                                    {category.name}
                                                </label>
                                                {selected && (
                                                    <>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            disabled={selectedIndex === 0}
                                                            onClick={() => moveCategory(category.id, selectedIndex - 1)}
                                                            aria-label={`Move ${category.name} up`}
                                                        >
                                                            <ArrowUp className="size-4" />
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            disabled={selectedIndex === data.categoryIds.length - 1}
                                                            onClick={() => moveCategory(category.id, selectedIndex + 1)}
                                                            aria-label={`Move ${category.name} down`}
                                                        >
                                                            <ArrowDown className="size-4" />
                                                        </Button>
                                                    </>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>
                        ) : (
                            <p className="text-sm text-slate-500">Create categories first.</p>
                        )}
                        <InputError message={errors.categoryIds} className="mt-3" />
                    </AdminFormPanel>

                    <div className="flex justify-end gap-3">
                        <Button variant="outline" asChild className="rounded-xl">
                            <Link href={route('admin.machine-types.index')}>Cancel</Link>
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing || !machines.length}
                            className="rounded-xl bg-indigo-600 px-5 font-semibold hover:bg-indigo-700"
                        >
                            {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Save className="size-4" />}
                            {processing ? 'Saving...' : editing ? 'Save changes' : 'Create machine type'}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
