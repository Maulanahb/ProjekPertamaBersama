import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { FORM_INPUT_CLASS, FORM_LABEL_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Pagination from '@/Components/Tables/Pagination';
import SortableHeader from '@/Components/Tables/SortableHeader';
import type { SortDirection } from '@/Components/Tables/SortableHeader';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate } from '@/lib/units';
import type { ProductionsIndexProps } from '@/types/kitchen';

const STATUS_BADGE: Record<string, { wrap: string; dot: string }> = {
    scheduled: { wrap: 'bg-blue-50 text-blue-800', dot: 'bg-blue-500' },
    in_progress: { wrap: 'bg-amber-50 text-amber-800', dot: 'bg-amber-500' },
    completed: { wrap: 'bg-primary/10 text-primary', dot: 'bg-primary' },
    cancelled: {
        wrap: 'bg-danger-bg text-danger-text',
        dot: 'bg-danger-text',
    },
};

export default function Index({
    plans,
    filters,
    scheduledCount,
    inProgressCount,
}: ProductionsIndexProps) {
    const { auth } = usePage().props;
    const isProduksi = Boolean(auth.permissions['productions.manage']);

    const [searchInput, setSearchInput] = useState(filters.search ?? '');
    const [productionDateInput, setProductionDateInput] = useState(
        filters.production_date ?? '',
    );
    const [startingPlanId, setStartingPlanId] = useState<number | null>(null);

    const currentStatus = filters.status ?? 'in_progress';
    const currentSort = filters.sort ?? 'production_date';
    const currentDir: SortDirection = filters.dir === 'asc' ? 'asc' : 'desc';
    const isCustomSort =
        currentSort !== 'production_date' || currentDir !== 'desc';

    const hasFilter =
        (filters.search ?? '') !== '' ||
        currentStatus !== 'in_progress' ||
        (filters.production_date ?? '') !== '' ||
        isCustomSort;

    const tabs = [
        {
            label:
                scheduledCount > 0
                    ? `Dijadwalkan (${scheduledCount})`
                    : 'Dijadwalkan',
            value: 'scheduled',
        },
        { label: 'Sedang Dimasak', value: 'in_progress' },
        { label: 'Selesai', value: 'completed' },
        { label: 'Semua Status', value: 'all' },
    ];

    const buildParams = (
        overrides: {
            search?: string;
            status?: string;
            explicit_status?: boolean;
            production_date?: string;
            sort?: string;
            dir?: SortDirection;
        } = {},
    ): Record<string, string> => {
        const nextSearch = overrides.search ?? searchInput;
        const nextStatus = overrides.status ?? currentStatus;
        const nextExplicit =
            overrides.explicit_status ??
            (overrides.status !== undefined || filters.explicit_status);
        const nextDate = overrides.production_date ?? productionDateInput;
        const nextSort = overrides.sort ?? currentSort;
        const nextDir = overrides.dir ?? currentDir;

        const params: Record<string, string> = {};
        if (nextSearch.trim() !== '') {
            params.search = nextSearch.trim();
        }
        if (nextExplicit) {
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
            explicit_status?: boolean;
            production_date?: string;
            sort?: string;
            dir?: SortDirection;
        } = {},
    ) => {
        router.get(route('productions.index'), buildParams(overrides), {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        visitWith();
    };

    const handleSort = (column: string, nextDir: SortDirection) => {
        visitWith({ sort: column, dir: nextDir });
    };

    const handleStartCooking = (planId: number) => {
        setStartingPlanId(planId);
        router.post(
            route('production-plans.start-cooking', planId),
            {},
            {
                onFinish: () => setStartingPlanId(null),
            },
        );
    };

    return (
        <ErpLayout title="Pencatatan Realisasi Masak Dapur">
            <PageHeader
                eyebrow="Operasional Dapur"
                title="Pencatatan Realisasi Masak Dapur"
                subtitle="Catat jumlah porsi hidangan yang berhasil dimasak per menu pada rencana produksi yang sedang berjalan."
                actions={
                    <Button
                        variant="outline"
                        href={route('production-plans.index')}
                        routeName="production-plans.index"
                    >
                        Semua Rencana Produksi
                    </Button>
                }
            />

            <div className="space-y-6">
                <FlashAlert />

                {/* Info singkat */}
                <Card>
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p className="text-label uppercase text-muted">
                                Sedang Dimasak (Aktif)
                            </p>
                            <p className="mt-1 text-2xl font-semibold text-primary">
                                {inProgressCount}
                            </p>
                            <p className="text-small text-muted">
                                Rencana produksi yang siap dicatat realisasi
                                porsinya.
                            </p>
                        </div>
                        <p className="max-w-md text-small text-muted sm:text-right">
                            Rencana otomatis berubah ke{' '}
                            <span className="font-medium text-ink">Selesai</span>{' '}
                            hanya saat seluruh menu telah mencapai atau
                            melampaui target porsi.
                        </p>
                    </div>
                </Card>

                {/* Filter: pencarian + tanggal + tab status */}
                <Card>
                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                    >
                        <div className="grid grid-cols-1 items-end gap-4 md:grid-cols-2 xl:grid-cols-[1fr_12rem_auto]">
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
                                    Tanggal Masak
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
                                <Button type="submit">Terapkan</Button>
                                {hasFilter && (
                                    <AppLink
                                        href={route('productions.index')}
                                        routeName="productions.index"
                                        className="text-small font-medium text-primary hover:text-primary-dark"
                                    >
                                        Reset filter
                                    </AppLink>
                                )}
                            </div>
                        </div>

                        <div>
                            <span className={FORM_LABEL_CLASS}>Status</span>
                            <nav
                                className="flex items-center gap-1 overflow-x-auto rounded-full bg-primary/5 p-1"
                                aria-label="Filter status rencana"
                            >
                                {tabs.map((tab) => {
                                    const isCurrent =
                                        currentStatus === tab.value;

                                    return (
                                        <AppLink
                                            key={tab.value}
                                            href={route(
                                                'productions.index',
                                                buildParams({
                                                    status: tab.value,
                                                    explicit_status: true,
                                                }),
                                            )}
                                            routeName="productions.index"
                                            preserveScroll
                                            aria-current={
                                                isCurrent ? 'page' : undefined
                                            }
                                            className={`whitespace-nowrap rounded-full px-4 py-2 text-center text-small font-semibold transition ${
                                                isCurrent
                                                    ? 'bg-primary text-white shadow-sm'
                                                    : 'text-ink hover:text-primary'
                                            }`}
                                        >
                                            {tab.label}
                                        </AppLink>
                                    );
                                })}
                            </nav>
                        </div>
                    </form>
                </Card>

                {/* Tabel rencana */}
                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar realisasi produksi dapur"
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
                                        label="Tanggal Masak"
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
                                        Rincian Menu &amp; Target Porsi
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Realisasi Total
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
                                            <p className="font-medium text-ink">
                                                Tidak ada rencana produksi yang
                                                cocok dengan filter.
                                            </p>
                                            <p className="mt-1 text-small text-muted">
                                                Pastikan ada rencana berstatus
                                                Sedang Dimasak untuk dicatat
                                                realisasinya.
                                            </p>
                                        </td>
                                    </tr>
                                ) : (
                                    plans.data.map((plan) => {
                                        const percent =
                                            plan.total_planned > 0
                                                ? Math.min(
                                                      100,
                                                      Math.round(
                                                          (plan.total_actual /
                                                              plan.total_planned) *
                                                              100,
                                                      ),
                                                  )
                                                : 0;
                                        const badge =
                                            STATUS_BADGE[plan.status] ?? {
                                                wrap: 'bg-gray-100 text-gray-600',
                                                dot: 'bg-gray-400',
                                            };

                                        return (
                                            <tr
                                                key={plan.id}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <div className="font-medium text-ink">
                                                        {plan.plan_number}
                                                    </div>
                                                    <div className="text-small text-muted">
                                                        Dibuat:{' '}
                                                        {plan.created_at ?? '-'}
                                                    </div>
                                                </td>

                                                <td className="whitespace-nowrap px-6 py-4 font-medium text-ink">
                                                    {formatCompactDate(
                                                        plan.production_date,
                                                    )}
                                                </td>

                                                <td className="px-6 py-4">
                                                    <div className="space-y-1 text-small">
                                                        {plan.details.map(
                                                            (detail) => (
                                                                <div
                                                                    key={
                                                                        detail.id
                                                                    }
                                                                    className="flex items-center justify-between gap-4"
                                                                >
                                                                    <span
                                                                        className="max-w-xs truncate text-ink"
                                                                        title={
                                                                            detail.product_name
                                                                        }
                                                                    >
                                                                        {
                                                                            detail.product_name
                                                                        }
                                                                    </span>
                                                                    <span className="shrink-0 text-muted">
                                                                        <span
                                                                            className={`font-medium ${
                                                                                detail.actual_quantity >=
                                                                                detail.planned_quantity
                                                                                    ? 'text-primary'
                                                                                    : detail.actual_quantity >
                                                                                        0
                                                                                      ? 'text-amber-700'
                                                                                      : 'text-muted'
                                                                            }`}
                                                                        >
                                                                            {
                                                                                detail.actual_quantity
                                                                            }
                                                                        </span>{' '}
                                                                        /{' '}
                                                                        {
                                                                            detail.planned_quantity
                                                                        }{' '}
                                                                        porsi
                                                                    </span>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                </td>

                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <div className="w-28">
                                                        <div className="mb-1 flex justify-between text-small">
                                                            <span className="font-medium text-ink">
                                                                {
                                                                    plan.total_actual
                                                                }{' '}
                                                                /{' '}
                                                                {
                                                                    plan.total_planned
                                                                }
                                                            </span>
                                                            <span className="text-muted">
                                                                {percent}%
                                                            </span>
                                                        </div>
                                                        <div className="h-1.5 w-full overflow-hidden rounded-full bg-primary/10">
                                                            <div
                                                                className="h-1.5 rounded-full bg-primary"
                                                                style={{
                                                                    width: `${percent}%`,
                                                                }}
                                                            />
                                                        </div>
                                                    </div>
                                                </td>

                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span
                                                            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-small font-medium ${badge.wrap}`}
                                                        >
                                                            <span
                                                                className={`h-1.5 w-1.5 rounded-full ${badge.dot}`}
                                                            />
                                                            {plan.status_label}
                                                        </span>
                                                        {plan.needs_review_count >
                                                            0 && (
                                                            <span className="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-tiny font-semibold text-amber-900">
                                                                Perlu Ditinjau
                                                            </span>
                                                        )}
                                                    </div>
                                                </td>

                                                <td className="whitespace-nowrap px-6 py-4 text-small text-muted">
                                                    <span
                                                        title={
                                                            plan.created_at ??
                                                            undefined
                                                        }
                                                    >
                                                        {formatCompactDate(
                                                            plan.created_at,
                                                        )}
                                                    </span>
                                                </td>

                                                <td className="whitespace-nowrap px-6 py-4 text-right text-small font-medium">
                                                    <div className="inline-flex flex-wrap items-center justify-end gap-3">
                                                        {plan.status ===
                                                            'scheduled' &&
                                                        isProduksi ? (
                                                            <button
                                                                type="button"
                                                                disabled={
                                                                    startingPlanId ===
                                                                    plan.id
                                                                }
                                                                onClick={() =>
                                                                    handleStartCooking(
                                                                        plan.id,
                                                                    )
                                                                }
                                                                className="inline-flex items-center gap-1 rounded-md bg-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-primary-dark disabled:opacity-60"
                                                            >
                                                                <span>
                                                                    Mulai Masak
                                                                </span>
                                                                <Icon
                                                                    name="arrow"
                                                                    className="h-3.5 w-3.5"
                                                                />
                                                                <span>
                                                                    Realisasi
                                                                </span>
                                                            </button>
                                                        ) : plan.status ===
                                                          'scheduled' ? (
                                                            <AppLink
                                                                href={route(
                                                                    'production-plans.show',
                                                                    plan.id,
                                                                )}
                                                                routeName="production-plans.show"
                                                                className="text-primary transition hover:text-primary-dark"
                                                            >
                                                                Pantau Detail
                                                            </AppLink>
                                                        ) : null}

                                                        {plan.status ===
                                                            'in_progress' &&
                                                            isProduksi && (
                                                                <AppLink
                                                                    href={route(
                                                                        'production-plans.realization.create',
                                                                        plan.id,
                                                                    )}
                                                                    routeName="production-plans.realization.create"
                                                                    className="text-primary transition hover:text-primary-dark"
                                                                >
                                                                    {plan.total_actual >
                                                                    0
                                                                        ? 'Perbarui Realisasi'
                                                                        : 'Catat Realisasi'}
                                                                </AppLink>
                                                            )}

                                                        {plan.status ===
                                                            'in_progress' ||
                                                        plan.status ===
                                                            'completed' ? (
                                                            plan.material_usages_count >
                                                            0 ? (
                                                                <AppLink
                                                                    href={route(
                                                                        'production-plans.material-usages.show',
                                                                        plan.id,
                                                                    )}
                                                                    routeName="production-plans.material-usages.show"
                                                                    className="text-muted transition hover:text-primary"
                                                                >
                                                                    Varians
                                                                    Bahan
                                                                </AppLink>
                                                            ) : isProduksi ? (
                                                                <AppLink
                                                                    href={route(
                                                                        'production-plans.material-usages.create',
                                                                        plan.id,
                                                                    )}
                                                                    routeName="production-plans.material-usages.create"
                                                                    className="text-muted transition hover:text-primary"
                                                                >
                                                                    Catat
                                                                    Pemakaian
                                                                    Bahan
                                                                </AppLink>
                                                            ) : (
                                                                <AppLink
                                                                    href={route(
                                                                        'production-plans.show',
                                                                        plan.id,
                                                                    )}
                                                                    routeName="production-plans.show"
                                                                    className="text-primary transition hover:text-primary-dark"
                                                                >
                                                                    Pantau
                                                                    Detail
                                                                </AppLink>
                                                            )
                                                        ) : (
                                                            <span className="text-muted">
                                                                Tidak aktif
                                                            </span>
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
        </ErpLayout>
    );
}
