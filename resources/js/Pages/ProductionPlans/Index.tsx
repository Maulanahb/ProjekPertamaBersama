import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { FORM_INPUT_CLASS, FORM_LABEL_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Pagination from '@/Components/Tables/Pagination';
import RowActionButton from '@/Components/Tables/RowActionButton';
import SortableHeader from '@/Components/Tables/SortableHeader';
import type { SortDirection } from '@/Components/Tables/SortableHeader';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate } from '@/lib/units';
import type {
    ProductionPlansIndexProps,
    ProductionPlanStatusValue,
    ProductionPlanSummary,
} from '@/types/production';

const STATUS_BADGE: Record<
    ProductionPlanStatusValue,
    { classes: string; dot: string; label: string }
> = {
    scheduled: {
        classes: 'bg-primary/10 text-primary',
        dot: 'bg-primary',
        label: 'Dijadwalkan',
    },
    in_progress: {
        classes: 'bg-amber-50 text-amber-800',
        dot: 'bg-amber-500',
        label: 'Sedang Dimasak',
    },
    completed: {
        classes: 'bg-gray-100 text-gray-600',
        dot: 'bg-gray-400',
        label: 'Selesai',
    },
    draft: {
        classes: 'bg-gray-100 text-gray-600',
        dot: 'bg-gray-400',
        label: 'Draft',
    },
    cancelled: {
        classes: 'bg-danger-bg text-danger-text',
        dot: 'bg-danger-text',
        label: 'Dibatalkan',
    },
};

const SUMMARY_CARDS = [
    {
        label: 'Semua Rencana',
        caption: 'Total rencana kerja',
        key: 'all',
        value: '',
        icon: 'clipboard',
    },
    {
        label: 'Dijadwalkan',
        caption: 'Menunggu dimasak',
        key: 'scheduled',
        value: 'scheduled',
        icon: 'calendar',
    },
    {
        label: 'Sedang Dimasak',
        caption: 'Proses masak aktif',
        key: 'in_progress',
        value: 'in_progress',
        icon: 'clock',
    },
    {
        label: 'Selesai',
        caption: 'Produksi tuntas',
        key: 'completed',
        value: 'completed',
        icon: 'check',
    },
] as const;

const STATUS_TABS = [
    { label: 'Semua', key: 'all', value: '' },
    { label: 'Dijadwalkan', key: 'scheduled', value: 'scheduled' },
    { label: 'Sedang Dimasak', key: 'in_progress', value: 'in_progress' },
    { label: 'Selesai', key: 'completed', value: 'completed' },
    { label: 'Draft', key: 'draft', value: 'draft' },
    { label: 'Dibatalkan', key: 'cancelled', value: 'cancelled' },
] as const;

