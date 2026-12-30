import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import { formatPercent, formatRupiah } from '@/lib/units';
import type { DashboardHeroMetrics, DashboardSummary } from './types';

interface ExecutiveKpiStripProps {
    period: string;
    periodLabel: string;
    scopeLabel: string;
    selectedCustomerId: number | null;
    canViewProfit: boolean;
    heroMetrics?: DashboardHeroMetrics;
    summary: DashboardSummary;
    filteredOrderCount: number;
    poPerluTinjauCount: number;
    complete: boolean;
}

export default function ExecutiveKpiStrip({
    period,
    periodLabel,
    scopeLabel,
    selectedCustomerId,
    canViewProfit,
    heroMetrics,
    summary,
    filteredOrderCount,
    poPerluTinjauCount,
    complete,
}: ExecutiveKpiStripProps) {
    const customerQuery = selectedCustomerId ? `&customer_id=${selectedCustomerId}` : '';
    const revenue = heroMetrics?.revenue ?? summary.total_revenue;
    const receivablesTotal = heroMetrics?.receivables_total ?? summary.period_end_receivables_total ?? 0;
    const receivablesCount = heroMetrics?.receivables_count ?? summary.period_end_receivables_count ?? 0;
    const cashInTotal = heroMetrics?.cash_in_total ?? summary.cash_in_total ?? 0;
    const cashInCount = heroMetrics?.cash_in_count ?? summary.cash_in_count ?? 0;

    const operatingProfit =
        summary.operating_profit === undefined ? summary.net_profit : summary.operating_profit;
    const operatingMargin =
        summary.operating_margin_pct === undefined
            ? summary.net_margin_pct
            : summary.operating_margin_pct;
    const heroProfit: number | null =
        heroMetrics?.profit !== undefined ? heroMetrics.profit : (operatingProfit ?? null);
    const displayedMarginPct = selectedCustomerId
        ? heroProfit !== null && revenue > 0
            ? (heroProfit / revenue) * 100
            : null
        : (operatingMargin ?? null);

    const invoiceHref = `/monthly-invoices?billing_period=${encodeURIComponent(period)}${customerQuery}`;
    const notaHref = `/supply-orders?tab=nota${customerQuery}`;

    if (!canViewProfit) {
        return (
            <section
                aria-label={`Indikator utama operasional ${periodLabel}`}
                className="mb-5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4"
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
                    <p className="mt-1.5 text-xs text-muted tabular-nums">
                        {`${filteredOrderCount} nota selesai · ${scopeLabel}`}
                    </p>
                </AppLink>

                <AppLink
                    href={invoiceHref}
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
                    <p className="mt-1.5 text-xs text-muted tabular-nums">
                        {`${receivablesCount} invoice terbuka · ${scopeLabel}`}
                    </p>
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
                    <p className="mt-1.5 text-xs text-muted tabular-nums">
                        {`${cashInCount} invoice lunas · ${scopeLabel}`}
                    </p>
                </AppLink>

                <AppLink
                    href={selectedCustomerId ? `/order-intakes?status=needs_review&customer_id=${selectedCustomerId}` : '/order-intakes?status=needs_review'}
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
                        {poPerluTinjauCount}
                        <span className="ml-1.5 text-sm font-medium text-muted">PO perlu tinjau</span>
                    </p>
                    <p className="mt-1.5 text-xs text-muted tabular-nums">
                        {`${summary.unbilled_notas} nota siap ditagih · ${periodLabel}`}
                    </p>
                </AppLink>
            </section>
        );
    }

    const profitIsNegative = complete && heroProfit !== null && heroProfit < 0;

    return (
        <section
            aria-label={`Ringkasan eksekutif ${periodLabel}`}
            className="mb-5 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4"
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
                <p className="mt-1.5 text-xs text-muted tabular-nums">
                    {`${filteredOrderCount} nota terkirim · ${scopeLabel}`}
                </p>
            </AppLink>

            <div className="bento-card flex min-w-0 flex-col justify-between p-4">
                <div className="flex items-center justify-between gap-2">
                    <span className="truncate text-xs font-semibold uppercase tracking-wider text-muted">
                        {selectedCustomerId ? 'Est. Laba Kotor RS' : 'Est. Laba Bersih'}
                    </span>
                    {complete && displayedMarginPct !== null ? (
                        <Badge variant={profitIsNegative ? 'danger' : 'success'} className="shrink-0">
                            {formatPercent(displayedMarginPct)}
                        </Badge>
                    ) : (
                        <Badge variant="warning" className="shrink-0">Belum lengkap</Badge>
                    )}
                </div>
                <p
                    className={`mt-2 break-words text-2xl font-bold tracking-tight tabular-nums ${
                        profitIsNegative ? 'text-danger-text' : 'text-mas-green-dark'
                    }`}
                >
                    {complete && heroProfit !== null ? formatRupiah(heroProfit) : 'Belum lengkap'}
                </p>
                <div className="mt-1.5 text-xs text-muted tabular-nums">
                    {complete && heroProfit !== null ? (
                        <span>
                            {selectedCustomerId
                                ? `${scopeLabel} · tanpa beban global`
                                : `Biaya lain ${formatRupiah(summary.total_expenses ?? 0)}`}
                        </span>
                    ) : (
                        <AppLink
                            href={`/admin/margin?period=${encodeURIComponent(period)}&tab=operations`}
                            routeName="admin.margin.index"
                            className="inline-flex items-center gap-1 font-semibold text-primary hover:underline"
                        >
                            <span>Lengkapi harga beli</span>
                            <Icon name="arrow-right" className="h-3 w-3" />
                        </AppLink>
                    )}
                </div>
            </div>

            <AppLink
                href={invoiceHref}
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
                <p className="mt-1.5 text-xs text-muted tabular-nums">
                    {`${receivablesCount} invoice terbuka · ${scopeLabel}`}
                </p>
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
                <p className="mt-2 break-words text-2xl font-bold tracking-tight text-ink tabular-nums">
                    {formatRupiah(cashInTotal)}
                </p>
                <p className="mt-1.5 text-xs text-muted tabular-nums">
                    {`${cashInCount} lunas · Est. HPP ${
                        complete && summary.total_cogs != null
                            ? formatRupiah(summary.total_cogs)
                            : 'belum lengkap'
                    }`}
                </p>
            </AppLink>
        </section>
    );
}
