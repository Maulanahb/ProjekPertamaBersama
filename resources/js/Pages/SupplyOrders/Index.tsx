import { router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { TextInput } from '@/Components/Forms/FormInputs';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
import AppLink from '@/Components/Navigation/AppLink';
import NotaInvoiceTabs from '@/Components/Navigation/NotaInvoiceTabs';
import Pagination from '@/Components/Tables/Pagination';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatSourceType, getSupplyOrderStatus, SUPPLY_ORDER_STATUS } from '@/lib/statuses';
import { daysOverdue, formatCompactDate, formatPurposeCode, formatRupiah } from '@/lib/units';
import type { Paginated } from '@/types/pagination';
import type { SupplyOrderSummaryRow } from '@/types/ptmas';

interface Props {
    orders: SupplyOrderSummaryRow[];
    customers?: Array<{ id: number; name: string; city?: string | null }>;
    pagination?: Omit<Paginated<SupplyOrderSummaryRow>, 'data'>;
    canViewFinancials: boolean;
    canViewMargin?: boolean;
    today?: string;
    filters: { status: string; search?: string; tab?: string; customer_id?: string };
    stats: {
        pending: number;
        confirmed: number;
        delivered: number;
        delivered_today?: number;
        unbilled_nota?: number;
    };
}

