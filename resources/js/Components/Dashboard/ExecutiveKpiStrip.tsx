import { type CSSProperties, useMemo, useState } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import { formatDecimal, formatPercent, formatPeriodMonth, formatRupiah } from '@/lib/units';
import type {
    BiFinancePayload,
    DashboardHeroMetrics,
    DashboardSummary,
    KpiBreakdownItem,
    KpiBreakdownsMap,
} from './types';

interface ExecutiveKpiStripProps {
    period: string;
    periodLabel: string;
    scopeLabel: string;
    selectedCustomerId: number | null;
    canViewProfit: boolean;
    heroMetrics?: DashboardHeroMetrics;
    biFinance?: BiFinancePayload | null;
    kpiBreakdowns?: KpiBreakdownsMap | null;
    summary: DashboardSummary;
    filteredOrderCount: number;
    poPerluTinjauCount: number;
    complete: boolean;
}

type BreakdownKey = 'revenue' | 'profit' | 'receivables' | 'cash_in';

function formatDeltaLabel(
    current: number | null | undefined,
    previous: number | null | undefined,
    prevLabel: string,
): { text: string; tone: string } | null {
    if (
        current === null ||
        current === undefined ||
        previous === null ||
        previous === undefined ||
        previous === 0
    ) {
        return null;
    }
    const pct = ((current - previous) / Math.abs(previous)) * 100;
    const rounded = Math.round(pct * 10) / 10;
    const prefix = rounded > 0 ? '+' : '';
    const tone =
        rounded > 0 ? 'text-mas-green-dark' : rounded < 0 ? 'text-danger-text' : 'text-muted';
    return { text: `${prefix}${formatDecimal(rounded, 1)}% vs ${prevLabel}`, tone };
}

function progressStyle(color: string): CSSProperties {
    return {
        '--progress-bar-fill': color,
        '--progress-bar-track': '#ECEEF1',
    } as CSSProperties;
}

