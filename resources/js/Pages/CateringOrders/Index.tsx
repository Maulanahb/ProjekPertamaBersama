import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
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
    CateringOrdersIndexProps,
    CateringOrderStatus,
    CateringOrderSummary,
} from '@/types/orders';

const STATUS_BADGE: Record<CateringOrderStatus, [string, string]> = {
    pending: [
        'bg-amber-50 text-amber-800 border border-amber-200',
        'bg-amber-500',
    ],
    confirmed: [
        'bg-info-bg text-info-text border border-info-text/20',
        'bg-info-text',
    ],
    processing: ['bg-primary text-white', 'bg-white'],
    delivered: [
        'bg-success-bg text-success-text border border-success-text/20',
        'bg-success-text',
    ],
    cancelled: [
        'bg-danger-bg text-danger-text border border-danger-text/20',
        'bg-danger-text',
    ],
};

const NEXT_STEP: Partial<
    Record<CateringOrderStatus, { status: CateringOrderStatus; label: string }>
> = {
    pending: { status: 'confirmed', label: 'Konfirmasi' },
    confirmed: { status: 'processing', label: 'Proses' },
    processing: { status: 'delivered', label: 'Selesai' },
};

const STATUS_TABS = [
    { label: 'Semua', key: 'all', value: '' },
    { label: 'Pending (Menunggu)', key: 'pending', value: 'pending' },
    { label: 'Dikonfirmasi', key: 'confirmed', value: 'confirmed' },
    { label: 'Diproses', key: 'processing', value: 'processing' },
    { label: 'Selesai', key: 'delivered', value: 'delivered' },
    { label: 'Dibatalkan', key: 'cancelled', value: 'cancelled' },
] as const;