export default function SupplyOrdersIndex({
    orders,
    customers = [],
    pagination,
    canViewFinancials,
    canViewMargin = false,
    filters,
    stats,
    today,
}: Props) {
    const showMargin = Boolean(canViewMargin);
    const [search, setSearch] = useState(filters.search ?? '');
    const activeTab = filters.tab ?? '';
    const activeStatus = filters.status ?? '';
    const activeCustomerId = filters.customer_id ?? '';
    const statusOptions = useMemo<ComboboxOption[]>(
        () =>
            Object.entries(SUPPLY_ORDER_STATUS).map(([status, meta]) => ({
                value: status,
                label: meta.label,
                keywords: `${status} ${meta.label}`,
            })),
        [],
    );
    const customerOptions = useMemo<ComboboxOption[]>(
        () =>
            customers.map((rs) => ({
                value: String(rs.id),
                label: rs.city ? `${rs.name} (${rs.city})` : rs.name,
                keywords: `${rs.name} ${rs.city ?? ''}`,
            })),
        [customers],
    );

    useEffect(() => {
        setSearch(filters.search ?? '');
    }, [filters.search, filters.tab, filters.status, filters.customer_id]);

    const { auth } = usePage().props;
    const canAccessWarehouse = Boolean(auth.permissions?.['warehouse.access']);
    const totalOrders = pagination?.total ?? orders.length;
    const todayLabel = today ? formatCompactDate(today) : 'Hari ini';
    const visibleNotaTotal = orders.reduce((sum, o) => sum + (o.total_sell_amount ?? 0), 0);

    function buildWhatsAppHref(order: SupplyOrderSummaryRow): string {
        const digits = (order.customer_phone ?? '').replace(/\D+/g, '');
        const normalizedPhone = digits.startsWith('0')
            ? `62${digits.slice(1)}`
            : digits.startsWith('62')
              ? digits
              : digits;
        const lines = [
            `Halo ${order.customer_name},`,
            `Berikut nota pengiriman PT MAS Supply:`,
            `No. Nota: ${order.nota_number || order.order_number}`,
            `No. PO: ${order.external_po_number || order.order_number}`,
            ...(order.nota_category ? [`Peruntukan: ${order.nota_category}`] : []),
            `Tanggal: ${formatCompactDate(order.realization_date || order.delivery_date)}`,
            `Total Tagihan: ${formatRupiah(order.total_sell_amount ?? 0)}`,
        ];
        const encoded = encodeURIComponent(lines.join('\n'));
        return normalizedPhone ? `https://wa.me/${normalizedPhone}?text=${encoded}` : `https://wa.me/?text=${encoded}`;
    }

    function applyFilters(
        nextStatus: string,
        nextSearch: string,
        nextTab = activeTab,
        nextCustomerId = activeCustomerId,
    ) {
        const params: Record<string, string> = {};
        if (nextStatus) {
            params.status = nextStatus;
        } else if (nextTab === 'timbang' || nextTab === 'nota') {
            params.tab = nextTab;
        }
        if (nextSearch.trim()) {
            params.search = nextSearch.trim();
        }
        if (nextCustomerId) {
            params.customer_id = nextCustomerId;
        }
        router.get('/supply-orders', params, { preserveState: true, preserveScroll: true });
    }

    function detailHref(orderId: number): string {
        const params = new URLSearchParams();
        if (activeStatus) {
            params.set('status', activeStatus);
        } else if (activeTab === 'timbang' || activeTab === 'nota') {
            params.set('tab', activeTab);
        }
        if (activeCustomerId) {
            params.set('customer_id', activeCustomerId);
        }
        if (filters.search?.trim()) {
            params.set('search', filters.search.trim());
        }
        if (pagination && pagination.current_page > 1) {
            params.set('page', String(pagination.current_page));
        }
        const qs = params.toString();
        return qs ? `/supply-orders/${orderId}?${qs}` : `/supply-orders/${orderId}`;
    }

    const resolvedInvoiceCustomerId = useMemo(() => {
        if (activeCustomerId) {
            return activeCustomerId;
        }
        const uniqueIds = Array.from(
            new Set(orders.map((o) => o.customer_id).filter(Boolean)),
        );
        return uniqueIds.length === 1 ? String(uniqueIds[0]) : '';
    }, [activeCustomerId, orders]);

    const currentBillingPeriod = today && /^\d{4}-\d{2}/.test(today) ? today.slice(0, 7) : '';
    const invoiceHref = (() => {
        const params = new URLSearchParams();
        if (currentBillingPeriod) {
            params.set('billing_period', currentBillingPeriod);
        }
        if (resolvedInvoiceCustomerId) {
            params.set('customer_id', resolvedInvoiceCustomerId);
        }
        const qs = params.toString();
        return qs ? `/monthly-invoices?${qs}` : '/monthly-invoices';
    })();

    const pageTitle =
        activeTab === 'timbang'
            ? 'Antrean Timbang & Pengiriman RS'
            : activeTab === 'nota'
              ? canViewFinancials
                  ? `Nota Harian (${todayLabel})`
                  : `Surat Jalan Hari Ini (${todayLabel})`
              : canViewFinancials
                ? 'Pesanan & Nota Pengiriman Rumah Sakit'
                : 'Surat Jalan & Pengiriman RS';

    const archiveSearchSuffix = search.trim() ? `&search=${encodeURIComponent(search.trim())}` : '';
    const allSearchSuffix = search.trim() ? `?search=${encodeURIComponent(search.trim())}` : '';

    const listTitle =
        activeTab === 'timbang'
            ? `Antrean Timbang (${totalOrders})`
            : activeTab === 'nota'
              ? `Nota Harian ${todayLabel} (${totalOrders})`
              : activeStatus === 'delivered'
                ? `Arsip Nota Terkirim (${totalOrders})`
                : `Daftar Pesanan (${totalOrders})`;

    const scopeLinks = [
        {
            key: 'timbang',
            label: `Antrean Timbang (${stats.confirmed})`,
            href: '/supply-orders?tab=timbang',
            active: activeTab === 'timbang' && !activeStatus,
        },
        {
            key: 'nota',
            label: `Nota Hari Ini (${stats.delivered_today ?? 0})`,
            href: '/supply-orders?tab=nota',
            active: activeTab === 'nota' && !activeStatus,
        },
        {
            key: 'archive',
            label: `Arsip Nota (${stats.delivered})`,
            href: '/supply-orders?status=delivered',
            active: activeStatus === 'delivered',
        },
        {
            key: 'all',
            label: 'Semua Pesanan',
            href: '/supply-orders',
            active: !activeTab && !activeStatus,
        },
    ];

    return (
        <ErpLayout title={pageTitle}>
            <PageHeader
                eyebrow={canViewFinancials ? 'Database Pesanan Terpadu PT MAS' : 'Pengiriman Gudang PT MAS'}
                title={pageTitle}
                subtitle={
                    canViewFinancials
                        ? 'Kelola timbang aktual, draf nota, dan nota final rumah sakit sebelum direkap ke Invoice Bulanan.'
                        : 'Cetak Surat Jalan (SJ) pengiriman rumah sakit tanpa informasi harga jual maupun margin.'
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {canViewFinancials ? (
                            <>
                                <AppLink
                                    href="/order-intakes"
                                    routeName="order-intakes.index"
                                    className="inline-flex min-h-8 min-w-8 items-center gap-1.5 rounded-full border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                >
                                    <Icon name="inbox" className="h-4 w-4" />
                                    Buka Pesanan (PO) Masuk
                                </AppLink>
                                {activeTab === 'timbang' ? (
                                    <AppLink
                                        href="/supply-orders?tab=nota"
                                        routeName="supply-orders.index"
                                        className="inline-flex min-h-8 min-w-8 items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                    >
                                        <span>Lihat Nota Hari Ini</span>
                                        <Icon name="arrow-right" className="h-4 w-4" />
                                    </AppLink>
                                ) : activeTab === 'nota' ? (
                                    <AppLink
                                        href={invoiceHref}
                                        routeName="monthly-invoices.index"
                                        className="inline-flex min-h-8 min-w-8 items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                    >
                                        <span>Lanjut ke Invoice</span>
                                        <Icon name="arrow-right" className="h-4 w-4" />
                                    </AppLink>
                                ) : (
                                    <AppLink
                                        href={invoiceHref}
                                        routeName="monthly-invoices.index"
                                        className="inline-flex min-h-8 min-w-8 items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                    >
                                        <Icon name="file" className="h-4 w-4" />
                                        <span>{`Rekap Invoice (${stats.unbilled_nota ?? 0} siap ditagih bulan ini)`}</span>
                                    </AppLink>
                                )}
                            </>
                        ) : canAccessWarehouse ? (
                            <AppLink
                                href="/shopping-list"
                                routeName="shopping-list.index"
                                className="inline-flex min-h-8 min-w-8 items-center gap-1.5 rounded-full border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                            >
                                <Icon name="clipboard" className="h-4 w-4" />
                                Buka Daftar Belanja
                            </AppLink>
                        ) : null}
                    </div>
                }
            />

            {/* Header Rumah Sakit + Ringkasan Nota / Surat Jalan */}
            <section
                aria-label="Filter Rumah Sakit dan ringkasan pengiriman"
                className="mb-3 flex flex-col gap-3 rounded-2xl border border-line bg-white p-4 sm:flex-row sm:items-center sm:justify-between print:hidden"
            >
                <div className="min-w-0 flex-1">
                    <label htmlFor="nota-hospital-filter" className="block text-xs font-medium text-muted">
                        Rumah sakit
                    </label>
                    <select
                        id="nota-hospital-filter"
                        value={activeCustomerId}
                        onChange={(event) => applyFilters(activeStatus, search, activeTab, event.target.value)}
                        className="mt-1 block w-full max-w-md rounded-xl border border-outline bg-canvas/60 px-3.5 py-2 text-sm font-bold text-ink focus:border-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary/30"
                    >
                        <option value="">Semua Rumah Sakit</option>
                        {customers.map((rs) => (
                            <option key={rs.id} value={String(rs.id)}>
                                {rs.city ? `${rs.name} (${rs.city})` : rs.name}
                            </option>
                        ))}
                    </select>
                </div>
                {canViewFinancials ? (
                    <div className="shrink-0 text-left sm:text-right">
                        <p className="text-xs font-medium text-muted">
                            {`${totalOrders} nota tampil · Siap ditagih bulan ini: ${stats.unbilled_nota ?? 0}`}
                        </p>
                        <p className="mt-0.5 text-xl font-bold text-primary tabular-nums">
                            {formatRupiah(visibleNotaTotal)}
                        </p>
                    </div>
                ) : (
                    <div className="shrink-0 text-left sm:text-right">
                        <p className="text-xs font-medium text-muted">
                            {`Surat jalan hari ini · ${todayLabel}`}
                        </p>
                        <p className="mt-0.5 text-xl font-bold text-emerald-600 tabular-nums">
                            {`${stats.delivered_today ?? 0} selesai`}
                        </p>
                    </div>
                )}
            </section>

            <NotaInvoiceTabs
                active={activeTab === 'nota' && !activeStatus ? 'nota' : null}
                mode={canViewFinancials ? 'admin' : 'gudang'}
                customerId={resolvedInvoiceCustomerId}
            />

            {!canViewFinancials && (
                <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">Menunggu Konfirmasi</p>
                        <p className="mt-1 text-2xl font-bold text-amber-600 tabular-nums">{stats.pending}</p>
                        <p className="mt-0.5 text-xs text-muted">Semua tanggal</p>
                    </div>
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">Antrean Timbang</p>
                        <p className="mt-1 text-2xl font-bold text-mas-green tabular-nums">{stats.confirmed}</p>
                        <p className="mt-0.5 text-xs text-muted">Siap &amp; sedang disiapkan</p>
                    </div>
                    <div className="rounded-[20px] border border-line bg-white p-5">
                        <p className="text-xs font-semibold uppercase tracking-wider text-muted">{`Nota Hari Ini · ${todayLabel}`}</p>
                        <p className="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">{stats.delivered_today ?? 0}</p>
                        <p className="mt-0.5 text-xs text-muted">{`Total arsip terkirim: ${stats.delivered}`}</p>
                    </div>
                </div>
            )}

            {canViewFinancials && stats.pending > 0 && activeStatus !== 'pending' && (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-900">
                    <span className="font-medium">
                        {`Ada ${stats.pending} pesanan menunggu konfirmasi Admin sebelum masuk antrean timbang gudang.`}
                    </span>
                    <AppLink
                        href="/supply-orders?status=pending"
                        routeName="supply-orders.index"
                        className="inline-flex min-h-8 items-center rounded-full border border-amber-700 bg-white px-3 py-1 font-semibold text-amber-900 hover:bg-amber-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        Lihat Menunggu Konfirmasi
                    </AppLink>
                </div>
            )}

            <nav
                aria-label="Lingkup daftar pesanan"
                className="mb-4 flex gap-2 overflow-x-auto pb-1"
            >
                {scopeLinks.map((scope) => (
                    <AppLink
                        key={scope.key}
                        href={scope.href}
                        routeName="supply-orders.index"
                        aria-current={scope.active ? 'page' : undefined}
                        className={`inline-flex min-h-9 shrink-0 items-center rounded-full border px-4 py-1.5 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                            scope.active
                                ? 'border-primary bg-primary text-white shadow-sm'
                                : 'border-outline bg-white text-ink hover:bg-[#F5F7FA]'
                        }`}
                    >
                        {scope.label}
                    </AppLink>
                ))}
            </nav>

            {activeTab === 'nota' && (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-white px-4 py-2.5 text-xs text-muted">
                    <span>
                        {`Lingkup Nota Harian (${todayLabel}): hanya menampilkan nota terkirim dengan tanggal realisasi hari ini. Pencarian tetap di dalam lingkup ini.`}
                    </span>
                    <div className="flex flex-wrap items-center gap-2">
                        <AppLink
                            href={`/supply-orders?status=delivered${archiveSearchSuffix}`}
                            routeName="supply-orders.index"
                            className="inline-flex min-h-8 items-center rounded-full border border-outline bg-[#F5F7FA] px-3 py-1 font-semibold text-ink hover:bg-slate-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            Buka Arsip Nota
                        </AppLink>
                        <AppLink
                            href={`/supply-orders${allSearchSuffix}`}
                            routeName="supply-orders.index"
                            className="inline-flex min-h-8 items-center rounded-full border border-outline bg-white px-3 py-1 font-semibold text-ink hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            Semua Pesanan
                        </AppLink>
                    </div>
                </div>
            )}

            {activeTab === 'timbang' && (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-white px-4 py-2.5 text-xs text-muted">
                    <span>
                        Lingkup Antrean Timbang: hanya menampilkan pesanan Siap Disiapkan dan Sedang Disiapkan. Pencarian tetap di dalam antrean ini.
                    </span>
                    <AppLink
                        href={`/supply-orders${allSearchSuffix}`}
                        routeName="supply-orders.index"
                        className="inline-flex min-h-8 items-center rounded-full border border-outline bg-[#F5F7FA] px-3 py-1 font-semibold text-ink hover:bg-slate-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        Buka Arsip Semua Pesanan
                    </AppLink>
                </div>
            )}

            <div className="overflow-hidden rounded-[20px] border border-line bg-white">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3.5">
                    <h2 className="text-sm font-bold text-ink">{listTitle}</h2>
                    <search className="w-full sm:w-auto">
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                applyFilters(activeStatus, search, activeTab);
                            }}
                            className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-center"
                        >
                            <TextInput
                                type="search"
                                name="search"
                                aria-label="Cari nomor pesanan, PO, atau rumah sakit"
                                placeholder="Cari SO, nota, PO, atau RS"
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                className="h-9 rounded-[20px] px-3.5 py-0 text-xs leading-normal sm:w-64 sm:min-w-[14rem]"
                            />
                            <div className="w-full sm:w-52">
                                <Combobox
                                    aria-label="Filter Rumah Sakit"
                                    value={activeCustomerId}
                                    options={customerOptions}
                                    clearable
                                    onValueChange={(nextCustomerId) =>
                                        applyFilters(activeStatus, search, activeTab, nextCustomerId)
                                    }
                                    placeholder="Cari rumah sakit..."
                                    emptyText="Rumah sakit tidak ditemukan."
                                    className="h-9 rounded-[20px] py-1 text-xs leading-tight"
                                />
                            </div>
                            <div className="w-full sm:w-48">
                                <Combobox
                                    aria-label="Status pesanan"
                                    value={activeStatus}
                                    options={statusOptions}
                                    clearable
                                    onValueChange={(nextStatus) =>
                                        applyFilters(nextStatus, search, nextStatus ? '' : activeTab)
                                    }
                                    placeholder="Cari status..."
                                    emptyText="Status tidak ditemukan."
                                    className="h-9 rounded-[20px] py-1 text-xs leading-tight"
                                />
                            </div>
                            <Button type="submit" variant="outline" size="sm" className="shrink-0 whitespace-nowrap">
                                Cari
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="shrink-0 whitespace-nowrap"
                                onClick={() => {
                                    setSearch('');
                                    if (activeStatus || filters.search || activeCustomerId) {
                                        applyFilters('', '', activeTab, '');
                                    }
                                }}
                            >
                                Atur Ulang
                            </Button>
                        </form>
                    </search>
                </div>

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Daftar pesanan dan nota pengiriman rumah sakit"
                    className="table-region"
                >
                    <table className="block w-full text-left font-sans text-sm md:table md:min-w-[820px]">
                        <thead className="hidden md:table-header-group">
                            <tr>
                                <th scope="col" className="px-4 py-3">
                                    <abbr title="Pesanan Suplai (SO)">Pesanan</abbr> &amp;{' '}
                                    <abbr title="Nota Pengiriman (NT)">Nota</abbr>
                                </th>
                                <th scope="col" className="px-4 py-3">Rumah Sakit</th>
                                <th scope="col" className="px-4 py-3">
                                    Sumber / <abbr title="Pesanan Pembelian Rumah Sakit">No. PO RS</abbr>
                                </th>
                                <th scope="col" className="px-4 py-3">
                                    {activeTab === 'nota' ? 'Tgl Realisasi' : 'Tgl Kirim'}
                                </th>
                                <th scope="col" className="px-4 py-3 text-right">Item</th>
                                {canViewFinancials && (
                                    <th scope="col" className="px-4 py-3 text-right">Total Kontrak</th>
                                )}
                                {canViewFinancials && showMargin && (
                                    <th scope="col" className="px-4 py-3 text-right">Est. Margin</th>
                                )}
                                <th scope="col" className="px-4 py-3">Status</th>
                                <th scope="col" className="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="block divide-y divide-line md:table-row-group">
                            {orders.length === 0 && (
                                <tr className="block md:table-row">
                                    <td
                                        colSpan={canViewFinancials ? (showMargin ? 9 : 8) : 7}
                                        className="block p-6 text-center text-muted md:table-cell"
                                    >
                                        <p className="font-medium text-ink">
                                            {activeTab === 'nota'
                                                ? `Tidak ada nota terkirim untuk realisasi ${todayLabel} yang sesuai.`
                                                : activeTab === 'timbang'
                                                  ? 'Tidak ada pesanan pada antrean timbang yang sesuai.'
                                                  : 'Tidak ada pesanan yang sesuai. Coba ubah atau atur ulang filter.'}
                                        </p>
                                        {activeTab === 'nota' && (
                                            <div className="mt-3 flex flex-wrap justify-center gap-2">
                                                <AppLink
                                                    href={`/supply-orders?status=delivered${archiveSearchSuffix}`}
                                                    routeName="supply-orders.index"
                                                    className="inline-flex min-h-8 items-center rounded-full border border-outline bg-[#F5F7FA] px-3 py-1 text-xs font-semibold text-ink hover:bg-slate-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                                >
                                                    Cari di Arsip Nota
                                                </AppLink>
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            )}
                            {orders.map((order) => {
                                const meta = getSupplyOrderStatus(order.status);
                                const closed = order.status === 'delivered' || order.status === 'cancelled';
                                const canPrepare = order.status === 'confirmed' || order.status === 'preparing';
                                const overdue = closed ? 0 : daysOverdue(order.delivery_date, today);
                                const isDraftNota = Boolean(
                                    order.has_draft_nota ??
                                        (Boolean(order.nota_number) && (order.status === 'confirmed' || order.status === 'preparing')),
                                );
                                const canPrintPdf = Boolean(
                                    order.nota_number && (isDraftNota || order.status === 'delivered'),
                                );
                                const pdfLabel = canViewFinancials
                                    ? order.status === 'delivered'
                                        ? 'Cetak Nota Final'
                                        : 'Lihat Draf Nota'
                                    : 'Surat Jalan';
                                const weighedCount = order.weighed_items_count ?? 0;

                                return (
                                    <tr
                                        key={order.id}
                                        className="flex flex-col gap-2 px-4 py-3.5 hover:bg-slate-50/70 md:table-row md:p-0"
                                    >
                                        <td className="block md:table-cell md:px-4 md:py-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2 md:block">
                                                <div>
                                                    <div className="font-sans text-xs font-bold text-ink tabular-nums">
                                                        {order.order_number}
                                                    </div>
                                                    {order.nota_number && (
                                                        <div className="font-sans text-[11px] text-mas-green tabular-nums">
                                                            {order.nota_number}
                                                            {isDraftNota && (
                                                                <span className="ml-1.5 rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-900">
                                                                    Draf
                                                                </span>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                                <div className="flex flex-wrap gap-1 md:hidden">
                                                    <Badge variant={meta.variant}>{meta.label}</Badge>
                                                    {overdue > 0 && (
                                                        <Badge variant="danger">{`Lewat ${overdue} hari`}</Badge>
                                                    )}
                                                </div>
                                            </div>
                                            {order.has_pending_revision && (
                                                <span className="text-xs font-semibold text-amber-800">
                                                    Revisi menunggu
                                                </span>
                                            )}
                                            {order.nota_category && (
                                                <div className="mt-0.5 inline-flex rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-700">
                                                    {(() => {
                                                        const pCode = formatPurposeCode(order.nota_category);
                                                        return pCode
                                                            ? `Peruntukan: ${order.nota_category} (${pCode})`
                                                            : `Peruntukan: ${order.nota_category}`;
                                                    })()}
                                                </div>
                                            )}
                                        </td>
                                        <td className="block md:table-cell md:px-4 md:py-3">
                                            <div className="font-semibold text-ink">{order.customer_name}</div>
                                            {order.customer_city && (
                                                <div className="text-xs text-muted">{order.customer_city}</div>
                                            )}
                                        </td>
                                        <td className="block md:table-cell md:px-4 md:py-3">
                                            <div className="flex flex-wrap items-center gap-2 md:block">
                                                <Badge variant="neutral">{formatSourceType(order.source_type)}</Badge>
                                                <div className="font-sans text-[11px] text-muted tabular-nums md:mt-1">
                                                    {`PO: ${order.external_po_number || order.order_number}`}
                                                </div>
                                            </div>
                                        </td>
                                        <td className="block text-xs tabular-nums md:table-cell md:px-4 md:py-3">
                                            <span className="text-muted md:hidden">
                                                {order.status === 'delivered' ? 'Realisasi: ' : 'Jadwal kirim: '}
                                            </span>
                                            {formatCompactDate(
                                                order.status === 'delivered' && order.realization_date
                                                    ? order.realization_date
                                                    : order.delivery_date,
                                            )}
                                        </td>
                                        <td className="block text-xs tabular-nums md:table-cell md:px-4 md:py-3 md:text-right md:text-sm">
                                            <span className="text-muted md:hidden">Baris barang: </span>
                                            {order.items_count}
                                            {canPrepare && (
                                                <div className="text-[11px] text-muted">
                                                    {weighedCount > 0
                                                        ? `Draf ${weighedCount}/${order.items_count}`
                                                        : 'Belum ditimbang'}
                                                </div>
                                            )}
                                        </td>
                                        {canViewFinancials && (
                                            <td className="block font-sans text-xs font-semibold tabular-nums md:table-cell md:px-4 md:py-3 md:text-right">
                                                <span className="font-normal text-muted md:hidden">Total Kontrak: </span>
                                                {formatRupiah(order.total_sell_amount ?? 0)}
                                            </td>
                                        )}
                                        {canViewFinancials && showMargin && (
                                            <td className="block font-sans text-xs font-semibold text-emerald-700 tabular-nums md:table-cell md:px-4 md:py-3 md:text-right">
                                                <span className="font-normal text-muted md:hidden">Est. Margin: </span>
                                                {order.is_cost_complete === false ||
                                                order.margin_amount === null ||
                                                order.margin_amount === undefined
                                                    ? 'Belum lengkap'
                                                    : formatRupiah(order.margin_amount)}
                                            </td>
                                        )}
                                        <td className="hidden md:table-cell md:px-4 md:py-3">
                                            <div className="flex flex-wrap gap-1">
                                                <Badge variant={meta.variant}>{meta.label}</Badge>
                                                {overdue > 0 && (
                                                    <Badge variant="danger">{`Lewat ${overdue} hari`}</Badge>
                                                )}
                                            </div>
                                            {canViewFinancials && order.invoice_number && (
                                                <div className="mt-1 font-sans text-[10px] text-emerald-700 tabular-nums">
                                                    {order.invoice_number}
                                                </div>
                                            )}
                                        </td>
                                        <td className="block pt-1 md:table-cell md:px-4 md:py-3 md:pt-3 md:text-right">
                                            <div className="flex flex-wrap items-center gap-1.5 md:justify-end md:whitespace-nowrap">
                                                <Button
                                                    href={detailHref(order.id)}
                                                    routeName="supply-orders.show"
                                                    size="sm"
                                                    variant={canPrepare ? 'primary' : 'outline'}
                                                >
                                                    {canPrepare
                                                        ? 'Timbang & Siapkan'
                                                        : closed && !canViewFinancials
                                                          ? 'Detail Timbang'
                                                          : 'Lihat'}
                                                </Button>
                                                {canViewFinancials && order.status === 'delivered' && (
                                                    <a
                                                        href={buildWhatsAppHref(order)}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="inline-flex min-h-8 min-w-8 items-center gap-1 rounded-full border border-emerald-700 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-900 hover:bg-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                                    >
                                                        <Icon name="send" className="h-3.5 w-3.5" />
                                                        WA
                                                    </a>
                                                )}
                                                {canPrintPdf && order.status === 'delivered' && (
                                                    <a
                                                        href={`/supply-orders/${order.id}/nota-print`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex min-h-8 min-w-8 items-center gap-1 rounded-full border border-primary/30 bg-primary/5 px-3 py-1 text-xs font-semibold text-primary hover:bg-primary/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                                    >
                                                        <Icon name="pencil" className="h-3.5 w-3.5" />
                                                        Ttd &amp; Cetak
                                                    </a>
                                                )}
                                                {canPrintPdf && (
                                                    <a
                                                        href={`/supply-orders/${order.id}/nota-pdf`}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex min-h-8 min-w-8 items-center gap-1 rounded-full border border-outline bg-white px-3 py-1 text-xs font-semibold text-ink hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                                    >
                                                        <Icon name="printer" className="h-3.5 w-3.5" />
                                                        {pdfLabel}
                                                    </a>
                                                )}
                                                {canViewFinancials && order.status === 'delivered' && !order.monthly_invoice_id && (
                                                    <AppLink
                                                        href={`/monthly-invoices?billing_period=${encodeURIComponent(
                                                            (order.realization_date || order.delivery_date).slice(0, 7),
                                                        )}&customer_id=${order.customer_id}`}
                                                        routeName="monthly-invoices.index"
                                                        className="inline-flex min-h-8 min-w-8 items-center gap-1 rounded-full bg-primary px-3 py-1 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                                    >
                                                        <span>Invoice</span>
                                                        <Icon name="arrow-right" className="h-3 w-3" />
                                                    </AppLink>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {pagination && <Pagination paginated={{ ...pagination, data: orders }} />}
            </div>
        </ErpLayout>
    );
}
