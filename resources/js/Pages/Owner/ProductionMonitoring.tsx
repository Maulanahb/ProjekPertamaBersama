import { router, usePage } from '@inertiajs/react';
import AppLink from '@/Components/Navigation/AppLink';
import FilterBar from '@/Components/Tables/FilterBar';
import Pagination from '@/Components/Tables/Pagination';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { MonitoredPlan, ProductionMonitoringProps } from '@/types/reports';

const INDEX = 'owner.production-monitoring.index';
const TITLE = 'Monitoring Capaian Produksi Dapur (Live)';
const PERIODS = {
    today: 'Hari Ini',
    this_week: 'Minggu Ini',
    this_month: 'Bulan Ini',
    all: 'Semua',
};
const STATUS = {
    scheduled: { label: 'Dijadwalkan', variant: 'info' },
    in_progress: { label: 'Sedang Memasak', variant: 'warning' },
    completed: { label: 'Selesai', variant: 'success' },
    cancelled: { label: 'Dibatalkan', variant: 'danger' },
    draft: { label: 'Draft', variant: 'neutral' },
} as const;
const STATUS_TABS = [
    ['', 'Semua'],
    ['scheduled', STATUS.scheduled.label],
    ['in_progress', STATUS.in_progress.label],
    ['completed', STATUS.completed.label],
    ['cancelled', STATUS.cancelled.label],
];

function formatNumber(value: number, digits = 0) {
    return value.toLocaleString('en-US', {
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    });
}

function ProgressBar({ label, percent }: { label: string; percent: number }) {
    const value = Math.max(0, Math.min(100, Math.round(percent)));

    return (
        <div
            role="progressbar"
            aria-label={label}
            aria-valuenow={value}
            aria-valuemin={0}
            aria-valuemax={100}
            className="h-1.5 w-full overflow-hidden rounded-full bg-primary/10"
        >
            <div className="h-full rounded-full bg-primary" style={{ width: `${value}%` }} />
        </div>
    );
}

