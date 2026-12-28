import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { DateInput, FORM_INPUT_CLASS, FormField } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import InventoryTabs from '@/Components/Navigation/InventoryTabs';
import ProcurementTabs from '@/Components/Navigation/ProcurementTabs';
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
                        {`Pembelian Vendor Menunggu Penerimaan (${orders.length})`}
                    </h2>
                    <p className="text-small text-muted">
                        Pembelian Vendor yang masih dipesan atau baru diterima sebagian.
                    </p>
                </div>
                {canViewPo && (
                    <AppLink
                        routeName="purchase-orders.index"
                        href={route('purchase-orders.index')}
                        className="inline-flex items-center gap-2 text-small font-medium text-primary"
                    >
                        Lihat Semua Pembelian Vendor <Icon name="arrow" className="h-4 w-4" />
                    </AppLink>
                )}
            </div>
            <div
                tabIndex={0}
                role="region"
                aria-label="Pembelian Vendor menunggu penerimaan"
                className="table-region"
            >
                <table className="min-w-full text-left text-body [&_td]:px-5 [&_td]:py-3 [&_th]:px-5 [&_th]:py-3">
                    <thead className="whitespace-nowrap bg-primary/5 text-label uppercase text-muted">
                        <tr>
                            <th scope="col">No. Pembelian Vendor</th>
                            <th scope="col">Vendor</th>
                            <th scope="col">Status</th>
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
                                    {canViewPo ? (
                                        <AppLink
                                            routeName="purchase-orders.show"
                                            href={route('purchase-orders.show', {
                                                purchaseOrder: po.id,
                                                from: 'material-receipts',
                                            })}
                                            className="font-semibold text-primary hover:underline"
                                        >
                                            {po.order_number}
                                        </AppLink>
                                    ) : (
                                        <span className="font-semibold text-ink">
                                            {po.order_number}
                                        </span>
                                    )}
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
                                                    from: 'material-receipts',
                                                })}
                                            />
                                        )}
                                        {canViewPo && (
                                            <RowActionButton
                                                className="min-h-8 min-w-8"
                                                icon="eye"
                                                label={`Detail PO ${po.order_number}`}
                                                routeName="purchase-orders.show"
                                                href={route('purchase-orders.show', {
                                                    purchaseOrder: po.id,
                                                    from: 'material-receipts',
                                                })}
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
    pendingReceipts = [],
    pendingPurchaseOrders,
    flowContext = {},
    backUrl,
    backLabel,
    filters,
    statusCounts,
}: ReceiptsIndexProps) {
    const { auth } = usePage().props;
    const canCreate = auth.permissions['material-receipts.create'];
    const canConfirm = auth.permissions['material-receipts.confirm'];
    const canViewPo = Boolean(auth.permissions['purchase-orders.view']);
    const canManagePo = Boolean(auth.permissions['purchase-orders.manage']);
    const canViewPrices = Boolean(auth.permissions['ptmas.prices.manage']);
    const isGudang = auth.user?.role === 'gudang';
    const filterBar = useRef<HTMLDivElement>(null);
    const orderSelect = useRef<HTMLSelectElement>(null);
    const submitFilters = () => filterBar.current?.querySelector('form')?.requestSubmit();
    const [searchQuery, setSearchQuery] = useState(filters.search);
    const [date, setDate] = useState(filters.date);

    useEffect(() => {
        setSearchQuery(filters.search);
    }, [filters.search]);

    const formatPaginationLabel = (rawLabel: string): string => {
        const cleaned = rawLabel
            .replace(/&laquo;/g, '«')
            .replace(/&raquo;/g, '»')
            .replace(/&amp;/g, '&')
            .trim();
        if (cleaned.toLowerCase().includes('previous')) return '« Sebelumnya';
        if (cleaned.toLowerCase().includes('next')) return 'Berikutnya »';
        return cleaned;
    };
    const ordering: Record<string, string> = filters.sort
        ? { sort: filters.sort, dir: filters.dir }
        : { sort: filters.dir };
    const hasFlowContext = Object.keys(flowContext).length > 0;
    const detailContextParams = (): Record<string, string | number> => {
        if (hasFlowContext) {
            return { ...flowContext };
        }
        const params: Record<string, string | number> = { from: 'material-receipts' };
        if (filters.status && filters.status !== 'all') params.mr_status = filters.status;
        if (filters.search) params.mr_search = filters.search;
        if (filters.date) params.mr_date = filters.date;
        if (filters.sort) {
            params.mr_sort = filters.sort;
            params.mr_dir = filters.dir;
        } else if (filters.dir === 'asc') {
            params.mr_sort = 'asc';
        }
        if (receipts.current_page > 1) params.mr_page = receipts.current_page;
        return params;
    };
    const receiptShowHref = (id: number) =>
        route('material-receipts.show', { materialReceipt: id, ...detailContextParams() });
    const receiptEditHref = (id: number) =>
        route('material-receipts.edit', { materialReceipt: id, ...detailContextParams() });
    const visit = (params: Record<string, string>) => {
        router.get(
            route('material-receipts.index'),
            { ...flowContext, status: filters.status, ...params },
            { preserveScroll: true, replace: true },
        );
    };
    const onSort = (sort: string, dir: SortDirection) =>
        visit({ search: filters.search, date: filters.date, sort, dir });
    const sortProps = { currentSort: filters.sort, currentDir: filters.dir, onSort };

    return (
        <ErpLayout title={isGudang ? 'Penerimaan Fisik' : 'Pembelian & Penerimaan'}>
            <PageHeader
                eyebrow={isGudang ? 'Persediaan' : 'Pengadaan & Stok'}
                title={isGudang ? 'Penerimaan Fisik' : 'Pembelian & Penerimaan'}
                subtitle={
                    isGudang
                        ? 'Periksa dan konfirmasi barang masuk dari vendor atau pasar sebelum saldo stok bertambah.'
                        : 'Catat pembelian dari vendor atau pasar, lalu pantau konfirmasi fisik Gudang sebelum stok bertambah.'
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {backUrl && backLabel && (
                            <Button
                                variant="outline"
                                routeName={backUrl.includes('/shopping-list') ? 'shopping-list.index' : 'material-receipts.index'}
                                href={backUrl}
                            >
                                <Icon name="arrow-left" className="h-4 w-4" /> {backLabel}
                            </Button>
                        )}
                        {canCreate && (
                            <Button
                                routeName="material-receipts.create"
                                href={route('material-receipts.create', hasFlowContext ? flowContext : { from: 'material-receipts' })}
                            >
                                <Icon name="plus" className="h-4 w-4" /> Catat Pembelian
                            </Button>
                        )}
                        {canManagePo && (
                            <Button
                                variant="outline"
                                routeName="purchase-orders.create"
                                href={route('purchase-orders.create')}
                            >
                                <Icon name="plus" className="h-4 w-4" /> Buat Pembelian Vendor
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            routeName="shopping-list.index"
                            href={backUrl && backUrl.includes('/shopping-list') ? backUrl : '/shopping-list'}
                        >
                            Daftar Belanja
                        </Button>
                        {!isGudang && (
                            <Button
                                variant="outline"
                                routeName="stock-cards.index"
                                href={route('stock-cards.index')}
                            >
                                Kartu Stok
                            </Button>
                        )}
                    </div>
                }
            />
            {isGudang ? (
                <InventoryTabs current="material-receipts.index" />
            ) : (
                <ProcurementTabs current="material-receipts.index" />
            )}
            <div className="space-y-5">
                <FlashAlert />

                {/* Paling Atas: Penerimaan Menunggu Konfirmasi */}
                <Card padding={false} className="overflow-hidden border-amber-200">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-amber-200/80 bg-amber-50/70 px-5 py-3.5">
                        <div>
                            <h2 className="font-display text-h3 text-ink">
                                {`Menunggu Konfirmasi (${statusCounts.pending_confirmation})`}
                            </h2>
                            <p className="text-xs text-muted">
                                Perlu diperiksa dan dikonfirmasi oleh Gudang agar stok masuk ke Kartu Stok.
                            </p>
                        </div>
                        {statusCounts.pending_confirmation > 0 && (
                            <Badge variant="warning">Perlu Tindakan Gudang</Badge>
                        )}
                    </div>

                    {pendingReceipts.length === 0 ? (
                        <p className="px-5 py-4 text-sm text-muted">
                            Tidak ada penerimaan yang sedang menunggu konfirmasi.
                        </p>
                    ) : (
                        <div className="divide-y divide-line">
                            {pendingReceipts.map((item) => (
                                <div key={item.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <AppLink
                                                routeName="material-receipts.show"
                                                href={receiptShowHref(item.id)}
                                                className="font-semibold text-primary hover:underline"
                                            >
                                                {item.receipt_number}
                                            </AppLink>
                                            <span className="text-xs text-muted">
                                                {formatCompactDate(item.receipt_date)}
                                            </span>
                                            {item.po_number && (
                                                <Badge variant="info">{`Pembelian Vendor ${item.po_number}`}</Badge>
                                            )}
                                        </div>
                                        <p className="mt-0.5 text-xs text-muted">
                                            {`${item.supplier_name ?? 'Pembelian Pasar Langsung'} · ${item.ingredient_names.slice(0, 3).join(', ')}${item.ingredient_names.length > 3 ? ` +${item.ingredient_names.length - 3} lainnya` : ''}`}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button
                                            size="sm"
                                            variant={canConfirm ? 'primary' : 'outline'}
                                            routeName="material-receipts.show"
                                            href={receiptShowHref(item.id)}
                                        >
                                            {canConfirm ? 'Periksa & Konfirmasi' : 'Lihat Detail'}
                                        </Button>
                                        {auth.user?.role === 'super_admin' && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                routeName="material-receipts.edit"
                                                href={receiptEditHref(item.id)}
                                            >
                                                Ubah Draf
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </Card>

                {/* Riwayat dengan Pencarian dan Filter Tanggal */}
                <div ref={filterBar}>
                    <div className="rounded-card border border-line bg-white p-3.5 shadow-card">
                        <div className="flex flex-col gap-3 lg:flex-row lg:items-center">
                            <search className="flex-1">
                                <form
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        if (!filterBar.current?.querySelector<HTMLInputElement>('#receipt_date')?.reportValidity()) return;
                                        const sort = orderSelect.current?.value;
                                        visit({ search: searchQuery, date, ...(sort ? { sort } : ordering) });
                                    }}
                                    role="search"
                                    className="relative flex-1"
                                >
                                    <Icon
                                        name="search"
                                        className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                                    />
                                    <input
                                        type="search"
                                        name="search"
                                        value={searchQuery}
                                        onChange={(event) => setSearchQuery(event.target.value)}
                                        placeholder={canViewPrices
                                            ? "Cari no. penerimaan, Pembelian Vendor, vendor, bahan, catatan atau 'Langsung'..."
                                            : "Cari no. penerimaan, Pembelian Vendor, vendor, bahan atau 'Langsung'..."}
                                        aria-label={canViewPrices
                                            ? "Cari no. penerimaan, Pembelian Vendor, vendor, bahan, catatan atau 'Langsung'..."
                                            : "Cari no. penerimaan, Pembelian Vendor, vendor, bahan atau 'Langsung'..."}
                                        autoCorrect="off"
                                        autoCapitalize="none"
                                        spellCheck={false}
                                        className="h-10 w-full rounded-lg border border-line bg-slate-50 pl-10 pr-4 text-sm text-ink placeholder:text-muted/70 focus:border-primary focus:bg-white focus:ring-2 focus:ring-primary"
                                    />
                                    <button type="submit" tabIndex={-1} className="sr-only">
                                        Cari
                                    </button>
                                </form>
                            </search>
                        </div>
                        <div className="mt-3">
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
                        </div>
                    </div>
                </div>
                <Card padding={false} className="overflow-hidden">
                    <div className="border-b border-line px-5 py-3.5">
                        <h2 className="font-display text-h3 text-ink">Riwayat Pembelian &amp; Penerimaan</h2>
                    </div>
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar riwayat pembelian dan penerimaan"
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
                                    const showUrl = receiptShowHref(receipt.id);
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
                                                        <Badge>Pembelian Vendor</Badge>
                                                        {canViewPo && receipt.purchase_order_id ? (
                                                            <AppLink
                                                                routeName="purchase-orders.show"
                                                                href={route('purchase-orders.show', {
                                                                    purchaseOrder: receipt.purchase_order_id,
                                                                    from: 'material-receipts',
                                                                })}
                                                                className="text-primary hover:underline"
                                                            >
                                                                {receipt.po_number}
                                                            </AppLink>
                                                        ) : (
                                                            <span className="font-medium text-ink">
                                                                {receipt.po_number}
                                                            </span>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <Badge variant="neutral">
                                                        Pembelian Langsung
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
                                                    {pending && auth.user?.role === 'super_admin' && (
                                                        <RowActionButton
                                                            className="min-h-8 min-w-8"
                                                            icon="pencil"
                                                            tone="primary"
                                                            label={`Edit ${receipt.receipt_number}`}
                                                            routeName="material-receipts.edit"
                                                            href={receiptEditHref(receipt.id)}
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
                    {receipts.last_page > 1 && (
                        <nav
                            role="navigation"
                            aria-label="Navigasi halaman"
                            className="flex flex-col items-center justify-between gap-3 border-t border-line bg-primary/5 px-6 py-4 sm:flex-row"
                        >
                            <p className="text-small text-muted">
                                Menampilkan <span className="font-semibold text-ink">{receipts.from ?? 0}</span> sampai{' '}
                                <span className="font-semibold text-ink">{receipts.to ?? 0}</span> dari{' '}
                                <span className="font-semibold text-ink">{receipts.total}</span> data
                            </p>
                            <div className="flex flex-wrap items-center gap-1">
                                {receipts.links.map((link, index) => {
                                    const label = formatPaginationLabel(link.label);
                                    const pageAriaLabel = /^\d+$/.test(label) ? `Halaman ${label}` : undefined;
                                    if (!link.url) {
                                        return (
                                            <span
                                                key={`${index}-${label}`}
                                                className="inline-flex cursor-not-allowed items-center rounded-lg border border-line bg-white/60 px-3 py-1.5 text-xs font-medium text-muted"
                                            >
                                                {label}
                                            </span>
                                        );
                                    }
                                    return (
                                        <Link
                                            key={`${index}-${label}`}
                                            href={link.url}
                                            preserveScroll
                                            preserveState
                                            aria-label={pageAriaLabel}
                                            aria-current={link.active ? 'page' : undefined}
                                            className={`inline-flex items-center rounded-lg border px-3 py-1.5 text-xs font-medium transition ${
                                                link.active
                                                    ? 'border-primary bg-primary text-white shadow-sm'
                                                    : 'border-line bg-white text-ink hover:border-primary hover:text-primary'
                                            }`}
                                        >
                                            {label}
                                        </Link>
                                    );
                                })}
                            </div>
                        </nav>
                    )}
                </Card>

                {/* Aksi Sekunder: Pembelian Vendor Menunggu Penerimaan */}
                <PendingOrders
                    orders={pendingPurchaseOrders}
                    canCreate={auth.user?.role === 'super_admin'}
                    canViewPo={canViewPo}
                />
            </div>
        </ErpLayout>
    );
}