export default function Index({
    plans,
    statusCounts,
    filterWarning,
    filters,
}: ProductionPlansIndexProps) {
    const { auth, errors } = usePage().props;
    const canManage = Boolean(auth.permissions['production-plans.manage']);

    const [searchInput, setSearchInput] = useState(filters.search ?? '');
    const [productionDateInput, setProductionDateInput] = useState(
        filters.production_date ?? '',
    );
    const [deleteTarget, setDeleteTarget] =
        useState<ProductionPlanSummary | null>(null);
    const [deleting, setDeleting] = useState(false);

    const currentStatus = filters.status ?? '';
    const currentSort = filters.sort ?? 'production_date';
    const currentDir: SortDirection = filters.dir === 'asc' ? 'asc' : 'desc';
    const isCustomSort =
        currentSort !== 'production_date' || currentDir !== 'desc';

    const hasFilter =
        (filters.search ?? '') !== '' ||
        currentStatus !== '' ||
        (filters.production_date ?? '') !== '' ||
        isCustomSort;

    const buildParams = (
        overrides: {
            search?: string;
            status?: string;
            production_date?: string;
            sort?: string;
            dir?: SortDirection;
        } = {},
    ): Record<string, string> => {
        const nextSearch = overrides.search ?? searchInput;
        const nextStatus = overrides.status ?? currentStatus;
        const nextDate = overrides.production_date ?? productionDateInput;
        const nextSort = overrides.sort ?? currentSort;
        const nextDir = overrides.dir ?? currentDir;

        const params: Record<string, string> = {};
        if (nextSearch.trim() !== '') {
            params.search = nextSearch.trim();
        }
        if (nextStatus !== '') {
            params.status = nextStatus;
        }
        if (nextDate !== '') {
            params.production_date = nextDate;
        }
        if (nextSort !== 'production_date' || nextDir !== 'desc') {
            params.sort = nextSort;
            params.dir = nextDir;
        }

        return params;
    };

    const visitWith = (
        overrides: {
            search?: string;
            status?: string;
            production_date?: string;
            sort?: string;
            dir?: SortDirection;
        } = {},
    ) => {
        router.get(route('production-plans.index'), buildParams(overrides), {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    };

    const handleFilterSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        visitWith();
    };

    const handleSort = (column: string, nextDir: SortDirection) => {
        visitWith({ sort: column, dir: nextDir });
    };

    const handleConfirmDelete = () => {
        if (!deleteTarget) {
            return;
        }

        setDeleting(true);
        router.delete(route('production-plans.destroy', deleteTarget.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

    return (
        <ErpLayout title="Daftar Rencana Produksi Dapur">
            <PageHeader
                eyebrow="Operasional Dapur"
                title="Daftar Rencana Produksi Dapur"
                subtitle="Pantau jadwal memasak, target porsi hidangan, dan status operasional dapur."
                actions={
                    <div className="flex flex-wrap items-center gap-2.5">
                        <AppLink
                            href={route('production-plans.calendar')}
                            routeName="production-plans.calendar"
                            className="inline-flex items-center gap-2 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 hover:text-primary"
                        >
                            <Icon
                                name="calendar"
                                className="h-4 w-4 text-primary"
                            />
                            <span>Kalender Masak Dapur</span>
                        </AppLink>

                        {canManage && (
                            <Button
                                href={route('production-plans.create')}
                                routeName="production-plans.create"
                                id="btn-create-production-plan"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                <span>Buat Rencana Baru</span>
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="space-y-6">
                <FlashAlert />

                {filterWarning && (
                    <div
                        className="rounded-input border border-amber-200 bg-amber-50 p-4 text-body text-amber-800"
                        role="alert"
                    >
                        {filterWarning}
                    </div>
                )}

                <ErrorSummary errors={errors} />

                {/* Kartu ringkasan status */}
                <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                    {SUMMARY_CARDS.map((card) => {
                        const isActive = currentStatus === card.value;
                        const href = route(
                            'production-plans.index',
                            card.value === '' ? {} : { status: card.value },
                        );

                        return (
                            <AppLink
                                key={card.key}
                                href={href}
                                routeName="production-plans.index"
                                aria-current={isActive ? 'page' : undefined}
                                className={`rounded-card border bg-white p-5 shadow-card transition ${
                                    isActive
                                        ? 'border-primary ring-2 ring-primary/20'
                                        : 'border-line hover:border-primary/40'
                                }`}
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <div className="text-label uppercase text-muted">
                                            {card.label}
                                        </div>
                                        <div
                                            className={`mt-2 font-display text-h1 ${
                                                isActive
                                                    ? 'text-primary'
                                                    : 'text-ink'
                                            }`}
                                        >
                                            {statusCounts[card.key] ?? 0}
                                        </div>
                                    </div>
                                    <span
                                        className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-input ${
                                            isActive
                                                ? 'bg-primary text-white'
                                                : 'bg-info-bg text-primary'
                                        }`}
                                    >
                                        <Icon name={card.icon} />
                                    </span>
                                </div>
                                <div className="mt-1 text-small text-muted">
                                    {card.caption}
                                </div>
                            </AppLink>
                        );
                    })}
                </div>

                {/* Filter: pencarian + tanggal + tab status */}
                <Card>
                    <div className="space-y-4">
                        <form
                            onSubmit={handleFilterSubmit}
                            className="grid grid-cols-1 items-end gap-4 md:grid-cols-2 xl:grid-cols-[1fr_13rem_auto]"
                        >
                            <div>
                                <label
                                    htmlFor="search"
                                    className={FORM_LABEL_CLASS}
                                >
                                    Cari No. Rencana
                                </label>
                                <input
                                    id="search"
                                    type="text"
                                    name="search"
                                    value={searchInput}
                                    onChange={(event) =>
                                        setSearchInput(event.target.value)
                                    }
                                    placeholder="Contoh: PLN-2026..."
                                    className={FORM_INPUT_CLASS}
                                />
                            </div>

                            <div>
                                <label
                                    htmlFor="production_date"
                                    className={FORM_LABEL_CLASS}
                                >
                                    Tanggal Produksi
                                </label>
                                <input
                                    id="production_date"
                                    type="date"
                                    name="production_date"
                                    value={productionDateInput}
                                    onChange={(event) => {
                                        const nextDate = event.target.value;
                                        setProductionDateInput(nextDate);
                                        visitWith({
                                            production_date: nextDate,
                                        });
                                    }}
                                    className={FORM_INPUT_CLASS}
                                />
                            </div>

                            <div className="flex items-center gap-3 xl:h-[2.625rem]">
                                <Button type="submit" size="md">
                                    Terapkan
                                </Button>
                                {hasFilter && (
                                    <AppLink
                                        href={route('production-plans.index')}
                                        routeName="production-plans.index"
                                        className="text-small font-medium text-primary hover:text-primary-dark"
                                    >
                                        Reset
                                    </AppLink>
                                )}
                            </div>
                        </form>

                        <nav
                            className="flex w-full items-center gap-1 overflow-x-auto rounded-full bg-primary/5 p-1"
                            aria-label="Filter status rencana"
                        >
                            {STATUS_TABS.map((tab) => {
                                const isActive = currentStatus === tab.value;
                                const count = statusCounts[tab.key] ?? 0;

                                return (
                                    <AppLink
                                        key={tab.key}
                                        href={route(
                                            'production-plans.index',
                                            buildParams({ status: tab.value }),
                                        )}
                                        routeName="production-plans.index"
                                        preserveScroll
                                        className={`flex-1 whitespace-nowrap rounded-full px-5 py-2 text-center text-small font-semibold transition ${
                                            isActive
                                                ? 'bg-primary text-white shadow-sm'
                                                : 'text-ink hover:text-primary'
                                        }`}
                                    >
                                        {tab.label} ({count})
                                    </AppLink>
                                );
                            })}
                        </nav>
                    </div>
                </Card>

                {/* Tabel rencana */}
                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar rencana produksi"
                        className="table-region overflow-x-auto"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <SortableHeader
                                        label="No. Rencana"
                                        column="plan_number"
                                        currentSort={currentSort}
                                        currentDir={currentDir}
                                        onSort={handleSort}
                                        className="px-6 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Tanggal Produksi"
                                        column="production_date"
                                        currentSort={currentSort}
                                        currentDir={currentDir}
                                        onSort={handleSort}
                                        defaultDir="desc"
                                        className="px-6 py-3.5"
                                    />
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Target Menu &amp; Porsi
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Dibuat Oleh
                                    </th>
                                    <SortableHeader
                                        label="Status"
                                        column="status"
                                        currentSort={currentSort}
                                        currentDir={currentDir}
                                        onSort={handleSort}
                                        className="px-6 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Ditambahkan"
                                        column="created_at"
                                        currentSort={currentSort}
                                        currentDir={currentDir}
                                        onSort={handleSort}
                                        defaultDir="desc"
                                        className="px-6 py-3.5"
                                    />
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {plans.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-6 py-12 text-center text-muted"
                                        >
                                            {hasFilter ? (
                                                <>
                                                    <p className="font-medium text-ink">
                                                        Tidak ada rencana
                                                        produksi yang sesuai
                                                        dengan filter.
                                                    </p>
                                                    <AppLink
                                                        href={route(
                                                            'production-plans.index',
                                                        )}
                                                        routeName="production-plans.index"
                                                        className="mt-1 inline-block text-small font-medium text-primary hover:text-primary-dark"
                                                    >
                                                        Reset filter
                                                    </AppLink>
                                                </>
                                            ) : (
                                                <>
                                                    <p className="font-medium text-ink">
                                                        Belum ada rencana
                                                        produksi.
                                                    </p>
                                                    {canManage && (
                                                        <AppLink
                                                            href={route(
                                                                'production-plans.create',
                                                            )}
                                                            routeName="production-plans.create"
                                                            className="mt-1 inline-block text-small font-medium text-primary hover:text-primary-dark"
                                                        >
                                                            Buat rencana
                                                            produksi baru
                                                        </AppLink>
                                                    )}
                                                </>
                                            )}
                                        </td>
                                    </tr>
                                ) : (
                                    plans.data.map((plan) => {
                                        const badge =
                                            STATUS_BADGE[plan.status] ?? {
                                                classes:
                                                    'bg-gray-100 text-gray-600',
                                                dot: 'bg-gray-400',
                                                label: plan.status,
                                            };

                                        return (
                                            <tr
                                                key={plan.id}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <AppLink
                                                        href={route(
                                                            'production-plans.show',
                                                            plan.id,
                                                        )}
                                                        routeName="production-plans.show"
                                                        className="font-medium text-primary transition hover:text-primary-dark"
                                                    >
                                                        {plan.plan_number}
                                                    </AppLink>
                                                    <div className="text-small text-muted">
                                                        Dibuat:{' '}
                                                        {plan.plan_date_formatted ??
                                                            '-'}
                                                    </div>
                                                </td>

                                                <td className="px-6 py-4">
                                                    <div className="whitespace-nowrap font-medium text-ink">
                                                        {plan.production_date_formatted ??
                                                            '-'}
                                                    </div>
                                                    {plan.notes && (
                                                        <div
                                                            className="max-w-xs truncate text-small text-muted"
                                                            title={plan.notes}
                                                        >
                                                            Catatan:{' '}
                                                            {plan.notes}
                                                        </div>
                                                    )}
                                                </td>

                                                <td className="px-6 py-4">
                                                    <div className="font-medium text-ink">
                                                        {plan.total_portions.toLocaleString(
                                                            'id-ID',
                                                        )}{' '}
                                                        porsi{' '}
                                                        <span className="font-normal text-muted">
                                                            (
                                                            {plan.details_count}{' '}
                                                            menu)
                                                        </span>
                                                    </div>
                                                    <div className="mt-1 space-y-0.5 text-small text-muted">
                                                        {plan.preview_menus.map(
                                                            (menu, index) => (
                                                                <div
                                                                    key={`${plan.id}-menu-${index}`}
                                                                    className="max-w-xs truncate"
                                                                >
                                                                    {menu.name}{' '}
                                                                    &middot;{' '}
                                                                    {menu.planned_quantity.toLocaleString(
                                                                        'id-ID',
                                                                    )}{' '}
                                                                    porsi
                                                                </div>
                                                            ),
                                                        )}
                                                        {plan.details_count >
                                                            3 && (
                                                            <div>
                                                                +
                                                                {plan.details_count -
                                                                    3}{' '}
                                                                menu lainnya
                                                            </div>
                                                        )}
                                                    </div>
                                                </td>

                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <div className="font-medium text-ink">
                                                        {plan.creator_name}
                                                    </div>
                                                    <div className="text-small capitalize text-muted">
                                                        {plan.creator_role}
                                                    </div>
                                                </td>

                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <span
                                                        className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-small font-medium ${badge.classes}`}
                                                    >
                                                        <span
                                                            className={`h-1.5 w-1.5 rounded-full ${badge.dot}`}
                                                        />
                                                        {badge.label}
                                                    </span>
                                                </td>

                                                <td className="whitespace-nowrap px-6 py-4 text-small text-muted">
                                                    <span
                                                        title={
                                                            plan.created_at_formatted ??
                                                            undefined
                                                        }
                                                    >
                                                        {formatCompactDate(
                                                            plan.created_at_formatted,
                                                        )}
                                                    </span>
                                                </td>

                                                <td className="whitespace-nowrap px-6 py-4 text-right">
                                                    <div className="flex items-center justify-end gap-1.5">
                                                        <RowActionButton
                                                            icon="eye"
                                                            label={`Detail ${plan.plan_number}`}
                                                            tone="primary"
                                                            href={route(
                                                                'production-plans.show',
                                                                plan.id,
                                                            )}
                                                            routeName="production-plans.show"
                                                        />
                                                        <AppLink
                                                            href={route(
                                                                'production-plans.ingredients',
                                                                plan.id,
                                                            )}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            title={`Lembar bahan ${plan.plan_number}`}
                                                            aria-label={`Lembar bahan ${plan.plan_number}`}
                                                            className="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-line bg-white text-slate-600 shadow-sm transition hover:border-primary/40 hover:bg-primary/5 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 [@media(pointer:coarse)]:h-11 [@media(pointer:coarse)]:w-11"
                                                        >
                                                            <Icon
                                                                name="file"
                                                                className="h-4 w-4"
                                                            />
                                                            <span className="sr-only">
                                                                Lembar Bahan
                                                            </span>
                                                        </AppLink>
                                                        {canManage &&
                                                            plan.can_edit && (
                                                                <RowActionButton
                                                                    icon="pencil"
                                                                    label={`Edit ${plan.plan_number}`}
                                                                    tone="neutral"
                                                                    href={route(
                                                                        'production-plans.edit',
                                                                        plan.id,
                                                                    )}
                                                                    routeName="production-plans.edit"
                                                                />
                                                            )}
                                                        {canManage &&
                                                            plan.can_delete && (
                                                                <RowActionButton
                                                                    icon="trash"
                                                                    label={`Hapus ${plan.plan_number}`}
                                                                    tone="danger"
                                                                    onClick={() =>
                                                                        setDeleteTarget(
                                                                            plan,
                                                                        )
                                                                    }
                                                                />
                                                            )}
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })
                                )}
                            </tbody>
                        </table>
                    </div>

                    <Pagination paginated={plans} />
                </Card>
            </div>

            <ConfirmDialog
                open={deleteTarget !== null}
                loading={deleting}
                tone="danger"
                eyebrow="Hapus rencana produksi"
                title="Hapus rencana produksi ini?"
                subjectLabel="Rencana"
                subject={deleteTarget?.plan_number ?? ''}
                message="Apakah Anda yakin ingin menghapus rencana produksi ini?"
                detail="Penghapusan akan membatalkan jadwal masak yang telah dialokasikan."
                confirmLabel="Ya, Hapus Rencana"
                onCancel={() => setDeleteTarget(null)}
                onConfirm={handleConfirmDelete}
            />
        </ErpLayout>
    );
}
