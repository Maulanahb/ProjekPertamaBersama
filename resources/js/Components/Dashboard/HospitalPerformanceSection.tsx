import type { ChartConfiguration } from 'chart.js';
import { useMemo, useRef, type KeyboardEvent } from 'react';
import {
    ReportDetails,
    TAX_STATUS_NOTICE,
    formatInvoiceAdjustment,
    getHospitalAllocations,
    type ReportDetailSection,
} from '@/Components/Analytics/OwnerFinancialReportPanel';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import { formatPercent, formatRupiah } from '@/lib/units';
import type { OwnerFinancialReport, OwnerReportHospitalRow } from '@/types/ptmas';
import {
    formatCompactRp,
    shortHospitalLabel,
    type HospitalRevenueRow,
} from './types';

export function HospitalMarginBadge({
    complete,
    pct,
}: {
    complete: boolean;
    pct: number | null;
}) {
    if (!complete) {
        return <Badge variant="warning">Biaya belum lengkap</Badge>;
    }
    if (pct === null) {
        return <Badge variant="neutral">Tidak tersedia</Badge>;
    }
    if (pct < 0) {
        return <Badge variant="danger">{`Merugi (${formatPercent(pct)})`}</Badge>;
    }
    if (pct === 0) {
        return <Badge variant="warning">0%</Badge>;
    }
    return (
        <span className={`inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-semibold tabular-nums ${
            pct < 10
                ? 'bg-danger-bg text-danger-text'
                : pct < 15
                  ? 'bg-warning-bg text-warning-text'
                  : 'bg-pine-dark text-lime-soft'
        }`}>
            {formatPercent(pct)}
        </span>
    );
}

interface HospitalPerformanceSectionProps {
    period: string;
    periodLabel: string;
    ownerReport: OwnerFinancialReport | null | undefined;
    revenueByHospital: HospitalRevenueRow[];
    selectedHospitalId: number | null;
    hospitalDetailTab: ReportDetailSection;
    onSelectHospital: (
        hospital: OwnerReportHospitalRow | null,
        opts?: { toggle?: boolean; scroll?: boolean },
    ) => void;
    onChangeDetailTab: (tab: ReportDetailSection) => void;
    showChart?: boolean;
}

const DETAIL_TABS: ReadonlyArray<{ key: ReportDetailSection; label: (h: OwnerReportHospitalRow, allocCount: number) => string }> = [
    { key: 'items', label: (h) => `Rincian Barang (${h.items.length})` },
    { key: 'notas', label: (h) => `Jejak Nota (${h.notas.length})` },
    {
        key: 'sources',
        label: (h, allocCount) =>
            `Sumber Beli & Koreksi (${allocCount + (h.purchase_sources?.length ?? 0) + (h.invoice_corrections?.length ?? 0)})`,
    },
];

