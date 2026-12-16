import type { ChartConfiguration, Plugin, ScriptableContext } from 'chart.js';
import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { ProduksiDashboardProps } from '@/types/dashboard';

const STATUS_TONE: Record<
    string,
    { wrap: string; dot: string; label: string }
> = {
    scheduled: {
        wrap: 'bg-info-bg text-info-text',
        dot: 'bg-info-text',
        label: 'Dijadwalkan',
    },
    in_progress: {
        wrap: 'bg-warning-bg text-warning-text',
        dot: 'bg-warning-text',
        label: 'Sedang Dimasak',
    },
    completed: {
        wrap: 'bg-success-bg text-success-text',
        dot: 'bg-success-text',
        label: 'Selesai',
    },
    draft: { wrap: 'bg-canvas text-muted', dot: 'bg-muted', label: 'Draft' },
    cancelled: {
        wrap: 'bg-danger-bg text-danger-text',
        dot: 'bg-danger-text',
        label: 'Dibatalkan',
    },
};

const CHART_COLORS = {
    primary: '#7C5CE0',
    accent: '#2563EB',
    accentDark: '#1D4ED8',
    ink: '#1E1B4B',
    muted: '#6B7280',
    line: '#ECE8F7',
    canvas: '#F7F5FD',
};

const RATE_FMT = new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
});

function formatK(value: number | string): string {
    const num = Number(value);
    if (!Number.isFinite(num)) {
        return String(value);
    }
    return num >= 1000
        ? `${(num / 1000).toLocaleString('id-ID', { maximumFractionDigits: 1 })}k`
        : num.toLocaleString('id-ID');
}

function barGradient(hex: string) {
    return (ctx: ScriptableContext<'bar'>) => {
        const area = ctx.chart.chartArea;
        if (!area) {
            return hex;
        }
        const gradient = ctx.chart.ctx.createLinearGradient(
            0,
            area.top,
            0,
            area.bottom,
        );
        gradient.addColorStop(0, hex);
        gradient.addColorStop(1, `${hex}73`);
        return gradient;
    };
}

