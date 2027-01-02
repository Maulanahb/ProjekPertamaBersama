import { useForm, usePage } from '@inertiajs/react';
import { type CSSProperties, type FormEvent, useEffect, useState } from 'react';
import { FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import { formatCompactDate, formatDecimal, formatPercent, formatRupiah } from '@/lib/units';
import type {
    BiFinancePayload,
    BiFunnelStage,
    DashboardHeroMetrics,
    MonthlyTargets,
} from './types';

interface BiInsightPanelsProps {
    period: string;
    periodLabel: string;
    selectedCustomerId: number | null;
    canViewProfit: boolean;
    heroMetrics?: DashboardHeroMetrics;
    biFinance?: BiFinancePayload | null;
    biFunnel?: BiFunnelStage[] | null;
    monthlyTargets?: MonthlyTargets | null;
    allowTargetEdit?: boolean;
}

function progressStyle(fillColor: string): CSSProperties {
    return {
        '--progress-bar-fill': fillColor,
        '--progress-bar-track': '#ECEEF1',
    } as CSSProperties;
}

function calcPct(actual: number | null | undefined, target: number | null | undefined): number | null {
    if (actual === null || actual === undefined || target === null || target === undefined || target <= 0) {
        return null;
    }
    return Math.round((actual / target) * 1000) / 10;
}

function sanitizeNumericInput(raw: string): string {
    return raw.trim() === '' ? '' : raw.trim();
}

export default function BiInsightPanels({
    period,
    periodLabel,
    selectedCustomerId,
    canViewProfit,
    heroMetrics,
    biFinance,
    biFunnel,
    monthlyTargets,
    allowTargetEdit = false,
}: BiInsightPanelsProps) {
    const { props: pageProps } = usePage();
    const serverErrors = (pageProps.errors ?? {}) as Record<string, string | undefined>;
    const [dismissedErrors, setDismissedErrors] = useState<Set<string>>(() => new Set());
    const [editingTargets, setEditingTargets] = useState(false);

    useEffect(() => {
        setDismissedErrors(new Set());
    }, [serverErrors]);

    const targetForm = useForm({
        period,
        revenue: monthlyTargets?.revenue != null ? String(monthlyTargets.revenue) : '',
        cash_in: monthlyTargets?.cash_in != null ? String(monthlyTargets.cash_in) : '',
        margin_percent:
            monthlyTargets?.margin_percent != null ? String(monthlyTargets.margin_percent) : '',
    });

    useEffect(() => {
        targetForm.setData({
            period,
            revenue: monthlyTargets?.revenue != null ? String(monthlyTargets.revenue) : '',
            cash_in: monthlyTargets?.cash_in != null ? String(monthlyTargets.cash_in) : '',
            margin_percent:
                monthlyTargets?.margin_percent != null ? String(monthlyTargets.margin_percent) : '',
        });
        setEditingTargets(false);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [period, monthlyTargets?.revenue, monthlyTargets?.cash_in, monthlyTargets?.margin_percent]);

    const hasAging = Boolean(biFinance?.aging);
    const safeFunnel = Array.isArray(biFunnel) ? biFunnel : [];
    const showTargetsCard = canViewProfit && selectedCustomerId === null && monthlyTargets !== undefined && monthlyTargets !== null;

    if (!hasAging && safeFunnel.length === 0 && !showTargetsCard) {
        return null;
    }

    const aging = biFinance?.aging ?? { days_0_30: 0, days_31_60: 0, days_over_60: 0 };
    const totalAging = Math.max(0, aging.days_0_30 + aging.days_31_60 + aging.days_over_60);
    const agingBuckets = [
        { key: '0-30', label: '0-30 hari', amount: aging.days_0_30, color: '#3D7A68' },
        { key: '31-60', label: '31-60 hari', amount: aging.days_31_60, color: '#E5A952' },
        { key: '61+', label: '>60 hari', amount: aging.days_over_60, color: '#BA1A1A' },
    ];
    const unpaidHref = `/monthly-invoices?status=unpaid&billing_period=${encodeURIComponent(period)}${
        selectedCustomerId ? `&customer_id=${selectedCustomerId}&filter_customer=1` : ''
    }`;

    const funnelMax = safeFunnel[0]?.count ?? 0;
    const asOfDate = biFinance?.as_of ? biFinance.as_of.slice(0, 10) : null;

    const targetRows = showTargetsCard
        ? [
              {
                  key: 'revenue',
                  label: 'Target Omzet',
                  actual: heroMetrics?.revenue ?? 0,
                  target: monthlyTargets.revenue,
                  format: (v: number) => formatRupiah(v),
                  color: '#93000B',
              },
              {
                  key: 'cash_in',
                  label: 'Target Kas Masuk',
                  actual: heroMetrics?.cash_in_total ?? 0,
                  target: monthlyTargets.cash_in,
                  format: (v: number) => formatRupiah(v),
                  color: '#15803D',
              },
              {
                  key: 'margin_percent',
                  label: 'Target Margin Kotor',
                  actual:
                      heroMetrics?.is_cost_complete === false
                          ? null
                          : (biFinance?.margin_percent ?? heroMetrics?.margin_pct ?? null),
                  target: monthlyTargets.margin_percent,
                  format: (v: number) => formatPercent(v),
                  color: '#14532D',
              },
          ]
        : [];

    const getErr = (key: 'revenue' | 'cash_in' | 'margin_percent'): string | undefined => {
        const local = targetForm.errors[key];
        if (local) {
            return local;
        }
        return dismissedErrors.has(key) ? undefined : serverErrors[key];
    };

    const clearErr = (key: 'revenue' | 'cash_in' | 'margin_percent') => {
        targetForm.clearErrors(key);
        setDismissedErrors((prev) => {
            const next = new Set(prev);
            next.add(key);
            return next;
        });
    };

    const handleTargetSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        targetForm.transform((data) => ({
            period,
            revenue: sanitizeNumericInput(data.revenue) || null,
            cash_in: sanitizeNumericInput(data.cash_in) || null,
            margin_percent: sanitizeNumericInput(data.margin_percent) || null,
        }));
        targetForm.put('/admin/analytics/targets', {
            preserveScroll: true,
            onSuccess: () => {
                setEditingTargets(false);
            },
            onError: () => {
                setDismissedErrors(new Set());
            },
        });
    };

    return (
        <section
            aria-label={`Wawasan piutang, funnel PO, dan target ${periodLabel}`}
            className="mb-5 grid grid-cols-1 gap-4 lg:grid-cols-2"
        >
            {hasAging && (
                <article className="bento-card flex min-w-0 flex-col justify-between p-4 sm:p-5">
                    <div>
                        <header className="mb-3 flex flex-wrap items-start justify-between gap-2">
                            <div className="min-w-0">
                                <h2 className="text-sm font-semibold text-ink">
                                    Umur Piutang &amp; DSO
                                </h2>
                                <p className="mt-0.5 text-xs text-muted tabular-nums">
                                    {asOfDate
                                        ? `Posisi per ${formatCompactDate(asOfDate)}`
                                        : `Periode ${periodLabel}`}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-1.5">
                                <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                    biFinance?.dso_days != null && biFinance.dso_days > 45
                                        ? 'bg-warning-bg text-warning-text'
                                        : 'bg-lime-pill text-lime-ink'
                                }`}>
                                    {biFinance?.dso_days != null
                                        ? `DSO ${formatDecimal(biFinance.dso_days, 1)} hari`
                                        : 'DSO -'}
                                </span>
                                {canViewProfit && (biFinance?.incomplete_lines_count ?? 0) > 0 && (
                                    <Badge variant="warning">
                                        {`${biFinance?.incomplete_lines_count} baris HPP kosong`}
                                    </Badge>
                                )}
                            </div>
                        </header>

                        <ul className="space-y-2.5">
                            {agingBuckets.map((bucket) => {
                                const share = totalAging > 0 ? Math.round((bucket.amount / totalAging) * 1000) / 10 : 0;
                                return (
                                    <li key={bucket.key} className="space-y-1">
                                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs tabular-nums">
                                            <span className="font-medium text-ink">{bucket.label}</span>
                                            <span className="text-muted">
                                                <strong className="font-semibold text-ink">{formatRupiah(bucket.amount)}</strong>
                                                {totalAging > 0 ? ` · ${formatDecimal(share, 1)}%` : ''}
                                            </span>
                                        </div>
                                        <progress
                                            className="mas-progress h-2 w-full"
                                            max={totalAging > 0 ? totalAging : 1}
                                            value={totalAging > 0 ? bucket.amount : 0}
                                            aria-label={`Piutang umur ${bucket.label}`}
                                            style={progressStyle(bucket.color)}
                                        />
                                    </li>
                                );
                            })}
                        </ul>
                    </div>

                    <footer className="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-xs">
                        <span className="text-muted tabular-nums">
                            {`Total terbuka: ${formatRupiah(totalAging)}`}
                        </span>
                        <AppLink
                            href={unpaidHref}
                            routeName="monthly-invoices.index"
                            className="inline-flex min-h-8 items-center gap-1 font-semibold text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                        >
                            <span>Lihat Invoice Belum Lunas</span>
                            <Icon name="arrow-right" className="h-3.5 w-3.5" />
                        </AppLink>
                    </footer>
                </article>
            )}

            {safeFunnel.length > 0 && (
                <article className="bento-card flex min-w-0 flex-col justify-between p-4 sm:p-5">
                    <div>
                        <header className="mb-3 flex flex-wrap items-start justify-between gap-2">
                            <div className="min-w-0">
                                <h2 className="text-sm font-semibold text-ink">
                                    {`Alur Konversi PO · ${periodLabel}`}
                                </h2>
                                <p className="mt-0.5 text-xs text-muted">
                                    PO masuk hingga lunas (split-PO dihitung sebagai 1 PO).
                                </p>
                            </div>
                            <span className="inline-flex items-center rounded-full bg-lime-pill px-2.5 py-0.5 text-xs font-semibold text-lime-ink tabular-nums">
                                {`${funnelMax} PO masuk`}
                            </span>
                        </header>

                        <ul className="space-y-2.5">
                            {safeFunnel.map((stage) => {
                                const widthMax = funnelMax > 0 ? funnelMax : 1;
                                const convText =
                                    stage.conversion_percent !== null
                                        ? `${formatDecimal(stage.conversion_percent, 1)}%`
                                        : '-';
                                const leadText =
                                    stage.lead_hours !== null
                                        ? ` · ${formatDecimal(stage.lead_hours, 1)} jam`
                                        : '';
                                return (
                                    <li key={stage.label} className="space-y-1">
                                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs tabular-nums">
                                            <span className="font-medium text-ink">{stage.label}</span>
                                            <span className="text-muted">
                                                <strong className="font-semibold text-ink">{stage.count}</strong>
                                                {` · ${convText}${leadText}`}
                                            </span>
                                        </div>
                                        <progress
                                            className="mas-progress h-2 w-full"
                                            max={widthMax}
                                            value={Math.min(stage.count, widthMax)}
                                            aria-label={`Tahap ${stage.label}`}
                                            style={progressStyle(stage.label === 'Lunas' ? '#3D7A68' : '#0C291B')}
                                        />
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                </article>
            )}

            {showTargetsCard && (
                <article className="bento-card min-w-0 p-4 sm:p-5 lg:col-span-2">
                    <header className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <div className="min-w-0">
                            <h2 className="text-sm font-semibold text-ink">
                                {`Target Bulanan · ${periodLabel}`}
                            </h2>
                            <p className="mt-0.5 text-xs text-muted">
                                Bandingkan realisasi omzet, kas masuk, dan margin kotor terhadap target pemilik.
                            </p>
                        </div>
                        {allowTargetEdit ? (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="rounded-full px-3.5"
                                onClick={() => setEditingTargets((prev) => !prev)}
                            >
                                <Icon name={editingTargets ? 'close' : 'pencil'} className="h-3.5 w-3.5" />
                                <span>{editingTargets ? 'Batal' : 'Atur Target'}</span>
                            </Button>
                        ) : (
                            <AppLink
                                href={`/admin/margin?period=${encodeURIComponent(period)}`}
                                routeName="admin.margin.index"
                                className="inline-flex min-h-9 items-center gap-1 rounded-full border border-line bg-white px-4 text-xs font-semibold text-ink transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50"
                            >
                                <span>Atur di Analitik</span>
                                <Icon name="arrow-right" className="h-3.5 w-3.5" />
                            </AppLink>
                        )}
                    </header>

                    {!editingTargets ? (
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                            {targetRows.map((row) => {
                                const pct = calcPct(row.actual, row.target);
                                const capped = pct !== null ? Math.min(Math.max(pct, 0), 100) : 0;
                                return (
                                    <div key={row.key} className="rounded-2xl border border-lime-soft/70 bg-lime-tint p-4">
                                        <div className="flex items-center justify-between gap-2 text-xs">
                                            <span className="font-medium text-muted">{row.label}</span>
                                            <span className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                                pct === null
                                                    ? 'bg-surface-dim text-muted'
                                                    : pct >= 100
                                                      ? 'bg-pine-dark text-lime-soft'
                                                      : 'bg-warning-bg text-warning-text'
                                            }`}>
                                                {pct === null ? 'Belum diatur' : `${formatDecimal(pct, 1)}%`}
                                            </span>
                                        </div>
                                        <p className="mt-2.5 text-base font-bold text-ink tabular-nums">
                                            {row.actual === null ? 'Belum lengkap' : row.format(row.actual)}
                                        </p>
                                        <p className="mt-1 text-xs text-muted tabular-nums">
                                            {row.target != null ? `Target: ${row.format(row.target)}` : 'Target belum ditetapkan'}
                                        </p>
                                        {pct !== null && (
                                            <progress
                                                className="mas-progress mt-2.5 h-2 w-full"
                                                max={100}
                                                value={capped}
                                                aria-label={`Pencapaian ${row.label}`}
                                                style={progressStyle(pct >= 100 ? '#3D7A68' : '#0C291B')}
                                            />
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    ) : (
                        <form onSubmit={handleTargetSubmit} className="grid grid-cols-1 gap-3 md:grid-cols-4 md:items-end">
                            <div>
                                <label htmlFor="target-revenue" className="mb-1 block text-xs font-medium text-ink">
                                    Target Omzet (Rp)
                                </label>
                                <input
                                    id="target-revenue"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={targetForm.data.revenue}
                                    aria-invalid={Boolean(getErr('revenue'))}
                                    onChange={(e) => {
                                        targetForm.setData('revenue', e.target.value);
                                        clearErr('revenue');
                                    }}
                                    placeholder="Kosongkan jika belum ada"
                                    className={`${FORM_INPUT_CLASS} h-10 w-full text-xs aria-[invalid=true]:border-danger-text`}
                                />
                                {getErr('revenue') && (
                                    <p role="alert" className="mt-1 text-xs text-danger-text">{getErr('revenue')}</p>
                                )}
                            </div>

                            <div>
                                <label htmlFor="target-cash-in" className="mb-1 block text-xs font-medium text-ink">
                                    Target Kas Masuk (Rp)
                                </label>
                                <input
                                    id="target-cash-in"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={targetForm.data.cash_in}
                                    aria-invalid={Boolean(getErr('cash_in'))}
                                    onChange={(e) => {
                                        targetForm.setData('cash_in', e.target.value);
                                        clearErr('cash_in');
                                    }}
                                    placeholder="Kosongkan jika belum ada"
                                    className={`${FORM_INPUT_CLASS} h-10 w-full text-xs aria-[invalid=true]:border-danger-text`}
                                />
                                {getErr('cash_in') && (
                                    <p role="alert" className="mt-1 text-xs text-danger-text">{getErr('cash_in')}</p>
                                )}
                            </div>

                            <div>
                                <label htmlFor="target-margin-pct" className="mb-1 block text-xs font-medium text-ink">
                                    Target Margin Kotor (%)
                                </label>
                                <input
                                    id="target-margin-pct"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    max="100"
                                    value={targetForm.data.margin_percent}
                                    aria-invalid={Boolean(getErr('margin_percent'))}
                                    onChange={(e) => {
                                        targetForm.setData('margin_percent', e.target.value);
                                        clearErr('margin_percent');
                                    }}
                                    placeholder="Contoh: 20"
                                    className={`${FORM_INPUT_CLASS} h-10 w-full text-xs aria-[invalid=true]:border-danger-text`}
                                />
                                {getErr('margin_percent') && (
                                    <p role="alert" className="mt-1 text-xs text-danger-text">{getErr('margin_percent')}</p>
                                )}
                            </div>

                            <div className="flex items-center gap-2">
                                <Button
                                    type="submit"
                                    variant="primary"
                                    size="sm"
                                    disabled={targetForm.processing}
                                    className="h-10 rounded-full px-4"
                                >
                                    {targetForm.processing ? 'Menyimpan...' : 'Simpan Target'}
                                </Button>
                            </div>
                        </form>
                    )}
                </article>
            )}
        </section>
    );
}