export default function HospitalPerformanceSection({
    period,
    periodLabel,
    ownerReport,
    revenueByHospital,
    selectedHospitalId,
    hospitalDetailTab,
    onSelectHospital,
    onChangeDetailTab,
    showChart = false,
}: HospitalPerformanceSectionProps) {
    const panelRef = useRef<HTMLElement | null>(null);
    const tabRefs = useRef<Partial<Record<ReportDetailSection, HTMLButtonElement | null>>>({});

    const hospitalRows = ownerReport?.by_hospital ?? [];
    const selectedHospital = useMemo(
        () => hospitalRows.find((row) => row.customer_id === selectedHospitalId) ?? null,
        [hospitalRows, selectedHospitalId],
    );
    const selectedAllocations = useMemo(
        () =>
            selectedHospital && ownerReport
                ? getHospitalAllocations(selectedHospital, ownerReport.by_item)
                : [],
        [selectedHospital, ownerReport],
    );
    const selectedCorrection = selectedHospital
        ? formatInvoiceAdjustment(selectedHospital.invoice_adjustment)
        : null;

    const hospitalMarginBarConfig = useMemo<ChartConfiguration<'bar'>>(
        () => ({
            type: 'bar',
            data: {
                labels: revenueByHospital.map((rs) =>
                    shortHospitalLabel(rs.customer_name, rs.city ?? ''),
                ),
                datasets: [
                    {
                        label: 'Omzet Kontrak',
                        data: revenueByHospital.map((rs) => rs.revenue ?? rs.total_revenue ?? 0),
                        backgroundColor: '#93000B',
                        borderRadius: 6,
                    },
                    {
                        label: 'Estimasi HPP',
                        data: revenueByHospital.map((rs) =>
                            rs.is_cost_complete === false ? null : (rs.cogs ?? null),
                        ),
                        backgroundColor: '#9CA3AF',
                        borderRadius: 6,
                    },
                    {
                        label: 'Estimasi Laba Kotor',
                        data: revenueByHospital.map((rs) =>
                            rs.is_cost_complete === false ? null : (rs.margin ?? null),
                        ),
                        backgroundColor: '#15803D',
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                onHover: (event, elements) => {
                    const target = event?.native?.target as HTMLElement | null;
                    if (target) {
                        target.style.cursor = elements.length ? 'pointer' : 'default';
                    }
                },
                plugins: {
                    legend: {
                        position: 'bottom',
                        align: 'start',
                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 8,
                            boxHeight: 8,
                            padding: 16,
                            color: '#5B666E',
                        },
                    },
                    tooltip: {
                        backgroundColor: 'rgba(17, 24, 28, 0.94)',
                        titleColor: '#FFFFFF',
                        bodyColor: '#F3F4F6',
                        borderColor: 'rgba(255, 255, 255, 0.14)',
                        borderWidth: 1,
                        padding: 10,
                        cornerRadius: 10,
                        boxPadding: 5,
                        callbacks: {
                            label: (ctx) =>
                                `${ctx.dataset.label}: ${formatRupiah(Number(ctx.parsed.y ?? 0))}`,
                        },
                    },
                },
                scales: {
                    x: {
                        title: {
                            display: true,
                            text: 'Rumah Sakit',
                            color: '#5B666E',
                            font: { size: 12, weight: 600 },
                        },
                        ticks: { color: '#5B666E', font: { size: 12 } },
                        grid: { display: false },
                    },
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Nominal (Rp)',
                            color: '#5B666E',
                            font: { size: 12, weight: 600 },
                        },
                        ticks: {
                            color: '#5B666E',
                            font: { size: 12 },
                            callback: (val) => formatCompactRp(Number(val)),
                        },
                        grid: { color: 'rgba(230, 232, 235, 0.9)' },
                    },
                },
            },
        }),
        [revenueByHospital],
    );

    const handleCardSelect = (rs: OwnerReportHospitalRow) => {
        const willOpen = selectedHospitalId !== rs.customer_id;
        onSelectHospital(rs, { toggle: true, scroll: true });
        if (willOpen && typeof window !== 'undefined') {
            window.requestAnimationFrame(() => {
                panelRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        }
    };

    const handleDetailTabKeyDown = (
        event: KeyboardEvent<HTMLButtonElement>,
        index: number,
    ) => {
        let nextIndex: number | null = null;
        if (event.key === 'ArrowRight') {
            nextIndex = (index + 1) % DETAIL_TABS.length;
        } else if (event.key === 'ArrowLeft') {
            nextIndex = (index - 1 + DETAIL_TABS.length) % DETAIL_TABS.length;
        } else if (event.key === 'Home') {
            nextIndex = 0;
        } else if (event.key === 'End') {
            nextIndex = DETAIL_TABS.length - 1;
        }
        if (nextIndex !== null) {
            event.preventDefault();
            const target = DETAIL_TABS[nextIndex].key;
            onChangeDetailTab(target);
            tabRefs.current[target]?.focus();
        }
    };

    return (
        <section aria-label={`Performa per Rumah Sakit ${periodLabel}`} className="bento-card mb-6 min-w-0 p-4 sm:p-5">
            <div className="mb-4 flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <h2 className="text-base font-semibold tracking-tight text-ink">
                        Performa per Rumah Sakit
                    </h2>
                    <p className="mt-0.5 text-xs text-muted">
                        Pilih rumah sakit untuk menelusuri penjualan barang, PO, nota, pembelian sumber, dan koreksi invoice.
                    </p>
                </div>
                <span className="inline-flex items-center rounded-full bg-lime-pill px-2.5 py-0.5 text-xs font-semibold text-lime-ink tabular-nums">
                    {`${hospitalRows.length} RS bertransaksi`}
                </span>
            </div>

            {showChart && revenueByHospital.length > 0 && (
                <div className="mb-5 border-b border-line pb-5">
                    <p className="mb-2 text-xs font-semibold text-muted">
                        {`Perbandingan Omzet, HPP & Laba Kotor · ${periodLabel}`}
                    </p>
                    <div className="relative h-[280px] w-full min-w-0 overflow-hidden">
                        <ChartCanvas
                            config={hospitalMarginBarConfig}
                            ariaLabel="Grafik batang perbandingan omzet, HPP, dan estimasi laba kotor per rumah sakit"
                        />
                    </div>
                </div>
            )}

            {hospitalRows.length === 0 ? (
                <p className="rounded-xl border border-dashed border-line p-6 text-center text-xs text-muted">
                    {`Belum ada pengiriman rumah sakit pada periode ${periodLabel}.`}
                </p>
            ) : (
                <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
                    {hospitalRows.map((rs) => {
                        const isSelected = selectedHospitalId === rs.customer_id;
                        const adjustmentText = formatInvoiceAdjustment(rs.invoice_adjustment);

                        return (
                            <button
                                key={rs.customer_id}
                                type="button"
                                aria-expanded={isSelected}
                                onClick={() => handleCardSelect(rs)}
                                className={`flex w-full min-w-0 flex-col justify-between rounded-2xl border p-4 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage-teal/50 ${
                                    isSelected
                                        ? 'border-pine-dark bg-lime-tint ring-2 ring-pine-dark/15'
                                        : 'border-lime-soft/70 bg-lime-tint hover:bg-[#E2F5C6]'
                                }`}
                            >
                                <div className="flex w-full min-w-0 flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0 flex-1">
                                        <p className="break-words text-sm font-semibold text-ink">
                                            {rs.customer_name}
                                        </p>
                                        <p className="mt-0.5 break-words text-xs text-muted">
                                            {`${rs.city || '-'} · ${rs.orders_count} pengiriman`}
                                        </p>
                                    </div>
                                    <HospitalMarginBadge
                                        complete={rs.is_cost_complete}
                                        pct={rs.estimated_gross_margin_pct}
                                    />
                                </div>

                                <div className="mt-4 flex w-full min-w-0 flex-wrap items-baseline justify-between gap-2 border-t border-line/70 pt-3 text-xs tabular-nums">
                                    <div className="min-w-0">
                                        <span className="block text-xs text-muted">
                                            {adjustmentText ? 'Omzet Terkoreksi' : 'Omzet'}
                                        </span>
                                        <span className="break-words text-sm font-bold text-ink">
                                            {formatRupiah(rs.revenue)}
                                        </span>
                                        {adjustmentText && (
                                            <span className="block break-words text-xs text-muted">
                                                {`Bruto ${formatRupiah(rs.gross_revenue ?? rs.revenue - (rs.invoice_adjustment ?? 0))} · Koreksi ${adjustmentText}`}
                                            </span>
                                        )}
                                    </div>
                                    <div className="min-w-0 text-left sm:text-right">
                                        <span className="block text-xs text-muted">
                                            Est. Laba Kotor
                                        </span>
                                        <span className="break-words font-semibold text-ink">
                                            {!rs.is_cost_complete
                                                ? 'Belum lengkap'
                                                : rs.estimated_gross_profit === null
                                                  ? 'Tidak tersedia'
                                                  : formatRupiah(rs.estimated_gross_profit)}
                                        </span>
                                    </div>
                                </div>

                                <div className="mt-2.5 flex w-full items-center justify-between border-t border-lime-soft/50 pt-2 text-xs font-medium">
                                    <span className={isSelected ? 'text-pine-dark' : 'text-muted'}>
                                        {isSelected ? 'Detail sedang dibuka' : 'Lihat detail di bawah'}
                                    </span>
                                    <Icon
                                        name={isSelected ? 'chevron-down' : 'chevron-right'}
                                        className={`h-3.5 w-3.5 ${isSelected ? 'text-pine-dark' : 'text-muted'}`}
                                    />
                                </div>
                            </button>
                        );
                    })}
                </div>
            )}

            {selectedHospital && (
                <section
                    ref={panelRef}
                    data-hospital-inline-panel="true"
                    aria-label={`Rincian ${selectedHospital.customer_name}`}
                    className="mt-5 rounded-xl border border-line bg-white p-4 sm:p-5"
                >
                    <div className="flex flex-wrap items-start justify-between gap-3 border-b border-line pb-4">
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <h3 className="text-base font-semibold text-ink">
                                    {`${selectedHospital.customer_name} · ${periodLabel}`}
                                </h3>
                                <HospitalMarginBadge
                                    complete={selectedHospital.is_cost_complete}
                                    pct={selectedHospital.estimated_gross_margin_pct}
                                />
                            </div>
                            <p className="mt-1 text-xs text-muted">
                                {`${selectedHospital.orders_count} pengiriman pada ${periodLabel} dengan `}
                                {selectedCorrection
                                    ? `omzet terkoreksi ${formatRupiah(selectedHospital.revenue)} (bruto ${formatRupiah(selectedHospital.gross_revenue ?? selectedHospital.revenue - (selectedHospital.invoice_adjustment ?? 0))}, koreksi ${selectedCorrection}).`
                                    : `omzet ${formatRupiah(selectedHospital.revenue)}.`}
                                {!selectedHospital.is_cost_complete &&
                                    ` Biaya belum lengkap untuk ${selectedHospital.incomplete_lines_count} baris.`}
                                {` ${TAX_STATUS_NOTICE}`}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                href={`/monthly-invoices?customer_id=${selectedHospital.customer_id}&billing_period=${period}`}
                                routeName="monthly-invoices.index"
                            >
                                Buka Invoice RS
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => onSelectHospital(null)}
                            >
                                Tutup Detail
                            </Button>
                        </div>
                    </div>

                    <dl className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-lg bg-surface-low/70 p-3.5">
                            <dt className="text-xs font-medium uppercase tracking-wider text-muted">
                                {selectedCorrection ? 'Omzet Terkoreksi' : 'Omzet RS'}
                            </dt>
                            <dd className="mt-1.5 text-lg font-bold text-primary tabular-nums">
                                {formatRupiah(selectedHospital.revenue)}
                            </dd>
                            <dd className="mt-0.5 text-xs text-muted tabular-nums">
                                {selectedCorrection
                                    ? `Bruto ${formatRupiah(selectedHospital.gross_revenue ?? selectedHospital.revenue - (selectedHospital.invoice_adjustment ?? 0))} · ${selectedCorrection}`
                                    : `${selectedHospital.orders_count} pengiriman selesai`}
                            </dd>
                        </div>
                        <div className="rounded-lg bg-surface-low/70 p-3.5">
                            <dt className="text-xs font-medium uppercase tracking-wider text-muted">
                                Estimasi HPP RS
                            </dt>
                            <dd className="mt-1.5 text-lg font-bold text-ink tabular-nums">
                                {selectedHospital.is_cost_complete && selectedHospital.estimated_cogs !== null
                                    ? formatRupiah(selectedHospital.estimated_cogs)
                                    : 'Belum lengkap'}
                            </dd>
                            <dd className="mt-0.5 text-xs text-muted">
                                {selectedHospital.is_cost_complete
                                    ? 'Alokasi fisik & nota beli'
                                    : `${selectedHospital.incomplete_lines_count} baris tanpa harga beli`}
                            </dd>
                        </div>
                        <div className="rounded-lg bg-surface-low/70 p-3.5">
                            <dt className="text-xs font-medium uppercase tracking-wider text-muted">
                                Est. Laba Kotor RS
                            </dt>
                            <dd
                                className={`mt-1.5 text-lg font-bold tabular-nums ${
                                    selectedHospital.estimated_gross_profit !== null &&
                                    selectedHospital.estimated_gross_profit < 0
                                        ? 'text-danger-text'
                                        : 'text-mas-green-dark'
                                }`}
                            >
                                {selectedHospital.is_cost_complete &&
                                selectedHospital.estimated_gross_profit !== null
                                    ? formatRupiah(selectedHospital.estimated_gross_profit)
                                    : 'Belum lengkap'}
                            </dd>
                            <dd className="mt-0.5 text-xs text-muted tabular-nums">
                                {selectedHospital.is_cost_complete &&
                                selectedHospital.estimated_gross_margin_pct !== null
                                    ? `Margin kotor ${formatPercent(selectedHospital.estimated_gross_margin_pct)}`
                                    : 'Menunggu kelengkapan HPP'}
                            </dd>
                        </div>
                        <div className="rounded-lg bg-surface-low/70 p-3.5">
                            <dt className="text-xs font-medium uppercase tracking-wider text-muted">
                                Cakupan Dokumen
                            </dt>
                            <dd className="mt-1.5 text-lg font-bold text-ink tabular-nums">
                                {`${selectedHospital.items.length} barang`}
                            </dd>
                            <dd className="mt-0.5 text-xs text-muted tabular-nums">
                                {`${selectedHospital.notas.length} nota · ${selectedAllocations.length} sumber beli`}
                            </dd>
                        </div>
                    </dl>

                    <div className="mt-5 border-b border-line">
                        <div
                            role="tablist"
                            aria-label="Bagian rincian rumah sakit"
                            className="flex flex-nowrap gap-1 overflow-x-auto [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                        >
                            {DETAIL_TABS.map((tab, idx) => {
                                const selected = hospitalDetailTab === tab.key;
                                return (
                                    <button
                                        key={tab.key}
                                        ref={(el) => {
                                            tabRefs.current[tab.key] = el;
                                        }}
                                        id={`hospital-detail-tab-${tab.key}`}
                                        role="tab"
                                        type="button"
                                        aria-selected={selected}
                                        aria-controls={selected ? `hospital-detail-panel-${tab.key}` : undefined}
                                        tabIndex={selected ? 0 : -1}
                                        onClick={() => onChangeDetailTab(tab.key)}
                                        onKeyDown={(event) => handleDetailTabKeyDown(event, idx)}
                                        className="relative shrink-0 whitespace-nowrap px-3.5 py-2.5 text-xs font-semibold text-muted transition-colors duration-150 hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-secondary/50 aria-selected:text-primary after:absolute after:inset-x-0 after:bottom-0 after:border-b-2 after:border-transparent aria-selected:after:border-primary"
                                    >
                                        {tab.label(selectedHospital, selectedAllocations.length)}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    <div
                        id={`hospital-detail-panel-${hospitalDetailTab}`}
                        role="tabpanel"
                        aria-labelledby={`hospital-detail-tab-${hospitalDetailTab}`}
                    >
                        <ReportDetails
                            row={selectedHospital}
                            hospitalAllocations={selectedAllocations}
                            sections={[hospitalDetailTab]}
                            showSpacingTop={false}
                        />
                    </div>
                </section>
            )}
        </section>
    );
}
