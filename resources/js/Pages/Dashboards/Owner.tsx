import type { ChartConfiguration } from 'chart.js';
import { useMemo } from 'react';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { OwnerDashboardProps } from '@/types/dashboard';

const STATUS_DEFS: Array<{ key: string; label: string; swatch: string }> = [
    { key: 'scheduled', label: 'Dijadwalkan', swatch: 'bg-info-text' },
    { key: 'in_progress', label: 'Sedang Dimasak', swatch: 'bg-warning-text' },
    { key: 'completed', label: 'Selesai', swatch: 'bg-success-text' },
    { key: 'draft', label: 'Draft', swatch: 'bg-muted' },
    { key: 'cancelled', label: 'Dibatalkan', swatch: 'bg-danger-text' },
];

const MENU_SWATCH = [
    'bg-primary',
    'bg-secondary',
    'bg-accent',
    'bg-tertiary',
    'bg-muted',
];

const SECONDARY_BTN =
    'inline-flex items-center gap-2 rounded-full border border-primary/20 bg-primary/5 px-5 py-2.5 text-body font-medium text-primary transition hover:bg-primary/10';

const CHART_COLORS = {
    primary: '#7C5CE0',
    secondary: '#4C2FB5',
    tertiary: '#F5D0FE',
    accent: '#06B6D4',
    accentDark: '#0891B2',
    ink: '#1E1B4B',
    muted: '#6B7280',
    line: '#ECE8F7',
};

const QTY_FMT = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});

function pct(part: number, total: number): number {
    return total > 0 ? Math.min(100, Math.round((part / total) * 100)) : 0;
}

