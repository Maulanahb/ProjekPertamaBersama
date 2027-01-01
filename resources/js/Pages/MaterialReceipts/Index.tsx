import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { DateInput, FORM_INPUT_CLASS, FormField } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import FilterBar from '@/Components/Tables/FilterBar';
import Pagination from '@/Components/Tables/Pagination';
import RowActionButton from '@/Components/Tables/RowActionButton';
import SortableHeader, { type SortDirection } from '@/Components/Tables/SortableHeader';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatDecimal } from '@/lib/units';
import type { ReceiptsIndexProps } from '@/types/inventory';

const tabs = [
    ['pending_confirmation', 'Menunggu Konfirmasi'],
    ['confirmed', 'Terkonfirmasi'],
    ['rejected', 'Ditolak'],
    ['all', 'Semua'],
] as const;

function PendingOrders({
    orders,
    canCreate,
    canViewPo,
}: {
    orders: ReceiptsIndexProps['pendingPurchaseOrders'];
    canCreate: boolean;
    canViewPo: boolean;
}) {
    if (!orders.length) {
        return null;
    }

    return (
        <Card padding={false} className="overflow-hidden">
            <div className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div>
                    <h2 className="font-display text-h3 text-ink">
                        {`Pesanan Pembelian (PO) Menunggu Penerimaan (${orders.length})`}
                    </h2>
                    <p className="text-small text-muted">
                        PO yang masih dipesan atau baru diterima sebagian.
                    </p>
                </div>
                {canViewPo && (
                    <AppLink
                        routeName="purchase-orders.index"
                        href={route('purchase-orders.index')}
                        className="inline-flex items-center gap-2 text-small font-medium text-primary"
                    >
                        Lihat Semua PO <Icon name="arrow" className="h-4 w-4" />
                    </AppLink>
                )}
            </div>
            <div
                tabIndex={0}
                role="region"
                aria-label="Pesanan pembelian menunggu penerimaan"
                className="table-region"
            >
                <table className="min-w-full text-left text-body [&_td]:px-5 [&_td]:py-3 [&_th]:px-5 [&_th]:py-3">
                    <thead className="whitespace-nowrap bg-primary/5 text-label uppercase text-muted">
                        <tr>
                            <th scope="col">Nomor PO</th>
                            <th scope="col">Vendor</th>
                            <th scope="col">Status PO</th>
                            <th scope="col">Progres Diterima</th>
                            <th scope="col" className="text-right">
                                Aksi
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {orders.map((po) => (
                            <tr key={po.id} className="hover:bg-slate-50">
                                <td className="whitespace-nowrap">
                                    <AppLink
                                        routeName="purchase-orders.show"
                                        href={route('purchase-orders.show', po.id)}
                                        className="font-semibold text-primary hover:underline"
                                    >
                                        {po.order_number}
                                    </AppLink>
                                    <p className="text-small text-muted">
                                        {formatCompactDate(po.order_date)}
                                    </p>
                                </td>
                                <td>{po.vendor_name ?? '-'}</td>
                                <td>
                                    <Badge variant="info">{po.status_label}</Badge>
                                </td>
                                <td className="tabular-nums">
                                    {formatDecimal(po.total_accepted, 3)} / {formatDecimal(po.total_ordered, 3)}
                                    <p className="text-small text-warning-text">
                                        Sisa {formatDecimal(po.total_remaining, 3)}
                                    </p>
                                </td>
                                <td>
                                    <div className="flex justify-end gap-2">
                                        {canCreate && (
                                            <RowActionButton
                                                className="min-h-8 min-w-8"
                                                icon="plus"
                                                tone="primary"
                                                label={`Catat Penerimaan ${po.order_number}`}
                                                routeName="material-receipts.create"
                                                href={route('material-receipts.create', {
                                                    purchase_order_id: po.id,
                                                })}
                                            />
                                        )}
                                        {canViewPo && (
                                            <RowActionButton
                                                className="min-h-8 min-w-8"
                                                icon="eye"
                                                label={`Detail PO ${po.order_number}`}
                                                routeName="purchase-orders.show"
                                                href={route('purchase-orders.show', po.id)}
                                            />
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Card>
    );
}

export default function Index({
    receipts,
    pendingPurchaseOrders,
    filters,
    statusCounts,
}: ReceiptsIndexProps) {
    const { auth } = usePage().props;
    const canCreate = Boolean(auth.permissions['material-receipts.create']);
    const canEdit = Boolean(auth.permissions['material-receipts.edit']);
    const canConfirm = Boolean(auth.permissions['material-receipts.confirm']);
    const canViewPo = Boolean(auth.permissions['purchase-orders.view']);
    const canManagePo = Boolean(auth.permissions['purchase-orders.manage']);
    const canViewPrices = Boolean(auth.permissions['ingredients.buy_price.view']);
    const filterBar = useRef<HTMLDivElement>(null);
    const orderSelect = useRef<HTMLSelectElement>(null);
    const submitFilters = () => filterBar.current?.querySelector('form')?.requestSubmit();
    const [date, setDate] = useState(filters.date);
    const ordering: Record<string, string> = filters.sort
        ? { sort: filters.sort, dir: filters.dir }
        : { sort: filters.dir };
    const visit = (params: Record<string, string>) => {
        router.get(
            route('material-receipts.index'),
            { status: filters.status, ...params },
            { preserveScroll: true, replace: true },
        );
    };
    const onSort = (sort: string, dir: SortDirection) =>
        visit({ search: filters.search, date: filters.date, sort, dir });
    const sortProps = { currentSort: filters.sort, currentDir: filters.dir, onSort };

    return (
        <ErpLayout title="Penerimaan Bahan Baku">
            <PageHeader
                eyebrow="Pengadaan & Penerimaan"
                title="Penerimaan Bahan Baku"
                subtitle="Admin mencatat penerimaan dari PO atau pembelian langsung. Gudang memeriksa barang sebelum stok bertambah."
                actions={
                    <div className="flex flex-wrap items-center gap-3">
                        {statusCounts.pending_confirmation > 0 && (
                            <Badge variant="warning">
                                {`${statusCounts.pending_confirmation} Menunggu Konfirmasi`}
                            </Badge>
                        )}
                        {canCreate && (
                            <Button
                                routeName="material-receipts.create"
                                href={route('material-receipts.create')}
                            >
                                <Icon name="plus" className="h-4 w-4" /> Catat Penerimaan Bahan
                            </Button>
                        )}
                        {canManagePo && (
                            <Button
                                variant="outline"
                                routeName="purchase-orders.create"
                                href={route('purchase-orders.create')}
                            >
                                <Icon name="plus" className="h-4 w-4" /> Buat PO Bahan Baku
                            </Button>
                        )}
                    </div>
                }
            />
            <div className="space-y-5">
                <FlashAlert />
                <PendingOrders
                    orders={pendingPurchaseOrders}
                    canCreate={canCreate}
                    canViewPo={canViewPo}
                />
                <div ref={filterBar}>
                    <FilterBar
                        search={filters.search}
                        placeholder={canViewPrices
                            ? "Cari no. penerimaan, PO, vendor, bahan, catatan atau 'Langsung'..."
                            : "Cari no. penerimaan, PO, vendor, bahan atau 'Langsung'..."}
                        onSearchSubmit={(search) => {
                            if (!filterBar.current?.querySelector<HTMLInputElement>('#receipt_date')?.reportValidity()) return;
                            const sort = orderSelect.current?.value;
                            visit({ search, date, ...(sort ? { sort } : ordering) });
                        }}
                    >
                        <div className="flex flex-wrap items-end gap-3">
                            <FormField htmlFor="receipt_date" label="Tanggal Terima">
                                <DateInput
                                    id="receipt_date"
                                    value={date}
                                    onChange={setDate}
                                />
                            </FormField>
                            <FormField htmlFor="receipt_order" label="Urutan">
                                <select
                                    id="receipt_order"
                                    ref={orderSelect}
                                    className={FORM_INPUT_CLASS}
                                    defaultValue={filters.sort ? '' : filters.dir}
                                    onChange={submitFilters}
                                >
                                    {filters.sort && (
                                        <option disabled value="">
                                            Sesuai kolom
                                        </option>
                                    )}
                                    <option value="desc">Terbaru</option>
                                    <option value="asc">Terlama</option>
                                </select>
                            </FormField>
                            <Button onClick={submitFilters}>Terapkan</Button>
                            {(filters.search || filters.date || filters.sort || filters.dir === 'asc') && (
                                <Button
                                    variant="outline"
                                    routeName="material-receipts.index"
                                    href={route('material-receipts.index', { status: filters.status })}
                                >
                                    Atur Ulang
                                </Button>
                            )}
                        </div>
                        <nav
                            aria-label="Filter status penerimaan"
                            className="mt-4 flex gap-2 overflow-x-auto border-t border-line pt-3"
                        >
                            {tabs.map(([status, label]) => (
                                <AppLink
                                    key={status}
                                    routeName="material-receipts.index"
                                    preserveScroll
                                    href={route('material-receipts.index', {
                                        ...ordering,
                                        search: filters.search,
                                        date: filters.date,
                                        status,
                                    })}
                                    aria-current={filters.status === status ? 'page' : undefined}
                                    className={`whitespace-nowrap rounded-lg px-3 py-2 text-small font-semibold ${filters.status === status ? 'bg-primary text-white' : 'text-muted hover:bg-slate-100'}`}
                                >
                                    {`${label} (${statusCounts[status]})`}
                                </AppLink>
                            ))}
                        </nav>
                    </FilterBar>
                </div>
                <Card padding={false} className="overflow-hidden">
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar penerimaan bahan baku"
                        className="table-region"
                    >
                        <table className="min-w-full text-left text-body [&_td]:px-5 [&_td]:py-4 [&_th]:px-5 [&_th]:py-3">
                            <thead className="whitespace-nowrap bg-primary/5 text-label uppercase text-muted">
                                <tr>
                                    <SortableHeader
                                        {...sortProps}
                                        column="receipt_number"
                                        label="No. Penerimaan"
                                    />
                                    <SortableHeader
                                        {...sortProps}
                                        column="receipt_date"
                                        label="Tanggal Terima"
                                        defaultDir="desc"
                                    />
                                    <th scope="col">Vendor &amp; Referensi</th>
                                    <th scope="col">Ringkasan Bahan</th>
                                    <SortableHeader {...sortProps} column="status" label="Status" />
                                    <th scope="col" className="text-right">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {receipts.data.map((receipt) => {
                                    const pending = receipt.status === 'pending_confirmation';
                                    const showUrl = route('material-receipts.show', receipt.id);
                                    const names = receipt.ingredient_names;
                                    return (
                                        <tr key={receipt.id} className="hover:bg-slate-50">
                                            <td className="whitespace-nowrap">
                                                <AppLink
                                                    routeName="material-receipts.show"
                                                    href={showUrl}
                                                    className="font-semibold text-primary hover:underline"
                                                >
                                                    {receipt.receipt_number}
                                                </AppLink>
                                                <p className="text-small text-muted">{names.length} item</p>
                                            </td>
                                            <td>
                                                {formatCompactDate(receipt.receipt_date)}
                                                <p className="text-small text-muted">
                                                    Oleh {receipt.creator_name ?? '-'}
                                                </p>
                                            </td>
                                            <td>
                                                {receipt.po_number ? (
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <Badge>Dari PO</Badge>
                                                        {receipt.purchase_order_id && canViewPo ? (
                                                            <AppLink
                                                                routeName="purchase-orders.show"
                                                                href={route(
                                                                    'purchase-orders.show',
                                                                    receipt.purchase_order_id,
                                                                )}
                                                                className="text-primary hover:underline"
                                                            >
                                                                {receipt.po_number}
                                                            </AppLink>
                                                        ) : (
                                                            receipt.po_number
                                                        )}
                                                    </div>
                                                ) : (
                                                    <Badge variant="neutral">
                                                        Penerimaan Langsung (Tanpa PO)
                                                    </Badge>
                                                )}
                                                <p className="mt-1 text-small">
                                                    {receipt.supplier_name ?? 'Pembelian Langsung / Umum'}
                                                </p>
                                            </td>
                                            <td>
                                                <p title={names.join(', ')}>
                                                    {names.slice(0, 2).join(', ') || '-'}{' '}
                                                    {names.length > 2 && `+${names.length - 2} lainnya`}
                                                </p>
                                                <p className="text-small text-success-text">
                                                    Baik {formatDecimal(receipt.good_quantity, 3)}
                                                </p>
                                                {receipt.damaged_quantity > 0 && (
                                                    <p className="text-small text-danger-text">
                                                        Rusak/Ditolak {formatDecimal(receipt.damaged_quantity, 3)}
                                                    </p>
                                                )}
                                            </td>
                                            <td>
                                                <Badge variant={receipt.status_variant}>
                                                    {receipt.status_short_label}
                                                </Badge>
                                                {receipt.status === 'rejected' &&
                                                    receipt.rejection_reason && (
                                                        <p
                                                            className="max-w-48 truncate text-small text-danger-text"
                                                            title={receipt.rejection_reason}
                                                        >
                                                            {receipt.rejection_reason}
                                                        </p>
                                                    )}
                                                {receipt.status === 'confirmed' && receipt.confirmer_name && (
                                                    <p className="text-small text-muted">
                                                        Oleh {receipt.confirmer_name}
                                                    </p>
                                                )}
                                            </td>
                                            <td>
                                                <div className="flex justify-end gap-2">
                                                    <RowActionButton
                                                        className="min-h-8 min-w-8"
                                                        icon={pending && canConfirm ? 'clipboard' : 'eye'}
                                                        tone={pending && canConfirm ? 'success' : 'neutral'}
                                                        label={`${pending && canConfirm ? 'Konfirmasi / Tolak' : 'Detail'} ${receipt.receipt_number}`}
                                                        routeName="material-receipts.show"
                                                        href={showUrl}
                                                    />
                                                    {pending && canEdit && (
                                                        <RowActionButton
                                                            className="min-h-8 min-w-8"
                                                            icon="pencil"
                                                            tone="primary"
                                                            label={`Edit ${receipt.receipt_number}`}
                                                            routeName="material-receipts.edit"
                                                            href={route('material-receipts.edit', receipt.id)}
                                                        />
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                                {!receipts.data.length && (
                                    <tr>
                                        <td colSpan={6} className="text-center text-muted">
                                            <Icon name="inbox" className="mx-auto mb-2 h-7 w-7" />
                                            <p className="font-semibold">Tidak ada data penerimaan bahan</p>
                                            {filters.status === 'pending_confirmation'
                                                ? 'Belum ada penerimaan bahan yang menunggu konfirmasi Gudang.'
                                                : 'Tidak ada data yang sesuai dengan filter atau pencarian Anda.'}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <Pagination paginated={receipts} />
                </Card>
            </div>
        </ErpLayout>
    );
}