export default function Produksi({
    todayFormatted,
    activePlanCount,
    todayTarget,
    todayActual,
    pendingMaterials,
    completionRate,
    activePlans,
    weeklyChart,
}: ProduksiDashboardProps) {
    const { auth } = usePage().props;
    const userName = auth.user?.name ?? 'Staf Produksi';

    const metrics = [
        {
            label: 'Rencana Aktif',
            value: activePlanCount.toLocaleString('id-ID'),
            unit: null,
            caption: 'Dijadwalkan atau sedang dimasak',
            href: route('production-plans.index'),
            routeName: 'production-plans.index',
            icon: 'clipboard',
            valueClass: 'text-ink',
        },
        {
            label: 'Target Hari Ini',
            value: todayTarget.toLocaleString('id-ID'),
            unit: 'porsi',
            caption: 'Total target semua rencana hari ini',
            href: route('production-plans.index'),
            routeName: 'production-plans.index',
            icon: 'clock',
            valueClass: 'text-ink',
        },
        {
            label: 'Realisasi Hari Ini',
            value: todayActual.toLocaleString('id-ID'),
            unit: 'porsi',
            caption: 'Porsi matang yang sudah dicatat',
            href: route('productions.index'),
            routeName: 'productions.index',
            icon: 'check',
            valueClass: 'text-[#2563EB]',
        },
        {
            label: 'Permintaan Bahan',
            value: pendingMaterials.toLocaleString('id-ID'),
            unit: null,
            caption: 'Menunggu verifikasi serah terima gudang',
            href: route('material-requests.index'),
            routeName: 'material-requests.index',
            icon: 'calendar',
            valueClass:
                pendingMaterials > 0 ? 'text-warning-text' : 'text-ink',
        },
    ];

    const shortcuts = [
        {
            title: 'Rencana Produksi',
            text: 'Atur jadwal, menu, target porsi, dan kebutuhan bahan.',
            href: route('production-plans.index'),
            routeName: 'production-plans.index',
            icon: 'clipboard',
        },
        {
            title: 'Permintaan Bahan',
            text: 'Ajukan bahan ke gudang dan pantau status serah terima.',
            href: route('material-requests.index'),
            routeName: 'material-requests.index',
            icon: 'calendar',
        },
        {
            title: 'Realisasi Masak',
            text: 'Catat porsi matang aktual dan evaluasi hasil masakan.',
            href: route('productions.index'),
            routeName: 'productions.index',
            icon: 'check',
        },
    ];

    const weeklyConfig = useMemo<ChartConfiguration<'bar' | 'line'>>(() => {
        const lastIndex = weeklyChart.length - 1;
        const avgActual = weeklyChart.length
            ? weeklyChart.reduce((sum, item) => sum + Number(item.actual), 0) /
              weeklyChart.length
            : 0;

        const dayLabelsPlugin: Plugin<'bar' | 'line'> = {
            id: 'dayLabels',
            afterDraw(chart) {
                const { ctx, chartArea, scales } = chart;
                if (!chartArea || !scales.x) {
                    return;
                }
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'alphabetic';
                weeklyChart.forEach((item, index) => {
                    const x = scales.x.getPixelForValue(index);
                    const isToday = index === lastIndex;
                    ctx.fillStyle = isToday
                        ? CHART_COLORS.primary
                        : CHART_COLORS.ink;
                    ctx.font =
                        "700 13px 'Plus Jakarta Sans', Inter, sans-serif";
                    ctx.fillText(item.label, x, chartArea.bottom + 22);
                    ctx.fillStyle = isToday
                        ? CHART_COLORS.primary
                        : CHART_COLORS.muted;
                    ctx.font = `${isToday ? '600 ' : '400 '}11px Inter, sans-serif`;
                    ctx.fillText(
                        isToday ? 'Hari Ini' : item.date,
                        x,
                        chartArea.bottom + 39,
                    );
                });
                ctx.restore();
            },
        };

        return {
            type: 'bar',
            plugins: [dayLabelsPlugin],
            data: {
                labels: weeklyChart.map((item) => item.label),
                datasets: [
                    {
                        type: 'line',
                        label: 'Tren Realisasi',
                        data: weeklyChart.map((item) => item.actual),
                        borderColor: CHART_COLORS.accentDark,
                        borderWidth: 2.5,
                        cubicInterpolationMode: 'monotone',
                        pointRadius: 0,
                        pointHoverRadius: 0,
                        fill: true,
                        backgroundColor: `${CHART_COLORS.primary}14`,
                        order: 0,
                    },
                    {
                        type: 'line',
                        label: 'Rata-rata Realisasi',
                        data: weeklyChart.map(() => avgActual),
                        borderColor: CHART_COLORS.muted,
                        borderWidth: 1,
                        borderDash: [6, 4],
                        pointRadius: 0,
                        pointHoverRadius: 0,
                        fill: false,
                        order: 0,
                    },
                    {
                        type: 'bar',
                        label: 'Target Porsi',
                        data: weeklyChart.map((item) => item.target),
                        backgroundColor: barGradient(CHART_COLORS.primary),
                        borderRadius: { topLeft: 6, topRight: 6 },
                        borderSkipped: false,
                        barPercentage: 0.9,
                        categoryPercentage: 0.6,
                        maxBarThickness: 16,
                        order: 1,
                    },
                    {
                        type: 'bar',
                        label: 'Realisasi Porsi',
                        data: weeklyChart.map((item) => item.actual),
                        backgroundColor: barGradient(CHART_COLORS.accent),
                        borderRadius: { topLeft: 6, topRight: 6 },
                        borderSkipped: false,
                        barPercentage: 0.9,
                        categoryPercentage: 0.6,
                        maxBarThickness: 16,
                        order: 1,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { bottom: 48 } },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        filter: (item) => item.dataset.type !== 'line',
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
                        ticks: { display: false },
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
                            callback: (val) => formatK(val),
                        },
                    },
                },
            },
        };
    }, [weeklyChart]);

    const progressConfig = useMemo<ChartConfiguration<'doughnut'>>(() => {
        const rate = Math.min(100, Number(completionRate) || 0);
        return {
            type: 'doughnut',
            data: {
                labels: ['Tercapai', 'Sisa'],
                datasets: [
                    {
                        data: [rate, Math.max(0, 100 - rate)],
                        backgroundColor: [
                            CHART_COLORS.accent,
                            CHART_COLORS.canvas,
                        ],
                        borderWidth: 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '75%',
                plugins: {
                    legend: { display: false },
                    tooltip: { enabled: false },
                },
            },
        };
    }, [completionRate]);

    return (
        <ErpLayout title="Dashboard Produksi">
            <PageHeader
                eyebrow="Dashboard Produksi"
                title={`Selamat bekerja, ${userName}`}
                subtitle="Pantau rencana masak, capaian porsi, dan kesiapan bahan hari ini."
                actions={
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="hidden items-center gap-2.5 rounded-full border border-line bg-white px-5 py-2.5 sm:inline-flex">
                            <Icon
                                name="calendar"
                                className="h-4 w-4 text-primary"
                            />
                            <span className="text-label uppercase text-muted">
                                Tanggal operasional
                            </span>
                            <span className="font-display text-body font-semibold text-ink">
                                {todayFormatted}
                            </span>
                        </div>
                        <Button
                            href={route('production-plans.create')}
                            routeName="production-plans.create"
                        >
                            <Icon name="plus" className="h-4 w-4" />
                            <span>Buat Rencana</span>
                        </Button>
                    </div>
                }
            />

            <div className="space-y-6">
                <FlashAlert />

                {/* Kartu metrik */}
                <section
                    className="grid grid-cols-2 gap-4 xl:grid-cols-4"
                    aria-label="Ringkasan produksi"
                >
                    {metrics.map((metric) => (
                        <AppLink
                            key={metric.label}
                            href={metric.href}
                            routeName={metric.routeName}
                            className="rounded-card border border-line bg-white p-5 shadow-card transition hover:border-primary/40 focus:outline-none focus:ring-2 focus:ring-primary/30"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <div className="text-label uppercase text-muted">
                                        {metric.label}
                                    </div>
                                    <div className="mt-2 flex items-baseline gap-1.5">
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
                                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-input bg-info-bg text-primary">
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

                {/* Grafik mingguan + progres hari ini */}
                <section className="grid grid-cols-1 gap-6 xl:grid-cols-3">
                    <Card className="xl:col-span-2">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 className="font-display text-h3 text-ink">
                                    Target vs realisasi
                                </h2>
                                <p className="text-small text-muted">
                                    Porsi target dan porsi matang selama 7 hari
                                    terakhir.
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-4 text-small text-muted">
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-full bg-[#7C5CE0]" />
                                    Target
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-full bg-[#2563EB]" />
                                    Realisasi
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="w-4 border-t-2 border-dashed border-muted" />
                                    Rata-rata realisasi
                                </span>
                            </div>
                        </div>

                        <div className="relative mt-5 h-72">
                            <ChartCanvas
                                config={weeklyConfig}
                                ariaLabel="Grafik batang target dan realisasi porsi 7 hari terakhir"
                            />
                        </div>
                    </Card>

                    <Card>
                        <h2 className="font-display text-h3 text-ink">
                            Progres hari ini
                        </h2>
                        <p className="text-small text-muted">
                            Capaian terhadap target porsi harian.
                        </p>

                        <div className="relative mx-auto my-6 h-48">
                            <ChartCanvas
                                config={progressConfig}
                                ariaLabel="Grafik donat capaian target hari ini"
                            />
                            <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                                <span className="font-display text-h2 text-[#2563EB]">
                                    {RATE_FMT.format(completionRate)}%
                                </span>
                                <span className="text-small text-muted">
                                    Tercapai
                                </span>
                            </div>
                        </div>

                        <dl className="space-y-2">
                            <div className="flex items-center justify-between rounded-input bg-canvas px-4 py-3">
                                <dt className="flex items-center gap-2 text-small text-muted">
                                    <span className="h-2.5 w-2.5 rounded-full bg-[#7C5CE0]" />
                                    Target
                                </dt>
                                <dd className="font-display text-body font-semibold text-ink">
                                    {todayTarget.toLocaleString('id-ID')}{' '}
                                    <span className="font-sans text-small font-normal text-muted">
                                        porsi
                                    </span>
                                </dd>
                            </div>
                            <div className="flex items-center justify-between rounded-input bg-canvas px-4 py-3">
                                <dt className="flex items-center gap-2 text-small text-muted">
                                    <span className="h-2.5 w-2.5 rounded-full bg-[#2563EB]" />
                                    Terealisasi
                                </dt>
                                <dd className="font-display text-body font-semibold text-[#2563EB]">
                                    {todayActual.toLocaleString('id-ID')}{' '}
                                    <span className="font-sans text-small font-normal text-muted">
                                        porsi
                                    </span>
                                </dd>
                            </div>
                        </dl>

                        <div className="mt-4">
                            {todayTarget === 0 ? (
                                <div className="rounded-input bg-canvas p-3 text-center text-small text-muted">
                                    Belum ada target produksi hari ini.
                                </div>
                            ) : todayActual >= todayTarget ? (
                                <div
                                    className="flex items-center justify-center gap-2 rounded-input bg-success-bg p-3 text-small font-medium text-success-text"
                                    role="status"
                                >
                                    <Icon name="check" className="h-4 w-4" />
                                    <span>
                                        Target porsi hari ini terpenuhi.
                                    </span>
                                </div>
                            ) : (
                                <div
                                    className="rounded-input bg-warning-bg p-3 text-center text-small text-warning-text"
                                    role="status"
                                >
                                    Kurang{' '}
                                    <strong>
                                        {(
                                            todayTarget - todayActual
                                        ).toLocaleString('id-ID')}{' '}
                                        porsi
                                    </strong>{' '}
                                    lagi untuk mencapai target.
                                </div>
                            )}
                        </div>
                    </Card>
                </section>

                {/* Tabel rencana aktif */}
                <Card padding={false} className="overflow-hidden">
                    <div className="flex flex-col gap-2 border-b border-line px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="font-display text-h3 text-ink">
                                Rencana produksi aktif
                            </h2>
                            <p className="text-small text-muted">
                                Rencana yang dijadwalkan atau sedang dimasak.
                            </p>
                        </div>
                        <AppLink
                            href={route('production-plans.index')}
                            routeName="production-plans.index"
                            className="text-small font-medium text-primary transition hover:text-primary-dark"
                        >
                            Lihat semua rencana
                        </AppLink>
                    </div>

                    {activePlans.length === 0 ? (
                        <div className="px-6 py-12 text-center">
                            <p className="font-medium text-ink">
                                Belum ada rencana produksi aktif.
                            </p>
                            <p className="mx-auto mt-1 max-w-sm text-small text-muted">
                                Rencana yang dijadwalkan atau sedang dimasak
                                akan muncul di sini.
                            </p>
                            <Button
                                href={route('production-plans.create')}
                                routeName="production-plans.create"
                                className="mt-4"
                            >
                                <Icon name="plus" className="h-4 w-4" />
                                <span>Buat Rencana Baru</span>
                            </Button>
                        </div>
                    ) : (
                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Daftar rencana produksi aktif"
                            className="table-region overflow-x-auto"
                        >
                            <table className="min-w-full text-body">
                                <thead className="bg-primary/5">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            No. Rencana
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Tanggal Masak
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Menu
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Target
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Realisasi
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                        >
                                            Status
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                        >
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white">
                                    {activePlans.map((plan) => {
                                        const tone = STATUS_TONE[
                                            plan.status
                                        ] ?? {
                                            wrap: 'bg-canvas text-muted',
                                            dot: 'bg-muted',
                                            label: plan.status,
                                        };

                                        return (
                                            <tr
                                                key={plan.id}
                                                className="transition hover:bg-primary/5"
                                            >
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <AppLink
                                                        href={route(
                                                            'production-plans.show',
                                                            plan.id,
                                                        )}
                                                        routeName="production-plans.show"
                                                        className="font-medium text-primary transition hover:text-primary-dark"
                                                    >
                                                        {plan.plan_number}
                                                    </AppLink>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-ink">
                                                    {plan.production_date}
                                                </td>
                                                <td className="px-6 py-4">
                                                    <div className="font-medium text-ink">
                                                        {plan.details_count}{' '}
                                                        menu
                                                    </div>
                                                    <div className="max-w-xs truncate text-small text-muted">
                                                        {plan.menu_summary}
                                                    </div>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-right font-medium text-ink">
                                                    {plan.total_planned.toLocaleString(
                                                        'id-ID',
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-right font-medium text-[#2563EB]">
                                                    {plan.total_actual.toLocaleString(
                                                        'id-ID',
                                                    )}
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <span
                                                        className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-label uppercase ${tone.wrap}`}
                                                    >
                                                        <span
                                                            className={`h-1.5 w-1.5 rounded-full ${tone.dot}`}
                                                        />
                                                        {tone.label}
                                                    </span>
                                                </td>
                                                <td className="whitespace-nowrap px-6 py-4 text-right text-small font-medium">
                                                    <AppLink
                                                        href={route(
                                                            'production-plans.show',
                                                            plan.id,
                                                        )}
                                                        routeName="production-plans.show"
                                                        className="text-primary transition hover:text-primary-dark"
                                                    >
                                                        Detail
                                                    </AppLink>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>

                {/* Akses cepat */}
                <section aria-labelledby="akses-cepat">
                    <h2
                        id="akses-cepat"
                        className="font-display text-h3 text-ink"
                    >
                        Akses cepat
                    </h2>
                    <div className="mt-3 grid grid-cols-1 gap-4 md:grid-cols-3">
                        {shortcuts.map((shortcut) => (
                            <AppLink
                                key={shortcut.title}
                                href={shortcut.href}
                                routeName={shortcut.routeName}
                                className="group flex items-start gap-4 rounded-card border border-line bg-white p-5 shadow-card transition hover:border-primary/40 focus:outline-none focus:ring-2 focus:ring-primary/30"
                            >
                                <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-input bg-info-bg text-primary transition group-hover:bg-primary group-hover:text-white">
                                    <Icon
                                        name={shortcut.icon}
                                        className="h-5 w-5"
                                    />
                                </span>
                                <span>
                                    <span className="block font-display text-body font-semibold text-ink group-hover:text-primary">
                                        {shortcut.title}
                                    </span>
                                    <span className="mt-0.5 block text-small text-muted">
                                        {shortcut.text}
                                    </span>
                                </span>
                            </AppLink>
                        ))}
                    </div>
                </section>
            </div>
        </ErpLayout>
    );
}