export default function Owner({
    periode,
    periodeLabel,
    periodTabs,
    attentionCount,
    planTotal,
    statusCounts,
    trend,
    menuRows,
    menuSum,
    stockUrl,
    metrics,
    divisions,
    lowStockItems,
}: OwnerDashboardProps) {
    const trendConfig = useMemo<ChartConfiguration<'line'>>(() => {
        const last = trend.length - 1;

        return {
            type: 'line',
            data: {
                labels: trend.map((i) => i.label),
                datasets: [
                    {
                        label: 'Target Porsi',
                        data: trend.map((i) => i.target),
                        borderColor: CHART_COLORS.primary,
                        backgroundColor: `${CHART_COLORS.primary}1F`,
                        borderWidth: 2.5,
                        cubicInterpolationMode: 'monotone',
                        fill: true,
                        pointRadius: (ctx) => (ctx.dataIndex === last ? 5 : 0),
                        pointBackgroundColor: CHART_COLORS.primary,
                        pointHoverRadius: 5,
                    },
                    {
                        label: 'Realisasi Porsi',
                        data: trend.map((i) => i.actual),
                        borderColor: CHART_COLORS.accentDark,
                        backgroundColor: `${CHART_COLORS.accent}1A`,
                        borderWidth: 2.5,
                        cubicInterpolationMode: 'monotone',
                        fill: true,
                        pointRadius: (ctx) => (ctx.dataIndex === last ? 5 : 0),
                        pointBackgroundColor: CHART_COLORS.accentDark,
                        pointHoverRadius: 5,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: CHART_COLORS.ink,
                        padding: 10,
                        cornerRadius: 12,
                        callbacks: {
                            label: (ctx) =>
                                `${ctx.dataset.label}: ${Number(ctx.parsed.y ?? 0).toLocaleString('id-ID')} porsi`,
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        border: { display: false },
                        ticks: {
                            font: {
                                family: 'Inter, ui-sans-serif, system-ui, sans-serif',
                                size: 11,
                            },
                            maxTicksLimit: 8,
                            color: (ctx) =>
                                ctx.index === last
                                    ? CHART_COLORS.primary
                                    : CHART_COLORS.muted,
                        },
                    },
                    y: {
                        beginAtZero: true,
                        border: { display: false },
                        grid: { color: CHART_COLORS.line },
                        ticks: {
                            color: CHART_COLORS.muted,
                            font: {
                                family: 'Inter, ui-sans-serif, system-ui, sans-serif',
                                size: 11,
                            },
                            precision: 0,
                        },
                    },
                },
            },
        };
    }, [trend]);

    const menuConfig = useMemo<ChartConfiguration<'doughnut'>>(
        () => ({
            type: 'doughnut',
            data: {
                labels: menuRows.map((m) => m.name),
                datasets: [
                    {
                        data: menuRows.map((m) => m.qty),
                        backgroundColor: [
                            CHART_COLORS.primary,
                            CHART_COLORS.secondary,
                            CHART_COLORS.accent,
                            CHART_COLORS.tertiary,
                            CHART_COLORS.muted,
                        ],
                        borderWidth: 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: CHART_COLORS.ink,
                        cornerRadius: 12,
                        callbacks: {
                            label: (ctx) =>
                                `${ctx.label}: ${Number(ctx.parsed ?? 0).toLocaleString('id-ID')} porsi`,
                        },
                    },
                },
            },
        }),
        [menuRows],
    );

    return (
        <ErpLayout title="Dashboard Owner">
            <PageHeader
                eyebrow="Dashboard Owner"
                title="Ringkasan eksekutif"
                subtitle="Pantau capaian produksi, stok, dan pengadaan untuk mengambil keputusan."
                actions={
                    <div className="flex flex-wrap items-center gap-3">
                        <nav
                            className="flex items-center gap-1 rounded-full bg-primary/5 p-1"
                            aria-label="Filter periode"
                        >
                            {periodTabs.map((tab) => {
                                const isActive = periode === tab.key;
                                return (
                                    <AppLink
                                        key={tab.key}
                                        href={route('owner.dashboard', {
                                            periode: tab.key,
                                        })}
                                        routeName="owner.dashboard"
                                        preserveScroll
                                        aria-current={
                                            isActive ? 'page' : undefined
                                        }
                                        className={`whitespace-nowrap rounded-full px-4 py-2 text-center text-small font-semibold transition ${
                                            isActive
                                                ? 'bg-primary text-white shadow-sm'
                                                : 'text-ink hover:text-primary'
                                        }`}
                                    >
                                        {tab.label}
                                    </AppLink>
                                );
                            })}
                        </nav>
                        <AppLink
                            href={route('owner.reports.index')}
                            routeName="owner.reports.index"
                            className={SECONDARY_BTN}
                        >
                            Laporan
                        </AppLink>
                        <Button
                            href={route('owner.production-monitoring.index')}
                            routeName="owner.production-monitoring.index"
                        >
                            Monitoring Produksi
                        </Button>
                    </div>
                }
            />

            <div className="space-y-6">
                <FlashAlert />

                {/* Kartu metrik */}
                <section
                    className="grid grid-cols-2 gap-4 xl:grid-cols-4"
                    aria-label={`Ringkasan periode ${periodeLabel}`}
                >
                    {metrics.map((metric) => (
                        <AppLink
                            key={metric.label}
                            href={metric.href}
                            className="rounded-card border border-line bg-white p-5 shadow-card transition hover:border-primary/40 focus:outline-none focus:ring-2 focus:ring-primary/30"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <div className="text-label uppercase text-muted">
                                        {metric.label}
                                    </div>
                                    <div className="mt-2 flex flex-wrap items-baseline gap-1.5">
                                        <span
                                            className={`font-display text-h1 ${metric.valueClass}`}
                                        >
                                            {metric.value}
                                        </span>
                                        {metric.unit && (
                                            <span className="text-small text-muted">
                                                {metric.unit}
                                            </span>
                                        )}
                                    </div>
                                </div>
                                <span
                                    className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-input ${
                                        metric.icon === 'warning' &&
                                        attentionCount > 0
                                            ? 'bg-warning-bg text-warning-text'
                                            : 'bg-info-bg text-primary'
                                    }`}
                                >
                                    <Icon
                                        name={metric.icon}
                                        className="h-5 w-5"
                                    />
                                </span>
                            </div>
                            <div className="mt-1 text-small text-muted">
                                {metric.caption}
                            </div>
                        </AppLink>
                    ))}
                </section>

                {/* Tren produksi + menu terbanyak */}
                <section className="grid grid-cols-1 gap-6 xl:grid-cols-3">
                    <Card className="xl:col-span-2">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 className="font-display text-h3 text-ink">
                                    Tren target dan realisasi
                                </h2>
                                <p className="text-small text-muted">
                                    Porsi per hari,{' '}
                                    {periode === 'month'
                                        ? 'sejak awal bulan'
                                        : '7 hari terakhir'}
                                    .
                                </p>
                            </div>
                            <div className="flex items-center gap-4 text-small text-muted">
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-full bg-primary" />
                                    Target
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-full bg-accent" />
                                    Realisasi
                                </span>
                            </div>
                        </div>

                        <div className="relative mt-5 h-64">
                            <ChartCanvas
                                config={trendConfig}
                                ariaLabel="Grafik garis target dan realisasi porsi per hari"
                            />
                        </div>

                        <div className="mt-6 border-t border-line pt-5">
                            <div className="flex items-baseline justify-between gap-3">
                                <h3 className="font-display text-body font-semibold text-ink">
                                    Status rencana produksi
                                </h3>
                                <span className="text-small text-muted">
                                    {planTotal.toLocaleString('id-ID')} rencana
                                    · {periodeLabel}
                                </span>
                            </div>

                            {planTotal === 0 ? (
                                <p className="mt-3 rounded-input bg-canvas p-3 text-center text-small text-muted">
                                    Belum ada rencana produksi pada periode ini.
                                </p>
                            ) : (
                                <>
                                    <div
                                        className="mt-3 flex h-3 overflow-hidden rounded-full bg-canvas"
                                        role="img"
                                        aria-label="Komposisi status rencana produksi"
                                    >
                                        {STATUS_DEFS.map((st) => {
                                            const count =
                                                statusCounts[st.key] ?? 0;
                                            if (count <= 0) {
                                                return null;
                                            }
                                            return (
                                                <div
                                                    key={st.key}
                                                    className={`h-full ${st.swatch}`}
                                                    style={{
                                                        width: `${(count / planTotal) * 100}%`,
                                                    }}
                                                />
                                            );
                                        })}
                                    </div>
                                    <dl className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-5">
                                        {STATUS_DEFS.map((st) => (
                                            <div
                                                key={st.key}
                                                className="rounded-input bg-canvas px-3 py-2"
                                            >
                                                <dt className="flex items-center gap-1.5 text-small text-muted">
                                                    <span
                                                        className={`h-2 w-2 rounded-full ${st.swatch}`}
                                                    />
                                                    {st.label}
                                                </dt>
                                                <dd className="font-display text-body font-semibold text-ink">
                                                    {(
                                                        statusCounts[st.key] ??
                                                        0
                                                    ).toLocaleString('id-ID')}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                </>
                            )}
                        </div>
                    </Card>

                    <Card>
                        <h2 className="font-display text-h3 text-ink">
                            Menu terbanyak
                        </h2>
                        <p className="text-small text-muted">
                            Porsi terencana per menu,{' '}
                            {periodeLabel.toLowerCase()}.
                        </p>

                        {menuSum === 0 ? (
                            <p className="mt-6 rounded-input bg-canvas p-6 text-center text-small text-muted">
                                Belum ada menu yang direncanakan pada periode
                                ini.
                            </p>
                        ) : (
                            <>
                                <div className="relative mx-auto my-6 h-48">
                                    <ChartCanvas
                                        config={menuConfig}
                                        ariaLabel="Grafik donat porsi per menu"
                                    />
                                    <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                                        <span className="font-display text-h2 text-primary">
                                            {menuSum.toLocaleString('id-ID')}
                                        </span>
                                        <span className="text-small text-muted">
                                            porsi
                                        </span>
                                    </div>
                                </div>

                                <ul className="space-y-2">
                                    {menuRows.map((row, idx) => (
                                        <li
                                            key={row.name}
                                            className="flex items-center justify-between gap-3 rounded-input bg-canvas px-4 py-3"
                                        >
                                            <span className="flex min-w-0 items-center gap-2 text-small text-muted">
                                                <span
                                                    className={`h-2.5 w-2.5 shrink-0 rounded-full ${
                                                        MENU_SWATCH[idx] ??
                                                        'bg-muted'
                                                    }`}
                                                />
                                                <span className="truncate">
                                                    {row.name}
                                                </span>
                                            </span>
                                            <span className="shrink-0 font-display text-body font-semibold text-ink">
                                                {pct(row.qty, menuSum)}%
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </Card>
                </section>

                {/* Kesehatan operasional lintas divisi */}
                <section aria-labelledby="kesehatan-ops">
                    <h2
                        id="kesehatan-ops"
                        className="font-display text-h3 text-ink"
                    >
                        Kesehatan operasional
                    </h2>
                    <p className="text-small text-muted">
                        Kondisi tiap divisi pada periode{' '}
                        {periodeLabel.toLowerCase()}.
                    </p>

                    <div className="mt-3 grid grid-cols-1 gap-6 lg:grid-cols-3">
                        {divisions.map((division) => (
                            <Card key={division.title}>
                                <h3 className="font-display text-body font-semibold text-ink">
                                    {division.title}
                                </h3>
                                <div className="mt-4 grid grid-cols-2 gap-3">
                                    {division.tiles.map(
                                        ([label, value, tone]) => (
                                            <div
                                                key={label}
                                                className="rounded-input bg-canvas px-4 py-3"
                                            >
                                                <div className="text-small text-muted">
                                                    {label}
                                                </div>
                                                <div
                                                    className={`mt-0.5 font-display text-h3 ${tone}`}
                                                >
                                                    {value}
                                                </div>
                                            </div>
                                        ),
                                    )}
                                </div>
                                <AppLink
                                    href={division.href}
                                    className="mt-4 inline-block text-small font-medium text-primary transition hover:text-primary-dark"
                                >
                                    {division.link}
                                </AppLink>
                            </Card>
                        ))}
                    </div>
                </section>

                {/* Stok yang perlu diperhatikan */}
                <Card padding={false} className="overflow-hidden">
                    <div className="flex flex-col gap-2 border-b border-line px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="font-display text-h3 text-ink">
                                Stok yang perlu diperhatikan
                            </h2>
                            <p className="text-small text-muted">
                                Lima bahan dengan stok paling rendah di bawah
                                batas minimum.
                            </p>
                        </div>
                        <AppLink
                            href={stockUrl}
                            className="text-small font-medium text-primary transition hover:text-primary-dark"
                        >
                            Buka monitoring stok
                        </AppLink>
                    </div>

                    {lowStockItems.length === 0 ? (
                        <div className="px-6 py-12 text-center">
                            <p className="font-medium text-ink">
                                Semua stok bahan di atas batas minimum.
                            </p>
                        </div>
                    ) : (
                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Lima bahan dengan stok terendah"
                            className="table-region overflow-x-auto"
                        >
                            <table className="min-w-full text-body">
                                <thead className="bg-primary/5">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Bahan
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Level Stok
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Stok
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Minimum
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Status
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white">
                                    {lowStockItems.map((item) => {
                                        const isOut = item.current_stock <= 0;
                                        const level = pct(
                                            item.current_stock,
                                            item.minimum_stock,
                                        );

                                        return (
                                            <tr
                                                key={item.id}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="whitespace-nowrap px-6 py-4 font-medium text-ink">
                                                    {item.name}
                                                </td>
                                                <td className="px-6 py-4">
                                                    <div
                                                        className="h-2 w-40 overflow-hidden rounded-full bg-canvas"
                                                        role="progressbar"
                                                        aria-valuenow={level}
                                                        aria-valuemin={0}
                                                        aria-valuemax={100}
                                                        aria-label={`Stok ${item.name} terhadap batas minimum`}
                                                    >
                                                        <div
                                                            className={`h-full rounded-full ${
                                                                isOut
                                                                    ? 'bg-danger-text'
                                                                    : 'bg-warning-text'
                                                            }`}
                                                            style={{
                                                                width: `${level}%`,
                                                            }}
                                                        />
                                                    </div>
                                                </td>
                                                <td
                                                    className={`whitespace-nowrap px-6 py-4 text-right font-medium ${
                                                        isOut
                                                            ? 'text-danger-text'
                                                            : 'text-warning-text'
                                                    }`}
                                                >
                                                    {QTY_FMT.format(
                                                        item.current_stock,
                                                    )}{' '}
                                                    <span className="text-small font-normal text-muted">
                                                        {item.unit}
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-right text-ink">
                                                    {QTY_FMT.format(
                                                        item.minimum_stock,
                                                    )}{' '}
                                                    <span className="text-small text-muted">
                                                        {item.unit}
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <span
                                                        className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-label uppercase ${
                                                            isOut
                                                                ? 'bg-danger-bg text-danger-text'
                                                                : 'bg-warning-bg text-warning-text'
                                                        }`}
                                                    >
                                                        <span
                                                            className={`h-1.5 w-1.5 rounded-full ${
                                                                isOut
                                                                    ? 'bg-danger-text'
                                                                    : 'bg-warning-text'
                                                            }`}
                                                        />
                                                        {isOut
                                                            ? 'Stok habis'
                                                            : 'Menipis'}
                                                    </span>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            </div>
        </ErpLayout>
    );
}
