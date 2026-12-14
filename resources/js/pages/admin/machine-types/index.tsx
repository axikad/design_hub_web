import { AdminEmptyState } from '@/components/admin/admin-empty-state';
import { AdminFilterBar } from '@/components/admin/admin-filter-bar';
import { AdminIconLink } from '@/components/admin/admin-icon-action';
import { AdminSearchInput } from '@/components/admin/admin-search-input';
import { AdminStatusBadge } from '@/components/admin/admin-status-badge';
import { AdminTablePanel } from '@/components/admin/admin-table-panel';
import { ConfirmDelete } from '@/components/admin/confirm-delete';
import { AdminPageHeader } from '@/components/admin/page-header';
import { PaginationLinks } from '@/components/admin/pagination-links';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useReorderableRows } from '@/hooks/use-reorderable-rows';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { Cog, GripVertical, Pencil, RotateCcw, Search } from 'lucide-react';
import { type FormEventHandler, useState } from 'react';

type Row = {
    id: string;
    name: string;
    imageUri: string | null;
    machineName: string | null;
    categoryNames: string[];
    designsCount: number;
    categoryConnectionsCount: number;
    isActive: boolean;
    sortOrder: number;
};
type Option = { id: string; name: string };
type Props = {
    machineTypes: { data: Row[]; from: number | null; links: { url: string | null; label: string; active: boolean }[] };
    machines: Option[];
    filters: { search: string; status: string; machine: string };
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Overview', href: '/dashboard' },
    { title: 'Machine Types', href: '/admin/machine-types' },
];