export default function Index({
    orders,
    statusCounts,
    filters,
}: CateringOrdersIndexProps) {
    const { auth, errors } = usePage().props;
    const isAdmin = Boolean(auth.permissions['catering-orders.manage']);

    const [searchInput, setSearchInput] = useState(filters.search ?? '');
    const [startDateInput, setStartDateInput] = useState(
        filters.start_date ?? '',
    );
    const [endDateInput, setEndDateInput] = useState(filters.end_date ?? '');
    const [confirmState, setConfirmState] = useState<{
        order: CateringOrderSummary;
        targetStatus: CateringOrderStatus;
        label: string;
        danger: boolean;
    } | null>(null);
    const [updating, setUpdating] = useState(false);

    const status = filters.status ?? '';
    const sort = filters.sort ?? 'delivery_date';
    const dir: SortDirection = filters.dir === 'asc' ? 'asc' : 'desc';
    const isCustomSort = sort !== 'delivery_date' || dir !== 'desc';
    const hasFilter =
        (filters.search ?? '') !== '' ||
        status !== '' ||
        (filters.start_date ?? '') !== '' ||
        (filters.end_date ?? '') !== '' ||
        (filters.delivery_date ?? '') !== '' ||
        isCustomSort;

    const buildParams = (overrides: {
        search?: string;
        status?: string;
        start_date?: string;
        end_date?: string;
        sort?: string;
        dir?: SortDirection;
    } = {}) => {
        const nextSearch = overrides.search ?? searchInput;
        const nextStatus = overrides.status ?? status;
        const nextStart = overrides.start_date ?? startDateInput;
        const nextEnd = overrides.end_date ?? endDateInput;
        const nextSort = overrides.sort ?? sort;
        const nextDir = overrides.dir ?? dir;

        const params: Record<string, string> = {};
        if (nextSearch.trim() !== '') {
            params.search = nextSearch.trim();
        }
        if (nextStatus !== '') {
            params.status = nextStatus;
        }
        if (nextStart !== '') {
            params.start_date = nextStart;
        }
        if (nextEnd !== '') {
            params.end_date = nextEnd;
        }
        if (nextSort !== 'delivery_date' || nextDir !== 'desc') {
            params.sort = nextSort;
            params.dir = nextDir;
        }
        return params;
    };

    const handleFilterSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(route('catering-orders.index'), buildParams(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSort = (column: string, nextDir: SortDirection) => {
        router.get(
            route('catering-orders.index'),
            buildParams({
                search: filters.search ?? '',
                start_date: filters.start_date ?? '',
                end_date: filters.end_date ?? '',
                sort: column,
                dir: nextDir,
            }),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const handleConfirmStatus = () => {
        if (!confirmState || updating) {
            return;
        }
        setUpdating(true);
        router.patch(
            route('catering-orders.update-status', confirmState.order.id),
            { status: confirmState.targetStatus },
            {
                preserveScroll: true,
                onFinish: () => {
                    setUpdating(false);
                    setConfirmState(null);
                },
            },
        );
    };

    const exportHref = (format: 'excel' | 'pdf') =>
        route('export.data', {
            module: 'catering-orders',
            format,
            search: filters.search || undefined,
        });

    return (
        <ErpLayout title="Daftar Pesanan Katering">
            <PageHeader
                eyebrow="Penjualan"
                title="Daftar Pesanan Katering"
                subtitle="Kelola pesanan pelanggan, pantau jadwal kirim, total porsi, nominal transaksi, dan status pesanan."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={exportHref('excel')}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                            title="Ekspor format Excel / Spreadsheet"
                        >
                            <Icon
                                name="file"
                                className="h-4 w-4 text-success-text"
                            />
                            <span>Excel</span>
                        </a>
                        <a
                            href={exportHref('pdf')}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3.5 py-2 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                            title="Cetak Laporan / Simpan PDF"
                        >
                            <Icon
                                name="printer"
                                className="h-4 w-4 text-primary"
                            />
                            <span>PDF</span>
                        </a>
                        {isAdmin && (
                            <Button
                                href={route('catering-orders.create')}
                                routeName="catering-orders.create"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                Buat Pesanan Baru
                            </Button>
                        )}
                    </div>
                }
            />

            <div className="space-y-6">
                <FlashAlert />
                <ErrorSummary errors={errors} />

                <Card>
                    <div className="space-y-4">
                        <form
                            onSubmit={handleFilterSubmit}
                            className="grid grid-cols-1 items-end gap-4 md:grid-cols-2 xl:grid-cols-[1fr_10.5rem_10.5rem_auto]"
                        >
                            <div>
                                <label
                                    htmlFor="search"
                                    className="mb-1.5 block text-label uppercase text-muted"
                                >
                                    Cari Pesanan / Pelanggan
                                </label>
                                <input
                                    id="search"
                                    type="text"
                                    value={searchInput}
                                    onChange={(e) =>
                                        setSearchInput(e.target.value)
                                    }
                                    placeholder="No. ORD atau nama pelanggan..."
                                    className={FORM_INPUT_CLASS}
                                />
                            </div>

                            <div>
                                <label
                                    htmlFor="start_date"
                                    className="mb-1.5 block text-label uppercase text-muted"
                                >
                                    Kirim Dari
                                </label>
                                <input
                                    id="start_date"
                                    type="date"
                                    value={startDateInput}
                                    onChange={(e) =>
                                        setStartDateInput(e.target.value)
                                    }
                                    className={FORM_INPUT_CLASS}
                                />
                            </div>

                            <div>
                                <label
                                    htmlFor="end_date"
                                    className="mb-1.5 block text-label uppercase text-muted"
                                >
                                    Kirim Sampai
                                </label>
                                <input
                                    id="end_date"
                                    type="date"
                                    value={endDateInput}
                                    onChange={(e) =>
                                        setEndDateInput(e.target.value)
                                    }
                                    className={FORM_INPUT_CLASS}
                                />
                            </div>

                            <div className="flex items-center gap-3 xl:h-[2.625rem]">
                                <button
                                    type="submit"
                                    className="inline-flex items-center rounded-input bg-primary px-4 py-2 text-small font-medium text-white shadow-sm transition hover:bg-primary-dark"
                                >
                                    Terapkan
                                </button>
                                {hasFilter && (
                                    <AppLink
                                        href={route('catering-orders.index')}
                                        routeName="catering-orders.index"
                                        className="text-small font-medium text-primary hover:text-primary-dark"
                                    >
                                        Reset
                                    </AppLink>
                                )}
                            </div>
                        </form>

                        <nav
                            className="flex w-full flex-wrap items-center gap-1 rounded-2xl bg-primary/5 p-1 lg:flex-nowrap lg:rounded-full"
                            aria-label="Filter status pesanan"
                        >
                            {STATUS_TABS.map((tab) => {
                                const isCurrent = status === tab.value;
                                return (
                                    <AppLink
                                        key={tab.key}
                                        href={route(
                                            'catering-orders.index',
                                            buildParams({
                                                search: filters.search ?? '',
                                                start_date:
                                                    filters.start_date ?? '',
                                                end_date:
                                                    filters.end_date ?? '',
                                                status: tab.value,
                                            }),
                                        )}
                                        routeName="catering-orders.index"
                                        preserveState
                                        preserveScroll
                                        aria-current={
                                            isCurrent ? 'page' : undefined
                                        }
                                        className={`flex-1 whitespace-nowrap rounded-full px-3 py-1.5 text-center text-xs font-semibold transition ${
                                            isCurrent
                                                ? 'bg-primary text-white shadow-sm'
                                                : 'text-ink hover:text-primary'
                                        }`}
                                    >
                                        {tab.label} ({statusCounts[tab.key]})
                                    </AppLink>
                                );
                            })}
                        </nav>
                    </div>
                </Card>

                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar pesanan katering"
                        className="table-region"
                    >
                        <table
                            className="min-w-full text-body"
                            id="table-catering-orders"
                        >
                            <thead className="bg-primary/5">
                                <tr>
                                    <SortableHeader
                                        label="Nomor Pesanan"
                                        column="order_number"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-4 py-3.5"
                                    />
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Pelanggan
                                    </th>
                                    <SortableHeader
                                        label="Tanggal Kirim"
                                        column="delivery_date"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        defaultDir="desc"
                                        className="px-4 py-3.5"
                                    />
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Total Porsi
                                    </th>
                                    <SortableHeader
                                        label="Total Nominal"
                                        column="total_amount"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        align="right"
                                        className="px-4 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Status"
                                        column="status"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-4 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Ditambahkan"
                                        column="created_at"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-4 py-3.5"
                                    />
                                    <th
                                        scope="col"
                                        className="px-4 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {orders.data.length > 0 ? (
                                    orders.data.map((order) => {
                                        const badge = STATUS_BADGE[
                                            order.status
                                        ] ?? [
                                            'bg-gray-100 text-gray-600',
                                            'bg-gray-400',
                                        ];
                                        const next = NEXT_STEP[order.status];
                                        const canCancel =
                                            order.status === 'pending' ||
                                            order.status === 'confirmed' ||
                                            order.status === 'processing';

                                        return (
                                            <tr
                                                key={order.id}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="whitespace-nowrap px-4 py-3.5">
                                                    <AppLink
                                                        href={route(
                                                            'catering-orders.show',
                                                            order.id,
                                                        )}
                                                        routeName="catering-orders.show"
                                                        className="font-medium text-primary transition hover:text-primary-dark"
                                                    >
                                                        {order.order_number}
                                                    </AppLink>
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <div
                                                        className="max-w-[12rem] truncate font-medium text-ink"
                                                        title={
                                                            order.customer
                                                                ?.name ?? '-'
                                                        }
                                                    >
                                                        {order.customer?.name ??
                                                            '-'}
                                                    </div>
                                                    <div className="text-small text-muted">
                                                        {order.customer
                                                            ?.phone ?? '-'}
                                                    </div>
                                                </td>
                                                <td className="whitespace-nowrap px-4 py-3.5">
                                                    <div className="font-medium tabular-nums text-ink">
                                                        {order.delivery_date_formatted ??
                                                            '-'}
                                                    </div>
                                                    <div className="text-small tabular-nums text-muted">
                                                        Pesan:{' '}
                                                        {order.order_date_formatted ??
                                                            '-'}
                                                    </div>
                                                </td>
                                                <td className="whitespace-nowrap px-4 py-3.5">
                                                    <div className="font-medium tabular-nums text-ink">
                                                        {order.total_portions}{' '}
                                                        porsi
                                                    </div>
                                                    <div className="text-small text-muted">
                                                        {order.details_count}{' '}
                                                        menu
                                                    </div>
                                                </td>
                                                <td className="whitespace-nowrap px-4 py-3.5 text-right font-medium tabular-nums text-ink">
                                                    {order.formatted_total}
                                                </td>
                                                <td className="whitespace-nowrap px-4 py-3.5">
                                                    <span
                                                        className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ${badge[0]}`}
                                                    >
                                                        <span
                                                            className={`h-1.5 w-1.5 rounded-full ${badge[1]}`}
                                                        />
                                                        {order.status_label}
                                                    </span>
                                                </td>
                                                <td
                                                    className="whitespace-nowrap px-4 py-3.5 text-xs tabular-nums text-muted"
                                                    title={
                                                        order.created_at_formatted ??
                                                        undefined
                                                    }
                                                >
                                                    {formatCompactDate(
                                                        order.created_at_formatted,
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap px-4 py-3.5 text-right text-small font-medium">
                                                    <div className="flex items-center justify-end gap-1.5">
                                                        <RowActionButton
                                                            icon="eye"
                                                            label={`Detail ${order.order_number}`}
                                                            tone="neutral"
                                                            href={route(
                                                                'catering-orders.show',
                                                                order.id,
                                                            )}
                                                            routeName="catering-orders.show"
                                                        />
                                                        {isAdmin && next && (
                                                            <RowActionButton
                                                                icon="check"
                                                                label={`${next.label} ${order.order_number}`}
                                                                tone="primary"
                                                                onClick={() =>
                                                                    setConfirmState(
                                                                        {
                                                                            order,
                                                                            targetStatus:
                                                                                next.status,
                                                                            label: next.label,
                                                                            danger: false,
                                                                        },
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                        {isAdmin &&
                                                            canCancel && (
                                                                <RowActionButton
                                                                    icon="close"
                                                                    label={`Batalkan ${order.order_number}`}
                                                                    tone="danger"
                                                                    onClick={() =>
                                                                        setConfirmState(
                                                                            {
                                                                                order,
                                                                                targetStatus:
                                                                                    'cancelled',
                                                                                label: 'Batalkan',
                                                                                danger: true,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            )}
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="px-6 py-12 text-center text-muted"
                                        >
                                            <p className="font-medium text-ink">
                                                Tidak ada pesanan katering yang
                                                sesuai kriteria.
                                            </p>
                                            {hasFilter ? (
                                                <AppLink
                                                    href={route(
                                                        'catering-orders.index',
                                                    )}
                                                    routeName="catering-orders.index"
                                                    className="mt-1 inline-block text-small font-medium text-primary hover:text-primary-dark"
                                                >
                                                    Reset filter
                                                </AppLink>
                                            ) : isAdmin ? (
                                                <AppLink
                                                    href={route(
                                                        'catering-orders.create',
                                                    )}
                                                    routeName="catering-orders.create"
                                                    className="mt-1 inline-block text-small font-medium text-primary hover:text-primary-dark"
                                                >
                                                    Buat pesanan katering baru
                                                </AppLink>
                                            ) : null}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    <Pagination paginated={orders} />
                </Card>
            </div>

            <ConfirmDialog
                open={confirmState !== null}
                loading={updating}
                tone={confirmState?.danger ? 'danger' : 'primary'}
                eyebrow={
                    confirmState?.danger
                        ? 'Batalkan pesanan'
                        : 'Ubah status pesanan'
                }
                title={
                    confirmState?.danger
                        ? 'Batalkan pesanan ini?'
                        : `${confirmState?.label ?? 'Ubah'} pesanan ini?`
                }
                subjectLabel="Pesanan"
                subject={confirmState?.order.order_number ?? ''}
                message={
                    confirmState?.danger
                        ? 'Apakah Anda yakin ingin membatalkan pesanan ini?'
                        : 'Apakah Anda yakin ingin mengubah status pesanan ini?'
                }
                confirmLabel={
                    confirmState?.danger
                        ? 'Ya, Batalkan Pesanan'
                        : `Ya, ${confirmState?.label ?? 'Lanjutkan'}`
                }
                onCancel={() => {
                    if (!updating) {
                        setConfirmState(null);
                    }
                }}
                onConfirm={handleConfirmStatus}
            />
        </ErpLayout>
    );
}
