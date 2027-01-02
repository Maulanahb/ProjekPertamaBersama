import { router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import DashboardChartsSection from '@/Components/Analytics/DashboardChartsSection';
import OperationsExpenseSection from '@/Components/Analytics/OperationsExpenseSection';
import OwnerFinancialReportPanel, {
    TAX_STATUS_NOTICE,
    type ReportDetailSection,
} from '@/Components/Analytics/OwnerFinancialReportPanel';
import PurchasePriceRiskPanel from '@/Components/Analytics/PurchasePriceRiskPanel';
import MiniSparkline from '@/Components/Charts/MiniSparkline';
import ActionQueueCard from '@/Components/Dashboard/ActionQueueCard';
import BiInsightPanels from '@/Components/Dashboard/BiInsightPanels';
import ExecutiveKpiStrip from '@/Components/Dashboard/ExecutiveKpiStrip';
import HospitalPerformanceSection from '@/Components/Dashboard/HospitalPerformanceSection';
import {
    formatCompactRp,
    type PtMasAdminDashboardProps,
} from '@/Components/Dashboard/types';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { FORM_INPUT_CLASS, MonthInput } from '@/Components/Forms/FormInputs';
import { buildFlowTabs } from '@/Components/Navigation/AdminFlowTabs';
import AppLink from '@/Components/Navigation/AppLink';
import { Alert, AlertDescription, AlertTitle } from '@/Components/Ui/Alert';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatPeriodMonth, formatRupiah } from '@/lib/units';
import type { OwnerReportHospitalRow } from '@/types/ptmas';

type MarginTab = 'overview' | 'reports' | 'operations';

const MARGIN_TABS: ReadonlyArray<{ id: MarginTab; label: string }> = [
    { id: 'overview', label: 'Grafik & Margin' },
    { id: 'reports', label: 'Rekonsiliasi & Laporan' },
    { id: 'operations', label: 'Risiko Harga & Biaya Lain' },
];

const OPERATION_ERROR_KEYS = [
    'ingredient_id',
    'new_buy_price',
    'reason',
    'expense_date',
    'category',
    'description',
    'amount',
];

function resolveInitialMarginTab(url: string): MarginTab {
    const qs = url.includes('?') ? url.split('?')[1] : '';
    const raw = new URLSearchParams(qs).get('tab');
    if (raw === 'reports' || raw === 'finance') {
        return 'reports';
    }
    if (raw === 'operations' || raw === 'risk') {
        return 'operations';
    }
    return 'overview';
}