function MetricHeading({ label, icon, danger }: { label: string; icon: string; danger?: boolean }) {
    return (
        <div className="flex items-start justify-between gap-3">
            <h2 className="text-label uppercase text-muted">{label}</h2>
            <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-input ${danger ? 'bg-danger-bg text-danger-text' : 'bg-info-bg text-primary'}`}>
                <Icon name={icon} />
            </span>
        </div>
    );
}

function Summary({
    totalPlannedPortions, totalActualPortions, scheduledActualPortions,
    earlyRealizedPortions, overallEfficiencyRate, activeBatchCount,
    scheduledBatchCount, inProgressBatchCount, completedBatchCount,
    materialVariance, totalPlannedMaterial, totalActualMaterial,
}: ProductionMonitoringProps) {
    const { auth } = usePage().props;
    const hasTarget = totalPlannedPortions > 0;
    const earlyOnly = !hasTarget && earlyRealizedPortions > 0;
    const displayedPortions = hasTarget ? scheduledActualPortions : earlyOnly ? totalActualPortions : 0;
    const waste = materialVariance > 0;
    const saving = materialVariance < 0;

    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Card padding={false} className="p-5">
                <MetricHeading label="Capaian Porsi Masak" icon="clipboard" />
                <div className="mt-2 flex flex-wrap items-baseline gap-x-2">
                    <span className="font-display text-h1 text-ink">{formatNumber(displayedPortions)}</span>
                    <span className="text-small text-muted">
                        {earlyOnly ? 'Porsi Dimasak (Realisasi Awal)' : `/ ${formatNumber(totalPlannedPortions)} Porsi Target`}
                    </span>
                </div>
                <div className="mt-3">
                    <ProgressBar label="Efisiensi jadwal produksi" percent={overallEfficiencyRate} />
                </div>
                <div className="mt-1.5 flex items-center justify-between text-small text-muted">
                    <span>Efisiensi Jadwal:</span>
                    <span className="font-medium text-primary">{overallEfficiencyRate}%</span>
                </div>
                {earlyRealizedPortions > 0 && (
                    <p className="mt-1 text-[11px] text-muted">
                        {hasTarget
                            ? `Total dimasak periode ini: ${formatNumber(totalActualPortions)} porsi (+${formatNumber(earlyRealizedPortions)} realisasi awal jadwal lain).`
                            : `Target jadwal periode 0 porsi; ${formatNumber(earlyRealizedPortions)} porsi berasal dari jadwal tanggal lain.`}
                    </p>
                )}
            </Card>
            <Card padding={false} className="p-5">
                <MetricHeading label="Batch Produksi Aktif" icon="clock" />
                <div className="mt-2 flex flex-wrap items-baseline gap-x-2">
                    <span className="font-display text-h1 text-ink">{activeBatchCount}</span>
                    <span className="text-small text-muted">
                        Batch Aktif ({scheduledBatchCount} Dijadwalkan · {inProgressBatchCount} Dimasak)
                    </span>
                </div>
                <div className="mt-4 flex items-center justify-between text-small text-muted">
                    <span>Batch Selesai:</span>
                    <span className="font-medium text-primary">{completedBatchCount} Batch</span>
                </div>
            </Card>
            <Card padding={false} className="p-5">
                <MetricHeading label="Efisiensi Bahan Riil" icon="package" danger={waste} />
                <div className={`mt-2 flex flex-wrap items-baseline gap-x-2 ${waste ? 'text-danger-text' : saving ? 'text-primary' : 'text-ink'}`}>
                    <span className="font-display text-h1">
                        {waste && '+'}{formatNumber(Math.abs(materialVariance), 2)}
                    </span>
                    <span className="text-small font-medium">
                        {waste ? 'Unit Selisih Boros' : saving ? 'Unit Lebih Hemat' : 'Sesuai Resep Standar'}
                    </span>
                </div>
                <div className="mt-4 flex items-center justify-between text-small text-muted">
                    <span>Target: {formatNumber(totalPlannedMaterial, 1)}</span>
                    <span>Riil: {formatNumber(totalActualMaterial, 1)}</span>
                </div>
            </Card>
            <Card padding={false} className="flex flex-col justify-between p-5">
                <div>
                    <h2 className="text-label uppercase text-muted">Layanan Terkait</h2>
                    <p className="mt-1 text-small text-muted">Laporan resmi siap cetak &amp; evaluasi standar gizi menu katering.</p>
                </div>
                <div className="mt-3 flex flex-col gap-2">
                    <AppLink
                        href={route('owner.reports.production')}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-primary/20 bg-primary/10 px-3.5 py-1.5 text-center text-xs font-medium text-primary hover:bg-primary/15"
                    >
                        <Icon name="printer" className="h-4 w-4 shrink-0" />
                        Cetak Laporan Produksi
                    </AppLink>
                    {auth.user?.role === 'owner' && (
                        <Button variant="outline" size="sm" href={route('owner.nutrition.index')} routeName="owner.nutrition.index" className="min-h-11">
                            <Icon name="heart" className="h-4 w-4 shrink-0" />
                            Evaluasi Kepatuhan Gizi
                        </Button>
                    )}
                </div>
            </Card>
        </div>
    );
}

function MaterialEfficiency({ plan }: { plan: MonitoredPlan }) {
    if (!plan.usages_count) {
        return <span className="text-small italic text-muted">Belum Dicatat</span>;
    }

    const variance = plan.material_variance;
    return (
        <>
            <div className="flex flex-wrap items-center gap-1.5">
                {variance < 0 ? (
                    <Badge variant="success">Hemat {formatNumber(-variance, 2)} Unit</Badge>
                ) : variance > 0 ? (
                    <Badge variant="danger">Boros +{formatNumber(variance, 2)} Unit</Badge>
                ) : (
                    <Badge variant="neutral">Presisi Sesuai Resep</Badge>
                )}
                {plan.needs_review && <Badge variant="warning">Perlu Ditinjau</Badge>}
            </div>
            <div className="mt-1 text-small text-muted">{plan.usages_count} Jenis Bahan Dicatat</div>
        </>
    );
}

function PlanRow({ plan }: { plan: MonitoredPlan }) {
    const status = STATUS[plan.status];
    const progress = plan.planned_portions > 0
        ? Math.round((plan.actual_portions / plan.planned_portions) * 100)
        : 0;

    return (
        <tr className="align-top transition hover:bg-primary/5">
            <td className="whitespace-nowrap px-6 py-4">
                <div className="font-medium text-ink">{plan.plan_number}</div>
                {plan.order_number ? (
                    <div className="mt-0.5 text-small text-muted">
                        Order: <span className="font-medium text-ink">{plan.order_number}</span>
                        {plan.customer_name && <span className="block max-w-xs truncate">{plan.customer_name}</span>}
                    </div>
                ) : (
                    <span className="text-small italic text-muted">Rencana Reguler Mandiri</span>
                )}
            </td>
            <td className="whitespace-nowrap px-6 py-4">
                <div className="font-medium text-ink">{plan.production_date_formatted ?? '-'}</div>
                <div className="mt-0.5 text-small text-muted">Dibuat: {plan.plan_date_formatted ?? '-'}</div>
            </td>
            <td className="min-w-80 px-6 py-4">
                <div className="max-w-md space-y-2.5">
                    {plan.details.map(({ id, name, actual_quantity: actual, planned_quantity: planned }) => (
                        <div key={id}>
                            <div className="mb-1 flex justify-between gap-3 text-small">
                                <span className="font-medium text-ink">{name}</span>
                                <span className="shrink-0 text-muted">
                                    {formatNumber(actual)} / {formatNumber(planned)} porsi
                                </span>
                            </div>
                            <ProgressBar
                                label={`Capaian porsi ${name} untuk batch ${plan.plan_number}`}
                                percent={planned > 0 ? (actual / planned) * 100 : 0}
                            />
                        </div>
                    ))}
                    <div className="flex justify-between gap-3 border-t border-line pt-2 text-small font-medium text-primary">
                        <span>Total Realisasi:</span>
                        <span>{formatNumber(plan.actual_portions)} / {formatNumber(plan.planned_portions)} Porsi ({progress}%)</span>
                    </div>
                </div>
            </td>
            <td className="whitespace-nowrap px-6 py-4">
                <Badge variant={status.variant}>
                    <span className="h-1.5 w-1.5 rounded-full bg-current" />
                    {plan.status === 'completed' ? 'Selesai (Completed)' : status.label}
                </Badge>
            </td>
            <td className="whitespace-nowrap px-6 py-4">
                <MaterialEfficiency plan={plan} />
            </td>
            <td className="whitespace-nowrap px-6 py-4 text-right text-small font-medium">
                <div className="flex items-center justify-end gap-3">
                    <AppLink
                        href={route('production-plans.ingredients', plan.id)}
                        target="_blank"
                        rel="noopener noreferrer"
                        title="Lihat Lembar Kerja Resep Dapur"
                        className="text-primary transition hover:text-primary-dark"
                    >
                        Lembar Resep
                    </AppLink>
                    <AppLink
                        href={route('production-plans.material-usages.show', plan.id)}
                        routeName="production-plans.material-usages.show"
                        title="Lihat Rincian Pemakaian Bahan Riil"
                        className="text-primary transition hover:text-primary-dark"
                    >
                        Pemakaian Bahan
                    </AppLink>
                </div>
            </td>
        </tr>
    );
}

export default function ProductionMonitoring(props: ProductionMonitoringProps) {
    const { period, currentStatus, currentSearch, plans } = props;
    const activeStatus = currentStatus && currentStatus !== 'all' ? currentStatus : '';
    const hasFilter = currentSearch !== '' || activeStatus !== '' || period !== 'today';

    function filters(nextPeriod: string, status: string, search: string) {
        return {
            period: nextPeriod,
            ...(status && { status }),
            ...(search && { search }),
        };
    }

    const tabs = STATUS_TABS.map(([value, label]) => ({
        label,
        href: route(INDEX, filters(period, value, currentSearch)),
        routeName: INDEX,
        active: activeStatus === value,
        count: activeStatus === value ? plans.total : undefined,
    }));

    return (
        <ErpLayout title={TITLE}>
            <PageHeader
                eyebrow="PEMANTAUAN PRODUKSI"
                title={TITLE}
                subtitle="Pemantauan realtime porsi hidangan matang, efisiensi realisasi dapur, dan komparasi pemakaian bahan baku riil."
                actions={
                    <nav className="flex flex-wrap items-center gap-1 rounded-2xl border border-line bg-white p-1 sm:rounded-full" aria-label="Periode waktu">
                        {Object.entries(PERIODS).map(([key, label]) => (
                            <AppLink
                                key={key}
                                href={route(INDEX, filters(key, activeStatus, currentSearch))}
                                routeName={INDEX}
                                aria-current={period === key ? 'page' : undefined}
                                className={`whitespace-nowrap rounded-full px-4 py-2.5 text-small font-medium transition ${period === key ? 'bg-primary text-white shadow-card' : 'text-ink hover:bg-primary/10'}`}
                            >
                                {label}
                            </AppLink>
                        ))}
                    </nav>
                }
            />
            <div className="space-y-6">
                <Summary {...props} />
                <div className="[&_nav]:flex-wrap [&_nav]:lg:max-w-[70%]">
                    <FilterBar
                        search={currentSearch}
                        placeholder="Cari nomor batch / pesanan, contoh: PP-20261015-0001"
                        tabs={tabs}
                        onSearchSubmit={(value) => router.get(route(INDEX), filters(period, activeStatus, value.trim()), { preserveScroll: true })}
                    >
                        {hasFilter && (
                            <AppLink href={route(INDEX)} routeName={INDEX} className="text-small font-medium text-primary hover:text-primary-dark">
                                Reset filter
                            </AppLink>
                        )}
                    </FilterBar>
                </div>
                <Card padding={false} className="overflow-hidden">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-6 py-4">
                        <div>
                            <h2 className="font-display text-h3 text-ink">Daftar Pemantauan Batch Produksi Dapur</h2>
                            <p className="mt-0.5 text-small text-muted">
                                Memantau kemajuan porsi masakan dan selisih bahan riil dapur secara transparan.
                            </p>
                        </div>
                        <span className="text-small font-medium text-muted">
                            Menampilkan {plans.from ?? 0}-{plans.to ?? 0} dari {plans.total} Rencana
                        </span>
                    </div>
                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Daftar pemantauan batch produksi dapur"
                        className="table-region overflow-x-auto"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5 text-left text-label uppercase text-muted">
                                <tr>
                                    <th scope="col" className="px-6 py-3.5">Nomor Batch &amp; Referensi</th>
                                    <th scope="col" className="px-6 py-3.5">Jadwal Masak</th>
                                    <th scope="col" className="px-6 py-3.5">Hidangan &amp; Capaian Porsi</th>
                                    <th scope="col" className="px-6 py-3.5">Status Dapur</th>
                                    <th scope="col" className="px-6 py-3.5">Efisiensi Bahan Riil</th>
                                    <th scope="col" className="px-6 py-3.5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {plans.data.map((plan) => <PlanRow key={plan.id} plan={plan} />)}
                                {plans.data.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="px-6 py-12 text-center text-muted">
                                            <Icon name="clipboard" className="mx-auto mb-3 h-10 w-10 text-muted/50" />
                                            <p className="font-medium text-ink">Tidak ada data produksi untuk kriteria ini</p>
                                            <p className="mt-1 text-small">Coba ubah filter periode waktu atau status di atas.</p>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <Pagination paginated={plans} />
                </Card>
            </div>
        </ErpLayout>
    );
}