export default function ExecutiveKpiStrip({
    period,
    periodLabel,
    scopeLabel,
    selectedCustomerId,
    canViewProfit,
    heroMetrics,
    biFinance,
    kpiBreakdowns,
    summary,
    filteredOrderCount,
    poPerluTinjauCount,
    complete,
}: ExecutiveKpiStripProps) {
    const customerQuery = selectedCustomerId ? `&customer_id=${selectedCustomerId}` : '';
    const revenue = heroMetrics?.revenue ?? summary.total_revenue;
    const ordersCount = heroMetrics?.orders_count ?? filteredOrderCount;
    const receivablesTotal =
        heroMetrics?.receivables_total ?? summary.period_end_receivables_total ?? 0;
    const receivablesCount =
        heroMetrics?.receivables_count ?? summary.period_end_receivables_count ?? 0;
    const cashInTotal = heroMetrics?.cash_in_total ?? summary.cash_in_total ?? 0;
    const cashInCount = heroMetrics?.cash_in_count ?? summary.cash_in_count ?? 0;
    const pendingIntakesCount = heroMetrics?.pending_intakes_count ?? poPerluTinjauCount;
    const unbilledNotasCount = heroMetrics?.unbilled_notas_count ?? summary.unbilled_notas;

    const isComplete =
        heroMetrics?.is_cost_complete !== undefined ? heroMetrics.is_cost_complete : complete;
    const scopedCogs =
        heroMetrics?.cogs !== undefined ? heroMetrics.cogs : (summary.total_cogs ?? null);

    const operatingProfit =
        summary.operating_profit === undefined ? summary.net_profit : summary.operating_profit;
    const heroProfit: number | null =
        heroMetrics?.profit !== undefined
            ? heroMetrics.profit
            : (summary.gross_profit ?? operatingProfit ?? null);
    const displayedMarginPct =
        heroMetrics?.margin_pct !== undefined
            ? heroMetrics.margin_pct
            : biFinance?.margin_percent !== undefined
              ? biFinance.margin_percent
              : heroProfit !== null && revenue > 0
                ? (heroProfit / revenue) * 100
                : null;

    const prevPeriodLabel = biFinance?.previous_period
        ? formatPeriodMonth(biFinance.previous_period)
        : '';
    const revDelta = prevPeriodLabel
        ? formatDeltaLabel(revenue, biFinance?.previous?.revenue, prevPeriodLabel)
        : null;
    const profitDelta =
        canViewProfit && isComplete && prevPeriodLabel
            ? formatDeltaLabel(heroProfit, biFinance?.previous?.profit, prevPeriodLabel)
            : null;
    const cashDelta = prevPeriodLabel
        ? formatDeltaLabel(cashInTotal, biFinance?.previous?.cash_in_total, prevPeriodLabel)
        : null;
    const recvDelta = prevPeriodLabel
        ? formatDeltaLabel(receivablesTotal, biFinance?.previous?.receivables_total, prevPeriodLabel)
        : null;

    const invoiceHref = `/monthly-invoices?billing_period=${encodeURIComponent(period)}${customerQuery}`;
    const unpaidHref = `/monthly-invoices?status=unpaid&billing_period=${encodeURIComponent(period)}${
        selectedCustomerId ? `&customer_id=${selectedCustomerId}&filter_customer=1` : ''
    }`;
    const notaHref = `/supply-orders?status=delivered&period=${encodeURIComponent(period)}${customerQuery}`;

    const breakdownTabs = useMemo(() => {
        if (!kpiBreakdowns) {
            return [] as Array<{ key: BreakdownKey; label: string; items: KpiBreakdownItem[]; color: string }>;
        }
        const list: Array<{ key: BreakdownKey; label: string; items: KpiBreakdownItem[]; color: string }> = [];
        if (Array.isArray(kpiBreakdowns.revenue)) {
            list.push({ key: 'revenue', label: 'Omzet', items: kpiBreakdowns.revenue, color: '#93000B' });
        }
        if (canViewProfit && Array.isArray(kpiBreakdowns.profit)) {
            list.push({ key: 'profit', label: 'Laba Kotor', items: kpiBreakdowns.profit, color: '#15803D' });
        }
        if (Array.isArray(kpiBreakdowns.receivables)) {
            list.push({ key: 'receivables', label: 'Piutang', items: kpiBreakdowns.receivables, color: '#B45309' });
        }
        if (Array.isArray(kpiBreakdowns.cash_in)) {
            list.push({ key: 'cash_in', label: 'Kas Masuk', items: kpiBreakdowns.cash_in, color: '#14532D' });
        }
        return list;
    }, [kpiBreakdowns, canViewProfit]);

    const hasAnyBreakdown = breakdownTabs.some((t) => t.items.length > 0);
    const [activeBreakdown, setActiveBreakdown] = useState<BreakdownKey>('revenue');
    const selectedTab =
        breakdownTabs.find((t) => t.key === activeBreakdown) ?? breakdownTabs[0] ?? null;

    const breakdownDisclosure =
        hasAnyBreakdown && selectedTab ? (
            <details className="bento-card mt-3.5 overflow-hidden">
                <summary className="flex cursor-pointer list-none items-center justify-between gap-2 px-4 py-3 text-xs font-semibold text-ink transition-colors hover:bg-surface-low/60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-secondary/50 [&::-webkit-details-marker]:hidden">
                    <span className="inline-flex items-center gap-2">
                        <Icon name="bar" className="h-3.5 w-3.5 text-muted" />
                        <span>{`Rincian Penyusun KPI · ${periodLabel}`}</span>
                    </span>
                    <Icon name="chevron" className="h-4 w-4 text-muted" />
                </summary>
                <div className="border-t border-line px-4 py-3.5">
                    <div
                        role="group"
                        aria-label="Pilih kategori rincian KPI"
                        className="mb-3 inline-flex max-w-full flex-wrap rounded-full border border-line bg-surface-low p-0.5 text-xs"
                    >
                        {breakdownTabs.map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                aria-pressed={selectedTab.key === tab.key}
                                onClick={() => setActiveBreakdown(tab.key)}
                                className={`min-h-8 rounded-full px-3 py-1 font-semibold transition-colors ${
                                    selectedTab.key === tab.key
                                        ? 'bg-white text-ink shadow-xs'
                                        : 'text-muted hover:text-ink'
                                }`}
                            >
                                {`${tab.label} (${tab.items.length})`}
                            </button>
                        ))}
                    </div>

                    {selectedTab.items.length === 0 ? (
                        <p className="py-4 text-center text-xs text-muted">
                            Tidak ada data penyusun pada kategori ini untuk periode terpilih.
                        </p>
                    ) : (
                        <ul className="divide-y divide-line">
                            {selectedTab.items.map((item) => {
                                const share = item.share_pct != null ? Math.min(Math.max(item.share_pct, 0), 100) : 0;
                                return (
                                    <li key={`${selectedTab.key}-${item.id}`} className="py-2.5 first:pt-0 last:pb-0">
                                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <div className="min-w-0 flex-1">
                                                <AppLink
                                                    href={item.href}
                                                    routeName={item.route_name}
                                                    className="font-semibold text-ink hover:text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                                >
                                                    {item.label}
                                                </AppLink>
                                                <p className="text-xs text-muted">
                                                    {item.note ? `${item.sublabel} · ${item.note}` : item.sublabel}
                                                </p>
                                            </div>
                                            <div className="shrink-0 text-right tabular-nums">
                                                <p className={`font-semibold ${item.is_overdue ? 'text-danger-text' : 'text-ink'}`}>
                                                    {item.value === null ? 'Belum lengkap' : formatRupiah(item.value)}
                                                </p>
                                                {item.share_pct != null && (
                                                    <p className="text-xs text-muted">{`${formatDecimal(item.share_pct, 1)}%`}</p>
                                                )}
                                            </div>
                                        </div>
                                        {item.share_pct != null && (
                                            <progress
                                                className="mas-progress mt-1.5 h-1.5 w-full"
                                                max={100}
                                                value={share}
                                                aria-label={`Kontribusi ${item.label}`}
                                                style={progressStyle(item.is_overdue ? '#93000B' : selectedTab.color)}
                                            />
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            </details>
        ) : null;

    if (!canViewProfit) {
        return (
            <div className="mb-5">
                <section
                    aria-label={`Indikator utama operasional ${periodLabel}`}
                    className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4"
                >
                    <AppLink
                        href={notaHref}
                        routeName="supply-orders.index"
                        className="bento-card bento-interactive group flex min-w-0 flex-col justify-between p-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-xs font-semibold uppercase tracking-wider text-muted">
                                {`Omzet · ${periodLabel}`}
                            </span>
                            <Icon
                                name="arrow-right"
                                className="h-3.5 w-3.5 shrink-0 text-muted/70 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:text-primary"
                            />
                        </div>
                        <p className="mt-2 break-words text-2xl font-bold tracking-tight text-primary tabular-nums">
                            {formatRupiah(revenue)}
                        </p>
                        <div className="mt-1.5 space-y-0.5 text-xs text-muted tabular-nums">
                            <p>{`${ordersCount} nota selesai · ${scopeLabel}`}</p>
                            {revDelta && <p className={`font-medium ${revDelta.tone}`}>{revDelta.text}</p>}
                        </div>
                    </AppLink>

                    <AppLink
                        href={unpaidHref}
                        routeName="monthly-invoices.index"
                        className="bento-card bento-interactive group flex min-w-0 flex-col justify-between p-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-xs font-semibold uppercase tracking-wider text-muted">
                                Piutang Aktif
                            </span>
                            <Icon
                                name="arrow-right"
                                className="h-3.5 w-3.5 shrink-0 text-muted/70 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:text-primary"
                            />
                        </div>
                        <p className="mt-2 break-words text-2xl font-bold tracking-tight text-ink tabular-nums">
                            {formatRupiah(receivablesTotal)}
                        </p>
                        <div className="mt-1.5 space-y-0.5 text-xs text-muted tabular-nums">
                            <p>{`${receivablesCount} invoice terbuka · ${scopeLabel}`}</p>
                            {recvDelta && <p className="font-medium text-muted">{recvDelta.text}</p>}
                        </div>
                    </AppLink>

                    <AppLink
                        href={invoiceHref}
                        routeName="monthly-invoices.index"
                        className="bento-card bento-interactive group flex min-w-0 flex-col justify-between p-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-xs font-semibold uppercase tracking-wider text-muted">
                                Kas Masuk
                            </span>
                            <Icon
                                name="arrow-right"
                                className="h-3.5 w-3.5 shrink-0 text-muted/70 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:text-primary"
                            />
                        </div>
                        <p className="mt-2 break-words text-2xl font-bold tracking-tight text-mas-green-dark tabular-nums">
                            {formatRupiah(cashInTotal)}
                        </p>
                        <div className="mt-1.5 space-y-0.5 text-xs text-muted tabular-nums">
                            <p>{`${cashInCount} invoice lunas · ${scopeLabel}`}</p>
                            {cashDelta && <p className={`font-medium ${cashDelta.tone}`}>{cashDelta.text}</p>}
                        </div>
                    </AppLink>

                    <AppLink
                        href={
                            selectedCustomerId
                                ? `/order-intakes?status=needs_review&customer_id=${selectedCustomerId}`
                                : '/order-intakes?status=needs_review'
                        }
                        routeName="order-intakes.index"
                        className="bento-card bento-interactive group flex min-w-0 flex-col justify-between p-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <span className="text-xs font-semibold uppercase tracking-wider text-muted">
                                Antrean &amp; Nota Siap Ditagih
                            </span>
                            <Icon
                                name="arrow-right"
                                className="h-3.5 w-3.5 shrink-0 text-muted/70 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:text-primary"
                            />
                        </div>
                        <p className="mt-2 break-words text-2xl font-bold tracking-tight text-ink tabular-nums">
                            {pendingIntakesCount}
                            <span className="ml-1.5 text-sm font-medium text-muted">PO perlu tinjau</span>
                        </p>
                        <p className="mt-1.5 text-xs text-muted tabular-nums">
                            {`${unbilledNotasCount} nota siap ditagih · ${scopeLabel}`}
                        </p>
                    </AppLink>
                </section>
                {breakdownDisclosure}
            </div>
        );
    }

    const profitIsNegative = isComplete && heroProfit !== null && heroProfit < 0;

    return (
        <div className="mb-5">
            <section
                aria-label={`Ringkasan eksekutif ${periodLabel}`}
                className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4"
            >
                <AppLink
                    href={notaHref}
                    routeName="supply-orders.index"
                    className="group flex min-w-0 flex-col justify-between rounded-2xl border border-lime-border bg-lime-surface p-4 shadow-card transition-colors hover:bg-[#EAF6D5] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                >
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-xs font-semibold uppercase tracking-wider text-muted">
                            {`Omzet · ${periodLabel}`}
                        </span>
                        <Icon
                            name="arrow-right"
                            className="h-3.5 w-3.5 shrink-0 text-lime-ink/70 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:text-forest-deep"
                        />
                    </div>
                    <p className="mt-2 break-words text-2xl font-bold tracking-tight text-ink tabular-nums">
                        {formatRupiah(revenue)}
                    </p>
                    <div className="mt-1.5 space-y-0.5 text-xs text-muted tabular-nums">
                        <p>{`${ordersCount} nota terkirim · ${scopeLabel}`}</p>
                        {revDelta && <p className={`font-medium ${revDelta.tone}`}>{revDelta.text}</p>}
                    </div>
                </AppLink>

                <div className="flex min-w-0 flex-col justify-between rounded-2xl border border-lime-border bg-lime-surface p-4 shadow-card">
                    <div className="flex items-center justify-between gap-2">
                        <span className="truncate text-xs font-semibold uppercase tracking-wider text-muted">
                            {selectedCustomerId ? 'Est. Laba Kotor RS' : 'Est. Laba Kotor'}
                        </span>
                        {!isComplete ? (
                            <Badge variant="warning" className="shrink-0">Belum lengkap</Badge>
                        ) : displayedMarginPct !== null ? (
                            <span className={`inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                profitIsNegative ? 'bg-danger-bg text-danger-text' : 'bg-forest-deep text-white'
                            }`}>
                                {formatPercent(displayedMarginPct)}
                            </span>
                        ) : (
                            <Badge variant="neutral" className="shrink-0">Tidak tersedia</Badge>
                        )}
                    </div>
                    <p
                        className={`mt-2 break-words text-2xl font-bold tracking-tight tabular-nums ${
                            profitIsNegative ? 'text-danger-text' : 'text-ink'
                        }`}
                    >
                        {!isComplete
                            ? 'Belum lengkap'
                            : heroProfit !== null
                              ? formatRupiah(heroProfit)
                              : 'Tidak tersedia'}
                    </p>
                    <div className="mt-1.5 space-y-0.5 text-xs text-muted tabular-nums">
                        {!isComplete ? (
                            <AppLink
                                href={`/admin/margin?period=${encodeURIComponent(period)}&tab=operations`}
                                routeName="admin.margin.index"
                                className="inline-flex items-center gap-1 font-semibold text-forest-deep hover:underline"
                            >
                                <span>Lengkapi harga beli</span>
                                <Icon name="arrow-right" className="h-3 w-3" />
                            </AppLink>
                        ) : (
                            <p>
                                {selectedCustomerId ? (
                                    `${scopeLabel} · sebelum beban global`
                                ) : operatingProfit !== null && operatingProfit !== undefined ? (
                                    <>
                                        <span>{`Biaya lain ${formatRupiah(summary.total_expenses ?? 0)}`}</span>
                                        {' · '}
                                        <span className="whitespace-nowrap">{`Op ${formatRupiah(operatingProfit)}`}</span>
                                    </>
                                ) : (
                                    `Biaya lain ${formatRupiah(summary.total_expenses ?? 0)}`
                                )}
                            </p>
                        )}
                        {profitDelta && <p className={`font-medium ${profitDelta.tone}`}>{profitDelta.text}</p>}
                    </div>
                </div>

                <AppLink
                    href={unpaidHref}
                    routeName="monthly-invoices.index"
                    className="group flex min-w-0 flex-col justify-between rounded-2xl border border-lime-border bg-lime-surface p-4 shadow-card transition-colors hover:bg-[#EAF6D5] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                >
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-xs font-semibold uppercase tracking-wider text-muted">
                            Piutang Aktif
                        </span>
                        <Icon
                            name="arrow-right"
                            className="h-3.5 w-3.5 shrink-0 text-lime-ink/70 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:text-forest-deep"
                        />
                    </div>
                    <p className="mt-2 break-words text-2xl font-bold tracking-tight text-ink tabular-nums">
                        {formatRupiah(receivablesTotal)}
                    </p>
                    <div className="mt-1.5 space-y-0.5 text-xs text-muted tabular-nums">
                        <p>{`${receivablesCount} invoice terbuka · ${scopeLabel}`}</p>
                        {recvDelta && <p className="font-medium text-muted">{recvDelta.text}</p>}
                    </div>
                </AppLink>

                <AppLink
                    href={invoiceHref}
                    routeName="monthly-invoices.index"
                    className="group flex min-w-0 flex-col justify-between rounded-2xl border border-lime-border bg-lime-surface p-4 shadow-card transition-colors hover:bg-[#EAF6D5] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                >
                    <div className="flex items-center justify-between gap-2">
                        <span className="text-xs font-semibold uppercase tracking-wider text-muted">
                            Kas Masuk
                        </span>
                        <Icon
                            name="arrow-right"
                            className="h-3.5 w-3.5 shrink-0 text-lime-ink/70 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:text-forest-deep"
                        />
                    </div>
                    <p className="mt-2 break-words text-2xl font-bold tracking-tight text-ink tabular-nums">
                        {formatRupiah(cashInTotal)}
                    </p>
                    <div className="mt-1.5 space-y-0.5 text-xs text-muted tabular-nums">
                        <p>
                            {`${cashInCount} lunas · Est. HPP ${
                                !isComplete
                                    ? 'belum lengkap'
                                    : scopedCogs !== null
                                      ? formatRupiah(scopedCogs)
                                      : 'Rp0'
                            }`}
                        </p>
                        {cashDelta && <p className={`font-medium ${cashDelta.tone}`}>{cashDelta.text}</p>}
                    </div>
                </AppLink>
            </section>
            {breakdownDisclosure}
        </div>
    );
}