export default function PtMasAdminDashboard({
    period,
    today,
    canViewProfit = true,
    selectedCustomerId = null,
    customers = [],
    analyticsMode = false,
    activeOrders = [],
    heroMetrics,
    biFinance,
    kpiBreakdowns,
    actionQueue = [],
    biFunnel = [],
    monthlyTargets,
    dailyTrend,
    summary,
    timeReconciliation,
    ownerReport,
    purchasePriceAnalytics,
    contractComparison,
    comparisonCustomers = [],
    reviewQueue = [],
    revenueByHospital = [],
    priceComparisonChart = { labels: [], sellPrices: [], buyPrices: [] },
    marketTrendAnalytics = [],
    topItems = [],
    topItemsByMetric,
    fulfillmentAnalytics,
    recentPriceLogs = [],
    expenses = [],
    volatileOptions = [],
}: PtMasAdminDashboardProps) {
    const { url, props: pageProps } = usePage();
    const { auth, errors, app, adminFlowCounts } = pageProps;
    const canAccessWarehouse = Boolean(auth.permissions?.['warehouse.access']);
    const isMarginPage =
        Boolean(analyticsMode) || url.startsWith('/admin/margin') || url.startsWith('/admin/analytics');

    const safeActiveOrders = Array.isArray(activeOrders) ? activeOrders : [];
    const safeComparisonCustomers =
        Array.isArray(comparisonCustomers) && comparisonCustomers.length > 0
            ? comparisonCustomers
            : Array.isArray(customers)
              ? customers
              : [];
    const safeReviewQueue = Array.isArray(reviewQueue) ? reviewQueue : [];
    const safeRevenueByHospital = Array.isArray(revenueByHospital) ? revenueByHospital : [];
    const safeMarketTrend = Array.isArray(marketTrendAnalytics) ? marketTrendAnalytics : [];
    const safeTopItems = Array.isArray(topItems) ? topItems : [];
    const safeRecentPriceLogs = Array.isArray(recentPriceLogs) ? recentPriceLogs : [];
    const safeExpenses = Array.isArray(expenses) ? expenses : [];
    const safeVolatileOptions = Array.isArray(volatileOptions) ? volatileOptions : [];
    const safePriceComparisonChart = {
        labels: Array.isArray(priceComparisonChart?.labels) ? priceComparisonChart.labels : [],
        sellPrices: Array.isArray(priceComparisonChart?.sellPrices) ? priceComparisonChart.sellPrices : [],
        buyPrices: Array.isArray(priceComparisonChart?.buyPrices) ? priceComparisonChart.buyPrices : [],
    };

    const comparisonCustomerId = selectedCustomerId
        ? String(selectedCustomerId)
        : contractComparison?.customer_id
          ? String(contractComparison.customer_id)
          : '';
    const defaultPeriod = app.operationalPeriod ?? period;
    const hasCustomFilter = Boolean(comparisonCustomerId) || period !== defaultPeriod;

    const applyDashboardFilters = (nextPeriod: string, nextCustomerId: string) => {
        const params: Record<string, string> = { period: nextPeriod };
        if (nextCustomerId) {
            params.customer_id = nextCustomerId;
            params.comparison_customer_id = nextCustomerId;
        }
        if (isMarginPage && marginTab !== 'overview') {
            params.tab = marginTab;
        }
        router.get(
            isMarginPage ? (url.startsWith('/admin/analytics') ? '/admin/analytics' : '/admin/margin') : '/admin/dashboard',
            params,
            { preserveScroll: true },
        );
    };

    const [poQueueTab, setPoQueueTab] = useState<'review' | 'active'>(() =>
        safeReviewQueue.length > 0 ? 'review' : 'active',
    );
    const [marginTab, setMarginTab] = useState<MarginTab>(() => resolveInitialMarginTab(url));
    const marginTabRefs = useRef<Partial<Record<MarginTab, HTMLButtonElement | null>>>({});

    const [selectedHospitalId, setSelectedHospitalId] = useState<number | null>(() => {
        const qs = url.includes('?') ? url.split('?')[1] : '';
        const rawId = Number(new URLSearchParams(qs).get('detail_customer_id'));
        return Number.isInteger(rawId) && rawId > 0 ? rawId : null;
    });
    const [hospitalDetailTab, setHospitalDetailTab] = useState<ReportDetailSection>('items');

    const selectHospital = (
        hospital: OwnerReportHospitalRow | null,
        opts?: { toggle?: boolean; scroll?: boolean },
    ) => {
        const nextId =
            hospital === null
                ? null
                : opts?.toggle && selectedHospitalId === hospital.customer_id
                  ? null
                  : hospital.customer_id;
        setSelectedHospitalId(nextId);
        if (nextId !== null) {
            setHospitalDetailTab('items');
        }
        if (typeof window !== 'undefined') {
            const nextUrl = new URL(window.location.href);
            if (nextId !== null) {
                nextUrl.searchParams.set('detail_customer_id', String(nextId));
            } else {
                nextUrl.searchParams.delete('detail_customer_id');
            }
            window.history.replaceState(window.history.state, '', nextUrl.toString());
        }
    };

    const updateMarginTab = (next: MarginTab) => {
        setMarginTab(next);
        if (typeof window !== 'undefined') {
            const nextUrl = new URL(window.location.href);
            nextUrl.searchParams.set('tab', next);
            window.history.replaceState(window.history.state, '', nextUrl.toString());
        }
    };

    const serverErrors = errors as Record<string, string | undefined>;
    useEffect(() => {
        if (isMarginPage && OPERATION_ERROR_KEYS.some((key) => Boolean(serverErrors[key]))) {
            setMarginTab('operations');
        }
    }, [isMarginPage, serverErrors]);

    const handleMarginTabKeyDown = (event: KeyboardEvent<HTMLButtonElement>, idx: number) => {
        let nextIdx: number | null = null;
        if (event.key === 'ArrowRight') {
            nextIdx = (idx + 1) % MARGIN_TABS.length;
        } else if (event.key === 'ArrowLeft') {
            nextIdx = (idx - 1 + MARGIN_TABS.length) % MARGIN_TABS.length;
        } else if (event.key === 'Home') {
            nextIdx = 0;
        } else if (event.key === 'End') {
            nextIdx = MARGIN_TABS.length - 1;
        }
        if (nextIdx !== null) {
            event.preventDefault();
            const target = MARGIN_TABS[nextIdx].id;
            updateMarginTab(target);
            marginTabRefs.current[target]?.focus();
        }
    };

    const complete =
        summary.is_cost_complete !== false && ownerReport?.business.is_cost_complete !== false;
    const periodLabel = formatPeriodMonth(period);
    const todayLabel = today ? formatCompactDate(today) : app.operationalDateShort;
    const operationalPeriodFull =
        app.operationalPeriodFull ?? app.operationalPeriodLabel ?? 'bulan berjalan';
    const selectedHospitalName = useMemo(() => {
        if (!comparisonCustomerId) {
            return 'Semua Rumah Sakit';
        }
        return (
            safeComparisonCustomers.find((c) => String(c.id) === comparisonCustomerId)?.name ??
            'Semua Rumah Sakit'
        );
    }, [comparisonCustomerId, safeComparisonCustomers]);
    const heroScopeLabel = selectedCustomerId ? selectedHospitalName : 'Semua Rumah Sakit';

    const trendPoints = Array.isArray(dailyTrend?.points) ? dailyTrend.points : [];
    const revenueSparkPoints = useMemo(
        () =>
            trendPoints.map((pt) => ({
                label: pt.label,
                date: pt.date,
                value: pt.revenue,
                meta: `${pt.nota_final_count} nota`,
            })),
        [trendPoints],
    );
    const profitSparkPoints = useMemo(
        () =>
            trendPoints.map((pt) => ({
                label: pt.label,
                date: pt.date,
                value: selectedCustomerId
                    ? (pt.gross_profit ?? 0)
                    : (pt.net_profit ?? pt.gross_profit ?? 0),
                meta: pt.source === 'snapshot' ? 'Snapshot' : 'Live',
            })),
        [trendPoints, selectedCustomerId],
    );
    const notaSparkPoints = useMemo(
        () =>
            trendPoints.map((pt) => ({
                label: pt.label,
                date: pt.date,
                value: pt.nota_final_count,
                meta: `${pt.po_incoming_count} PO masuk`,
            })),
        [trendPoints],
    );

    const filteredOrderCount = useMemo(
        () =>
            selectedCustomerId
                ? trendPoints.reduce((sum, pt) => sum + (pt.nota_final_count ?? 0), 0)
                : summary.order_count,
        [selectedCustomerId, trendPoints, summary.order_count],
    );
    const filteredReviewQueue = useMemo(() => {
        if (!comparisonCustomerId) {
            return safeReviewQueue;
        }
        const target = safeComparisonCustomers.find((c) => String(c.id) === comparisonCustomerId)?.name;
        if (!target) {
            return safeReviewQueue;
        }
        return safeReviewQueue.filter((item) => item.customer_name === target);
    }, [safeReviewQueue, comparisonCustomerId, safeComparisonCustomers]);

    const poPerluTinjauCount = adminFlowCounts?.po_masuk ?? summary.pending_intakes;
    const belanjaHariIniCount = adminFlowCounts?.belanja ?? summary.today_shopping_orders_count ?? 0;
    const notaHariIniCount = adminFlowCounts?.nota ?? 0;
    const invoiceBulanBerjalanCount = adminFlowCounts?.invoice ?? 0;
    const overdueIntakesCount = summary.overdue_intakes_count ?? 0;
    const overdueOrdersCount = summary.overdue_orders_count ?? 0;
    const hasOverdueWork = overdueIntakesCount > 0 || overdueOrdersCount > 0;

    const priorityCards = buildFlowTabs(
        todayLabel,
        app.operationalPeriod,
        operationalPeriodFull,
        undefined,
        canAccessWarehouse,
    ).map((step) => {
        const map = {
            po_masuk: { count: poPerluTinjauCount, cls: poPerluTinjauCount > 0 ? 'text-warning-text' : 'text-ink' },
            belanja: { count: belanjaHariIniCount, cls: belanjaHariIniCount > 0 ? 'text-primary' : 'text-ink' },
            timbang: { count: adminFlowCounts?.timbang ?? summary.active_fulfillment_count ?? 0, cls: 'text-ink' },
            nota: { count: notaHariIniCount, cls: notaHariIniCount > 0 ? 'text-secondary' : 'text-ink' },
            invoice: { count: invoiceBulanBerjalanCount, cls: invoiceBulanBerjalanCount > 0 ? 'text-primary-dark' : 'text-ink' },
        };
        return { ...step, count: map[step.key].count, countClass: map[step.key].cls };
    });

    const pageTitle = isMarginPage
        ? 'Analitik Margin & BI'
        : canViewProfit
          ? 'Beranda Pemilik'
          : 'Beranda Admin';
    const pageSubtitle = isMarginPage
        ? 'Rincian HPP, margin per rumah sakit, risiko harga beli, dan beban operasional'
        : canViewProfit
          ? 'Ringkasan omzet, estimasi laba, dan antrean operasional harian'
          : 'Ringkasan omzet, tagihan aktif, dan antrean operasional';

    return (
        <ErpLayout title={pageTitle}>
            <PageHeader
                title={pageTitle}
                subtitle={pageSubtitle}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="sr-only" htmlFor="dashboard-rs-filter">
                            Filter Rumah Sakit
                        </label>
                        <select
                            id="dashboard-rs-filter"
                            value={comparisonCustomerId}
                            onChange={(e) => applyDashboardFilters(period, e.target.value)}
                            className={`${FORM_INPUT_CLASS} h-10 w-full max-w-full rounded-[10px] border-line bg-white text-xs font-medium sm:w-auto sm:min-w-[190px]`}
                        >
                            <option value="">Semua Rumah Sakit</option>
                            {safeComparisonCustomers.map((c) => (
                                <option key={c.id} value={String(c.id)}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                        <MonthInput
                            key={`${isMarginPage ? 'margin' : 'dash'}-${period}`}
                            id={isMarginPage ? 'report-period' : 'header-report-period'}
                            name="period"
                            defaultValue={period}
                            fallbackYear={period.slice(0, 4)}
                            required={isMarginPage}
                            contextLabel="Bulan laporan"
                            aria-label="Pilih bulan laporan"
                            onChange={(nextPeriod) => {
                                if (nextPeriod) {
                                    applyDashboardFilters(nextPeriod, comparisonCustomerId);
                                }
                            }}
                            className="[&>span:first-child]:w-36 [&>span:nth-child(2)]:w-28"
                        />
                        {isMarginPage ? (
                            <Button
                                href={`/admin/dashboard?period=${encodeURIComponent(period)}${comparisonCustomerId ? `&customer_id=${comparisonCustomerId}` : ''}`}
                                routeName="admin.dashboard"
                                variant="outline"
                                size="sm"
                                className="h-10 rounded-full px-4"
                            >
                                <Icon name="arrow-left" className="h-4 w-4" />
                                <span>Beranda</span>
                            </Button>
                        ) : (
                            <Button
                                href="/order-intakes?create=1"
                                routeName="order-intakes.index"
                                variant="primary"
                                size="sm"
                                className="h-10 rounded-full bg-pine-dark px-5 text-white hover:bg-pine-mid"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                <span>Masukkan Pesanan</span>
                            </Button>
                        )}
                    </div>
                }
            />

            {/* Active Filter Chips + 1-Click Reset (Vortex unified filter strip) */}
            {hasCustomFilter && (
                <div className="mb-4 flex flex-wrap items-center gap-2 text-xs">
                    <span className="font-medium text-muted">Filter aktif:</span>
                    {comparisonCustomerId && (
                        <button
                            type="button"
                            onClick={() => applyDashboardFilters(period, '')}
                            className="inline-flex min-h-8 items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1 font-medium text-ink transition-colors hover:bg-surface-low"
                        >
                            <span>{selectedHospitalName}</span>
                            <Icon name="close" className="h-3.5 w-3.5 text-muted" />
                        </button>
                    )}
                    {period !== defaultPeriod && (
                        <button
                            type="button"
                            onClick={() => applyDashboardFilters(defaultPeriod, comparisonCustomerId)}
                            className="inline-flex min-h-8 items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1 font-medium text-ink transition-colors hover:bg-surface-low"
                        >
                            <span>{periodLabel}</span>
                            <Icon name="close" className="h-3.5 w-3.5 text-muted" />
                        </button>
                    )}
                    <button
                        type="button"
                        onClick={() => applyDashboardFilters(defaultPeriod, '')}
                        className="inline-flex min-h-8 items-center gap-1 px-2 font-semibold text-primary hover:underline"
                    >
                        Reset Filter
                    </button>
                </div>
            )}

            <div className="mb-4">
                <ErrorSummary errors={errors} />
            </div>

            {!isMarginPage && (
                <ActionQueueCard
                    items={actionQueue}
                    subtitle="Urutan teratas berdasarkan tingkat urgensi operasional — apa, milik siapa, umur, dan aksi langsung."
                />
            )}

            {!isMarginPage && (
                <>
                    {/* Active PO Queue */}
                    <section
                        aria-labelledby="review-queue-heading"
                        className="bento-card mb-6 min-w-0 p-4 sm:p-5"
                    >
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div className="flex min-w-0 flex-wrap items-center gap-2.5">
                                <h2 id="review-queue-heading" className="text-base font-semibold text-ink">
                                    Daftar PO &amp; Pekerjaan Aktif
                                </h2>
                                <div
                                    role="group"
                                    aria-label="Pilih tampilan daftar PO"
                                    className="inline-flex max-w-full flex-wrap rounded-full border border-line bg-white p-1 text-xs"
                                >
                                    <button
                                        type="button"
                                        aria-pressed={poQueueTab === 'review'}
                                        onClick={() => setPoQueueTab('review')}
                                        className={`min-h-8 rounded-full px-3.5 py-1 font-semibold transition-colors ${
                                            poQueueTab === 'review'
                                                ? 'bg-pine-dark text-white'
                                                : 'text-muted hover:text-ink'
                                        }`}
                                    >
                                        {`PO Perlu Ditinjau (${comparisonCustomerId ? filteredReviewQueue.length : poPerluTinjauCount})`}
                                    </button>
                                    <button
                                        type="button"
                                        aria-pressed={poQueueTab === 'active'}
                                        onClick={() => setPoQueueTab('active')}
                                        className={`min-h-8 rounded-full px-3.5 py-1 font-semibold transition-colors ${
                                            poQueueTab === 'active'
                                                ? 'bg-pine-dark text-white'
                                                : 'text-muted hover:text-ink'
                                        }`}
                                    >
                                        {canAccessWarehouse
                                            ? `Belanja, Packing & Nota (${safeActiveOrders.length})`
                                            : `Pesanan & Nota Aktif (${safeActiveOrders.length})`}
                                    </button>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <AppLink
                                    href="/order-intakes?status=needs_review"
                                    routeName="order-intakes.index"
                                    className="inline-flex min-h-9 items-center rounded-full border border-line bg-white px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface-low"
                                >
                                    Semua Pesanan (PO) Masuk
                                </AppLink>
                                <AppLink
                                    href={canAccessWarehouse ? '/shopping-list' : '/supply-orders?tab=nota'}
                                    routeName={canAccessWarehouse ? 'shopping-list.index' : 'supply-orders.index'}
                                    className="inline-flex min-h-9 items-center rounded-full border border-line bg-white px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface-low"
                                >
                                    {canAccessWarehouse ? 'Buka Belanja & Packing' : 'Buka Nota Harian'}
                                </AppLink>
                            </div>
                        </div>

                        {poQueueTab === 'review' ? (
                            <div className="overflow-hidden rounded-xl border border-line bg-white">
                                {filteredReviewQueue.length < poPerluTinjauCount && (
                                    <p className="border-b border-line bg-surface-low/60 px-4 py-2 text-xs text-muted">
                                        {comparisonCustomerId
                                            ? `Menampilkan ${filteredReviewQueue.length} PO ${selectedHospitalName} dari ${safeReviewQueue.length} antrean prioritas (${poPerluTinjauCount} total seluruh RS).`
                                            : `Menampilkan ${filteredReviewQueue.length} prioritas teratas dari ${poPerluTinjauCount} PO menunggu tinjau.`}
                                    </p>
                                )}
                                {filteredReviewQueue.length === 0 ? (
                                    <p className="px-4 py-8 text-center text-xs text-muted">
                                        Tidak ada PO yang menunggu ditinjau saat ini.
                                    </p>
                                ) : (
                                    <div
                                        role="region"
                                        aria-labelledby="review-queue-heading"
                                        tabIndex={0}
                                        className="overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                    >
                                        <table className="w-full min-w-[660px] text-left text-xs">
                                            <thead className="border-b border-line bg-surface-low/70 text-muted">
                                                <tr>
                                                    <th scope="col" className="px-4 py-3 font-medium">Rumah Sakit</th>
                                                    <th scope="col" className="px-4 py-3 font-medium">Nomor PO</th>
                                                    <th scope="col" className="px-4 py-3 font-medium">Peruntukan</th>
                                                    <th scope="col" className="px-4 py-3 font-medium">Jadwal Kirim</th>
                                                    <th scope="col" className="px-4 py-3 text-right font-medium">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-line">
                                                {filteredReviewQueue.map((item, index) => {
                                                    const date = item.delivery_date;
                                                    const isOverdue = Boolean(date && today && date < today);
                                                    const isToday = Boolean(date && today && date === today);

                                                    return (
                                                        <tr key={item.id} className="hover:bg-surface-low/50">
                                                            <td className="px-4 py-3 text-sm font-semibold text-ink">
                                                                {item.customer_name}
                                                            </td>
                                                            <td className="px-4 py-3 text-ink">
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <span className="font-medium tabular-nums">{item.po_number}</span>
                                                                    {item.is_new && <Badge variant="info">Baru Hari Ini</Badge>}
                                                                </div>
                                                                {item.external_po_number &&
                                                                    item.external_po_number !== item.po_number && (
                                                                        <p className="text-xs text-muted">{`Ref: ${item.external_po_number}`}</p>
                                                                    )}
                                                            </td>
                                                            <td className="px-4 py-3 text-muted">
                                                                {item.nota_category || 'Umum'}
                                                            </td>
                                                            <td className="whitespace-nowrap px-4 py-3 tabular-nums">
                                                                {date ? (
                                                                    <span className="inline-flex items-center gap-2">
                                                                        {formatCompactDate(date)}
                                                                        {isOverdue && (
                                                                            <Badge variant="danger">Terlewat</Badge>
                                                                        )}
                                                                        {isToday && (
                                                                            <Badge variant="warning">Hari Ini</Badge>
                                                                        )}
                                                                    </span>
                                                                ) : (
                                                                    <span className="text-muted">Belum dijadwalkan</span>
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-3 text-right">
                                                                <AppLink
                                                                    href={item.review_url}
                                                                    routeName="order-intakes.review"
                                                                    className={`inline-flex min-h-8 items-center rounded-full border px-4 font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 ${
                                                                        index === 0
                                                                            ? 'border-primary bg-primary text-white hover:bg-primary-dark'
                                                                            : 'border-outline bg-white text-ink hover:bg-surface-low'
                                                                    }`}
                                                                >
                                                                    Tinjau PO
                                                                </AppLink>
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        ) : (
                            <div className="overflow-hidden rounded-xl border border-line bg-white">
                                {safeActiveOrders.length === 0 ? (
                                    <p className="px-4 py-8 text-center text-xs text-muted">
                                        Belum ada pesanan aktif atau nota selesai hari ini.
                                    </p>
                                ) : (
                                    <div
                                        role="region"
                                        aria-label="Pesanan aktif dan nota hari ini"
                                        tabIndex={0}
                                        className="overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                    >
                                        <table className="w-full min-w-[680px] text-left text-xs">
                                            <thead className="border-b border-line bg-surface-low/70 text-muted">
                                                <tr>
                                                    <th scope="col" className="px-4 py-3 font-medium">Rumah Sakit</th>
                                                    <th scope="col" className="px-4 py-3 font-medium">PO / Nota</th>
                                                    <th scope="col" className="px-4 py-3 font-medium">Peruntukan</th>
                                                    <th scope="col" className="px-4 py-3 font-medium">Jadwal Kirim</th>
                                                    <th scope="col" className="px-4 py-3 font-medium">Status</th>
                                                    <th scope="col" className="px-4 py-3 text-right font-medium">Tagihan</th>
                                                    <th scope="col" className="px-4 py-3 text-right font-medium">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-line">
                                                {safeActiveOrders.map((o) => {
                                                    const isDone = o.status === 'delivered';
                                                    return (
                                                        <tr key={o.id} className="hover:bg-surface-low/50">
                                                            <td className="px-4 py-3 text-sm font-semibold text-ink">
                                                                {o.customer_name}
                                                            </td>
                                                            <td className="px-4 py-3 text-ink tabular-nums">
                                                                {o.external_po_number || o.order_number}
                                                                {o.nota_number && (
                                                                    <p className="text-xs text-muted">{o.nota_number}</p>
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-3 text-muted">{o.nota_category || 'Umum'}</td>
                                                            <td className="whitespace-nowrap px-4 py-3 tabular-nums">
                                                                {formatCompactDate(o.delivery_date)}
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <Badge
                                                                    variant={
                                                                        isDone
                                                                            ? 'success'
                                                                            : o.status === 'preparing'
                                                                              ? 'info'
                                                                              : 'warning'
                                                                    }
                                                                >
                                                                    {isDone
                                                                        ? 'Nota Final'
                                                                        : o.status === 'preparing'
                                                                          ? 'Draf Packing'
                                                                          : 'Siap Belanja'}
                                                                </Badge>
                                                            </td>
                                                            <td className="whitespace-nowrap px-4 py-3 text-right font-semibold text-ink tabular-nums">
                                                                {formatRupiah(o.total_sell_amount)}
                                                            </td>
                                                            <td className="px-4 py-3 text-right">
                                                                {isDone || !canAccessWarehouse ? (
                                                                    <AppLink
                                                                        href={o.nota_url}
                                                                        routeName="supply-orders.show"
                                                                        className="inline-flex min-h-8 items-center rounded-full border border-outline bg-white px-3.5 font-semibold text-ink hover:bg-surface-low"
                                                                    >
                                                                        {isDone ? 'Lihat Nota' : 'Lihat Pesanan'}
                                                                    </AppLink>
                                                                ) : (
                                                                    <AppLink
                                                                        href={o.shopping_url ?? '/shopping-list'}
                                                                        routeName="shopping-list.index"
                                                                        className="inline-flex min-h-8 items-center rounded-full bg-primary px-3.5 font-semibold text-white hover:bg-primary-dark"
                                                                    >
                                                                        Belanja &amp; Packing
                                                                    </AppLink>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        )}
                    </section>
                </>
            )}

            {!isMarginPage && (
                <>
                    {/* Single-row 4-stage operational flow strip */}
                    <nav aria-label="Tahap operasional hari ini" className="mb-5">
                        <ol
                            className={`grid grid-cols-2 gap-3 ${
                                priorityCards.length <= 3 ? 'lg:grid-cols-3' : 'lg:grid-cols-4'
                            }`}
                        >
                            {priorityCards.map((card) => (
                                <li key={card.key} className="flex min-w-0">
                                    <AppLink
                                        href={card.href}
                                        routeName={card.routeName}
                                        title={card.scopeTitle}
                                        data-dashboard-flow-card={card.key}
                                        className="group flex h-full w-full min-w-0 items-center justify-between gap-3 rounded-2xl border border-lime-soft/70 bg-lime-tint px-4 py-4 shadow-card transition-colors hover:bg-[#E2F5C6] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                                    >
                                        <div className="min-w-0">
                                            <span className="block truncate text-xs font-medium text-muted">
                                                {card.label}
                                            </span>
                                            <span
                                                data-flow-count={card.key}
                                                className="mt-1.5 block text-2xl font-bold leading-none text-pine-dark tabular-nums"
                                            >
                                                {card.count}
                                            </span>
                                        </div>
                                        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine-dark text-lime-soft transition-transform group-hover:translate-x-0.5">
                                            <Icon name="arrow-right" className="h-4 w-4" />
                                        </span>
                                    </AppLink>
                                </li>
                            ))}
                        </ol>
                    </nav>
                </>
            )}

            {/* 4-KPI Executive Strip (always visible above fold on both routes) */}
            <ExecutiveKpiStrip
                period={period}
                periodLabel={periodLabel}
                scopeLabel={heroScopeLabel}
                selectedCustomerId={selectedCustomerId}
                canViewProfit={canViewProfit}
                heroMetrics={heroMetrics}
                biFinance={biFinance}
                kpiBreakdowns={kpiBreakdowns}
                summary={summary}
                filteredOrderCount={filteredOrderCount}
                poPerluTinjauCount={poPerluTinjauCount}
                complete={complete}
            />

            {!isMarginPage ? (
                <>
                    {/* Daily Sparklines (compact trend context) */}
                    <section
                        aria-label={`Tren harian ${periodLabel}`}
                        className="mb-5 grid gap-4 lg:grid-cols-2"
                    >
                        <article className="min-w-0 rounded-2xl border border-lime-soft/70 bg-lime-tint p-4 shadow-card sm:p-5">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <h2 className="text-sm font-semibold text-ink">
                                    {`Tren Omzet Harian · ${periodLabel}`}
                                </h2>
                                <span className="inline-flex shrink-0 items-center rounded-full bg-pine-dark px-2.5 py-0.5 text-xs font-semibold text-lime-soft">
                                    Omzet
                                </span>
                            </div>
                            <div className="rounded-2xl border border-lime-soft/50 bg-white p-3">
                                <MiniSparkline
                                    points={revenueSparkPoints}
                                    color="#3D7A68"
                                    ariaLabel={`Grafik tren omzet harian ${periodLabel} — ${heroScopeLabel}`}
                                    formatValue={(v) => formatRupiah(v)}
                                    formatYAxis={(v) => formatCompactRp(v)}
                                    xAxisLabel="Tgl"
                                />
                            </div>
                        </article>

                        <article className="min-w-0 rounded-2xl border border-lime-soft/70 bg-lime-tint p-4 shadow-card sm:p-5">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <h2 className="text-sm font-semibold text-ink">
                                    {canViewProfit
                                        ? `Tren Laba Harian · ${periodLabel}`
                                        : `Tren Nota Selesai · ${periodLabel}`}
                                </h2>
                                <span className={`inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                    canViewProfit && !complete
                                        ? 'bg-warning-bg text-warning-text'
                                        : 'bg-pine-dark text-lime-soft'
                                }`}>
                                    {canViewProfit ? (complete ? 'Laba' : 'Belum lengkap') : 'Nota'}
                                </span>
                            </div>
                            <div className="rounded-2xl border border-lime-soft/50 bg-white p-3">
                                {canViewProfit ? (
                                    <MiniSparkline
                                        points={profitSparkPoints}
                                        color={
                                            heroMetrics?.profit !== null &&
                                            heroMetrics?.profit !== undefined &&
                                            heroMetrics.profit < 0
                                                ? '#BA1A1A'
                                                : '#0C291B'
                                        }
                                        ariaLabel={`Grafik tren laba harian ${periodLabel} — ${heroScopeLabel}`}
                                        formatValue={(v) => formatRupiah(v)}
                                        formatYAxis={(v) => formatCompactRp(v)}
                                        xAxisLabel="Tgl"
                                    />
                                ) : (
                                    <MiniSparkline
                                        points={notaSparkPoints}
                                        color="#3D7A68"
                                        ariaLabel={`Grafik jumlah nota harian ${periodLabel} — ${heroScopeLabel}`}
                                        formatValue={(v) => `${v} nota`}
                                        formatYAxis={(v) => String(Math.round(v))}
                                        xAxisLabel="Tgl"
                                        emptyText={
                                            selectedCustomerId
                                                ? `Belum ada nota selesai ${heroScopeLabel} pada periode ini`
                                                : 'Belum ada nota selesai pada periode ini'
                                        }
                                    />
                                )}
                            </div>
                        </article>
                    </section>

                    {hasOverdueWork && (
                        <Alert
                            role="status"
                            className="mb-5 rounded-card border-danger-border bg-white text-danger-text shadow-card"
                        >
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <AlertTitle>Ada pekerjaan melewati jadwal kirim</AlertTitle>
                                    <AlertDescription>
                                        <p>
                                            {overdueIntakesCount > 0 && `${overdueIntakesCount} PO masuk melewati jadwal kirim`}
                                            {overdueIntakesCount > 0 && overdueOrdersCount > 0 ? ' · ' : ''}
                                            {overdueOrdersCount > 0 &&
                                                `${overdueOrdersCount} pesanan terjadwal sebelumnya belum terkirim`}
                                        </p>
                                    </AlertDescription>
                                </div>
                                <div className="flex flex-wrap items-center gap-2 sm:shrink-0">
                                    {overdueIntakesCount > 0 && (
                                        <AppLink
                                            href="/order-intakes?status=needs_review&overdue=1"
                                            routeName="order-intakes.index"
                                            className="inline-flex min-h-9 items-center rounded-full border border-danger-border bg-white px-4 py-1.5 text-xs font-semibold text-danger-text transition-colors hover:bg-danger-bg"
                                        >
                                            Buka PO Terlambat
                                        </AppLink>
                                    )}
                                    {canAccessWarehouse && overdueOrdersCount > 0 && (
                                        <AppLink
                                            href="/shopping-list?overdue=1"
                                            routeName="shopping-list.index"
                                            className="inline-flex min-h-9 items-center rounded-full border border-danger-border bg-white px-4 py-1.5 text-xs font-semibold text-danger-text transition-colors hover:bg-danger-bg"
                                        >
                                            Lihat Belanja Terlambat
                                        </AppLink>
                                    )}
                                </div>
                            </div>
                        </Alert>
                    )}


                    {/* BI Insight Strip: Aging Piutang & DSO + Funnel PO + Read-only Targets */}
                    <BiInsightPanels
                        period={period}
                        periodLabel={periodLabel}
                        selectedCustomerId={selectedCustomerId}
                        canViewProfit={canViewProfit}
                        heroMetrics={heroMetrics}
                        biFinance={biFinance}
                        biFunnel={biFunnel}
                        monthlyTargets={monthlyTargets}
                        allowTargetEdit={false}
                    />

                    {/* Super Admin: Unified RS Performance & Margin Analytics CTA */}
                    {canViewProfit && (
                        <>
                            <HospitalPerformanceSection
                                period={period}
                                periodLabel={periodLabel}
                                ownerReport={ownerReport}
                                revenueByHospital={safeRevenueByHospital}
                                selectedHospitalId={selectedHospitalId}
                                hospitalDetailTab={hospitalDetailTab}
                                onSelectHospital={selectHospital}
                                onChangeDetailTab={setHospitalDetailTab}
                                showChart={false}
                            />

                            <section className="flex flex-col items-start justify-between gap-4 rounded-2xl border border-lime-soft/70 bg-lime-tint p-5 shadow-card sm:flex-row sm:items-center">
                                <div className="min-w-0">
                                    <h2 className="text-sm font-semibold text-ink">
                                        Analitik Margin, Rekonsiliasi &amp; Biaya Lain
                                    </h2>
                                    <p className="mt-0.5 text-xs text-muted">
                                        {`Buka ruang analitik lengkap untuk grafik harga beli vs kontrak, laporan akuntansi, dan log biaya operasional periode ${periodLabel}.`}
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2 sm:shrink-0">
                                    <Button
                                        href={`/admin/margin?period=${encodeURIComponent(period)}${comparisonCustomerId ? `&customer_id=${comparisonCustomerId}` : ''}`}
                                        routeName="admin.margin.index"
                                        variant="primary"
                                        size="sm"
                                        className="min-h-[44px] rounded-full bg-pine-dark px-5 text-white hover:bg-pine-mid"
                                    >
                                        <span>Buka Analitik Margin &amp; Biaya Lain</span>
                                        <Icon name="arrow-right" className="h-3.5 w-3.5" />
                                    </Button>
                                </div>
                            </section>
                        </>
                    )}
                </>
            ) : (
                /* /admin/margin — Dedicated 3-Tab BI & Accounting Workspace (zero <details> walls) */
                <>
                    {!complete && (
                        <Alert role="status" variant="warning" className="mb-5">
                            <AlertTitle>Komponen biaya belum lengkap</AlertTitle>
                            <AlertDescription>
                                {`Terdapat ${summary.incomplete_lines_count ?? 0} baris pengiriman (${formatRupiah(summary.incomplete_revenue ?? 0)}) pada ${periodLabel} tanpa harga beli lengkap. Estimasi HPP, laba, dan margin ditahan agar angka tetap akurat.`}
                            </AlertDescription>
                        </Alert>
                    )}

                    <div className="mb-5 border-b border-line">
                        <div
                            role="tablist"
                            aria-label="Bagian analitik margin dan laporan"
                            className="flex flex-nowrap gap-1 overflow-x-auto [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                        >
                            {MARGIN_TABS.map((tab, idx) => {
                                const selected = marginTab === tab.id;
                                return (
                                    <button
                                        key={tab.id}
                                        ref={(el) => {
                                            marginTabRefs.current[tab.id] = el;
                                        }}
                                        id={`margin-tab-${tab.id}`}
                                        role="tab"
                                        type="button"
                                        aria-selected={selected}
                                        aria-controls={`margin-panel-${tab.id}`}
                                        tabIndex={selected ? 0 : -1}
                                        onClick={() => updateMarginTab(tab.id)}
                                        onKeyDown={(event) => handleMarginTabKeyDown(event, idx)}
                                        className="relative shrink-0 whitespace-nowrap px-4 py-3 text-sm font-semibold text-muted transition-colors duration-150 hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-secondary/50 aria-selected:text-primary after:absolute after:inset-x-0 after:bottom-0 after:border-b-2 after:border-transparent aria-selected:after:border-primary"
                                    >
                                        {tab.label}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    <div id="margin-panel-overview" role="tabpanel" aria-labelledby="margin-tab-overview" hidden={marginTab !== 'overview'}>
                        {marginTab === 'overview' && (
                            <div className="space-y-6">
                                <BiInsightPanels
                                    period={period}
                                    periodLabel={periodLabel}
                                    selectedCustomerId={selectedCustomerId}
                                    canViewProfit={canViewProfit}
                                    heroMetrics={heroMetrics}
                                    biFinance={biFinance}
                                    biFunnel={biFunnel}
                                    monthlyTargets={monthlyTargets}
                                    allowTargetEdit
                                />
                                <HospitalPerformanceSection
                                    period={period}
                                    periodLabel={periodLabel}
                                    ownerReport={ownerReport}
                                    revenueByHospital={safeRevenueByHospital}
                                    selectedHospitalId={selectedHospitalId}
                                    hospitalDetailTab={hospitalDetailTab}
                                    onSelectHospital={selectHospital}
                                    onChangeDetailTab={setHospitalDetailTab}
                                    showChart
                                />
                                <DashboardChartsSection
                                    period={period}
                                    marketTrendAnalytics={safeMarketTrend}
                                    priceComparisonChart={safePriceComparisonChart}
                                    ownerReport={ownerReport}
                                    topItems={safeTopItems}
                                    topItemsByMetric={topItemsByMetric}
                                    fulfillmentAnalytics={fulfillmentAnalytics}
                                    onOpenRiskTab={() => updateMarginTab('operations')}
                                />
                            </div>
                        )}
                    </div>

                    <div id="margin-panel-reports" role="tabpanel" aria-labelledby="margin-tab-reports" hidden={marginTab !== 'reports'}>
                        {marginTab === 'reports' && ownerReport && timeReconciliation && (
                            <OwnerFinancialReportPanel
                                period={period}
                                report={ownerReport}
                                reconciliation={timeReconciliation}
                                selectedCustomerName={selectedCustomerId ? selectedHospitalName : null}
                            />
                        )}
                    </div>

                    <div id="margin-panel-operations" role="tabpanel" aria-labelledby="margin-tab-operations" hidden={marginTab !== 'operations'}>
                        {marginTab === 'operations' && (
                            <div className="space-y-6">
                                {purchasePriceAnalytics && (
                                    <PurchasePriceRiskPanel analytics={purchasePriceAnalytics} />
                                )}
                                <OperationsExpenseSection
                                    period={period}
                                    today={today}
                                    volatileOptions={safeVolatileOptions}
                                    recentPriceLogs={safeRecentPriceLogs}
                                    expenses={safeExpenses}
                                    serverErrors={serverErrors}
                                />
                            </div>
                        )}
                    </div>

                    <p className="mt-5 text-xs font-medium text-muted">{TAX_STATUS_NOTICE}</p>
                </>
            )}
        </ErpLayout>
    );
}