export default function AdminMachineTypesIndex({ machineTypes, machines, filters }: Props) {
    const permissions = usePage<SharedData>().props.auth.permissions ?? [];
    const canCreate = permissions.includes('machine_types.create');
    const canUpdate = permissions.includes('machine_types.update');
    const canDelete = permissions.includes('machine_types.delete');
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status || 'all');
    const [machine, setMachine] = useState(filters.machine || 'all');
    const canReorder = canUpdate && !filters.search && !filters.status && Boolean(filters.machine);
    const { rows, rowDragProps, draggedId, dropTargetId } = useReorderableRows(machineTypes.data, canReorder, (ids) =>
        router.put(
            route('admin.machine-types.reorder'),
            { ids, machineId: filters.machine, startPosition: machineTypes.from ?? 1 },
            { preserveScroll: true },
        ),
    );

    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        router.get(
            route('admin.machine-types.index'),
            {
                search: search || undefined,
                status: status === 'all' ? undefined : status,
                machine: machine === 'all' ? undefined : machine,
            },
            { preserveState: true, replace: true },
        );
    };

    const reset = () => {
        setSearch('');
        setStatus('all');
        setMachine('all');
        router.get(route('admin.machine-types.index'), {}, { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Machine Types" />
            <div className="space-y-6 p-4 md:p-6">
                <AdminPageHeader
                    title="Machine Types"
                    description="Connect each machine type to one machine and its compatible categories."
                    createHref={canCreate ? route('admin.machine-types.create') : undefined}
                    createLabel="Add machine type"
                />

                <form onSubmit={submit}>
                    <AdminFilterBar
                        actions={
                            <>
                                <Button type="button" variant="ghost" className="rounded-xl" onClick={reset}>
                                    <RotateCcw className="size-4" /> Reset
                                </Button>
                                <Button type="submit" className="rounded-xl bg-indigo-600 hover:bg-indigo-700">
                                    <Search className="size-4" /> Apply
                                </Button>
                            </>
                        }
                    >
                        <AdminSearchInput
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            onClear={() => setSearch('')}
                            placeholder="Search machine types..."
                        />
                        <Select value={machine} onValueChange={setMachine}>
                            <SelectTrigger className="h-10 rounded-xl border-slate-200 sm:w-48 dark:border-slate-700">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All machines</SelectItem>
                                {machines.map((option) => (
                                    <SelectItem key={option.id} value={option.id}>
                                        {option.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select value={status} onValueChange={setStatus}>
                            <SelectTrigger className="h-10 rounded-xl border-slate-200 sm:w-40 dark:border-slate-700">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All statuses</SelectItem>
                                <SelectItem value="active">Active</SelectItem>
                                <SelectItem value="inactive">Hidden</SelectItem>
                            </SelectContent>
                        </Select>
                    </AdminFilterBar>
                </form>

                {canUpdate && !filters.machine ? (
                    <p className="-mt-3 text-sm text-slate-500">Select one machine and apply the filter to drag and reorder its machine types.</p>
                ) : null}

                <AdminTablePanel footer={<PaginationLinks paginator={machineTypes} />}>
                    {machineTypes.data.length === 0 ? (
                        <AdminEmptyState
                            icon={Cog}
                            title="No machine types found"
                            description="Change your filters or add the first machine type to the catalog."
                        />
                    ) : (
                        <table className="min-w-full divide-y divide-slate-200 dark:divide-slate-800">
                            <thead className="bg-slate-50/80 dark:bg-slate-950/60">
                                <tr>
                                    {['', 'Machine type', 'Machine', 'Categories', 'Position', 'Status', 'Actions'].map((heading) => (
                                        <th
                                            key={heading}
                                            className="px-5 py-3.5 text-left text-[11px] font-bold tracking-wider text-slate-500 uppercase"
                                        >
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {rows.map((machineType) => (
                                    <tr
                                        key={machineType.id}
                                        {...rowDragProps(machineType.id)}
                                        className={`transition-colors hover:bg-indigo-50/40 dark:hover:bg-indigo-950/10 ${
                                            draggedId === machineType.id ? 'opacity-50' : ''
                                        } ${dropTargetId === machineType.id ? 'bg-indigo-50 ring-2 ring-indigo-300 ring-inset dark:bg-indigo-950/30' : ''}`}
                                    >
                                        <td className="w-10 px-3 py-4 text-slate-400">
                                            <GripVertical className={`size-4 ${canReorder ? 'cursor-grab active:cursor-grabbing' : 'opacity-30'}`} />
                                        </td>
                                        <td className="px-5 py-4">
                                            <div className="flex items-center gap-3">
                                                <span className="flex size-10 items-center justify-center overflow-hidden rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-300">
                                                    {machineType.imageUri ? (
                                                        <img src={machineType.imageUri} alt="" className="size-full object-cover" />
                                                    ) : (
                                                        <Cog className="size-4.5" />
                                                    )}
                                                </span>
                                                <div>
                                                    <p className="text-sm font-semibold text-slate-900 dark:text-white">{machineType.name}</p>
                                                    <p className="mt-0.5 text-xs text-slate-400">{machineType.id}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td className="px-5 py-4 text-sm font-semibold text-slate-700 dark:text-slate-200">
                                            {machineType.machineName ?? 'Not assigned'}
                                        </td>
                                        <td className="max-w-sm px-5 py-4">
                                            <div className="flex flex-wrap gap-1.5">
                                                {machineType.categoryNames.length ? (
                                                    machineType.categoryNames.map((category) => (
                                                        <AdminStatusBadge key={category} tone="info" dot={false}>
                                                            {category}
                                                        </AdminStatusBadge>
                                                    ))
                                                ) : (
                                                    <span className="text-sm text-slate-400">None</span>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-5 py-4 text-sm text-slate-600 dark:text-slate-300">{machineType.sortOrder}</td>
                                        <td className="px-5 py-4">
                                            <AdminStatusBadge tone={machineType.isActive ? 'success' : 'neutral'}>
                                                {machineType.isActive ? 'Active' : 'Hidden'}
                                            </AdminStatusBadge>
                                        </td>
                                        <td className="px-5 py-4">
                                            <div className="flex gap-2">
                                                {canUpdate ? (
                                                    <AdminIconLink icon={Pencil} label="Edit" href={route('admin.machine-types.edit', machineType.id)} />
                                                ) : null}
                                                {canDelete ? (
                                                    <ConfirmDelete
                                                        title={`Delete ${machineType.name}?`}
                                                        description={`This will keep all records but disconnect ${machineType.designsCount} design(s) and ${machineType.categoryConnectionsCount} category connection(s).`}
                                                        iconOnly
                                                        onConfirm={() =>
                                                            router.delete(route('admin.machine-types.destroy', machineType.id), { preserveScroll: true })
                                                        }
                                                    />
                                                ) : null}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </AdminTablePanel>
            </div>
        </AppLayout>
    );
}
