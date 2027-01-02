import type { ChartConfiguration } from 'chart.js';
import { useId, useMemo, useState, type KeyboardEvent } from 'react';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import { FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import {
    formatCompactDate,
    formatCompactDateTime,
    formatDecimal,
    formatRupiah,
} from '@/lib/units';
import type {
    PreviousMonthPurchaseReferenceItem,
} from '@/types/ptmas';
import type { CatalogItem } from './ImportPreviewPanel';
import {
    addDaysIso,
    dailyPriceSeries,
    dayIndexFromStart,
    diffDaysInclusive,
    formatRangeLabel,
    formatShortAxisDate,
    groupMarketNotes,
    previewPreviousCalendarMonth,
} from './referenceUtils';

export { previewPreviousCalendarMonth };

interface PurchaseReferencePanelProps {
    catalog: CatalogItem[];
    itemsById: Record<number, PreviousMonthPurchaseReferenceItem>;
    refWindow: { start: string; end: string; label: string } | null;
    hasUnappliedRange: boolean;
}

const CHART_SKU_LIMIT = 6;
const MAX_SELECT_SKUS = 100;

function formatPrice(value: number | null): string {
    return value === null ? 'Belum tersedia' : formatRupiah(value);
}

export function ReferenceTransactionsDialog({
    item,
    periodLabel,
    referenceStart,
    referenceEnd,
}: {
    item: PreviousMonthPurchaseReferenceItem;
    periodLabel: string;
    referenceStart: string;
    referenceEnd: string;
}) {
    const tableCaptionId = useId();
    const multiPriceDateSet = useMemo(
        () => new Set(item.multi_price_dates),
        [item.multi_price_dates],
    );
    const totalDays = Math.max(1, diffDaysInclusive(referenceStart, referenceEnd));
    const crossesYear = referenceStart.slice(0, 4) !== referenceEnd.slice(0, 4);

    const comparablePoints = useMemo(
        () =>
            item.transactions
                .filter((tx) => tx.comparable && tx.normalized_unit_price !== null)
                .map((tx) => {
                    const txDate = tx.purchase_date ?? tx.receipt_date;
                    return {
                        isoDate: txDate,
                        x: dayIndexFromStart(txDate, referenceStart),
                        price: tx.normalized_unit_price as number,
                        receiptNumber: tx.receipt_number,
                        supplierName: tx.supplier_name,
                        quantity: tx.quantity,
                        unit: tx.unit,
                        isMultiPrice: multiPriceDateSet.has(txDate),
                    };
                })
                .filter((pt) => Number.isFinite(pt.x) && pt.x >= 0 && pt.x < totalDays)
                .sort((a, b) => a.x - b.x),
        [item.transactions, multiPriceDateSet, referenceStart, totalDays],
    );

    const noteGroups = useMemo(() => groupMarketNotes(item.market_notes), [item.market_notes]);
    const noteChartPoints = useMemo(
        () =>
            noteGroups
                .filter((grp) => grp.unit.trim().toLowerCase() === item.unit.trim().toLowerCase())
                .map((grp) => ({
                    isoDate: grp.date,
                    x: dayIndexFromStart(grp.date, referenceStart),
                    price: grp.active.price,
                    unit: grp.unit,
                    changedBy: grp.active.changed_by,
                }))
                .filter((pt) => Number.isFinite(pt.x) && pt.x >= 0 && pt.x < totalDays)
                .sort((a, b) => a.x - b.x),
        [noteGroups, referenceStart, totalDays, item.unit],
    );

    const dailyAvgByDate = useMemo(
        () =>
            new Map(
                item.daily_trend.map((entry) => [entry.date, entry.weighted_avg_buy_price]),
            ),
        [item.daily_trend],
    );

    const dailyTrendConfig = useMemo<ChartConfiguration<'line'>>(() => {
        const minPrice = [
            ...comparablePoints.map((pt) => pt.price),
            ...noteChartPoints.map((pt) => pt.price),
        ].reduce((acc, val) => Math.min(acc, val), Number.POSITIVE_INFINITY);

        const datasets: ChartConfiguration<'line'>['data']['datasets'] = [
            {
                label: `Harga transaksi sebanding (per ${item.unit})`,
                data: comparablePoints.map((pt) => ({ x: pt.x, y: pt.price })),
                showLine: false,
                pointRadius: 5,
                pointHoverRadius: 7,
                pointHitRadius: 12,
                pointBorderWidth: 1.5,
                pointBackgroundColor: comparablePoints.map((pt) =>
                    pt.isMultiPrice ? '#B45309' : '#B91C1C',
                ),
                pointBorderColor: comparablePoints.map((pt) =>
                    pt.isMultiPrice ? '#78350F' : '#FFFFFF',
                ),
            },
        ];

        if (item.daily_trend.length > 1) {
            datasets.push({
                label: 'Rata-rata tertimbang harian',
                data: dailyPriceSeries(item.daily_trend, referenceStart) as Array<{ x: number; y: number }>,
                spanGaps: false,
                borderColor: '#64748B',
                borderWidth: 1.5,
                borderDash: [4, 3],
                pointRadius: 0,
                pointHoverRadius: 0,
                pointHitRadius: 0,
                tension: 0,
                fill: false,
            });
        }

        if (noteChartPoints.length > 0) {
            datasets.push({
                label: 'Catatan pasar manual (terpisah)',
                data: noteChartPoints.map((pt) => ({ x: pt.x, y: pt.price })),
                showLine: false,
                pointStyle: 'triangle',
                pointRadius: 6,
                pointHoverRadius: 8,
                pointHitRadius: 12,
                pointBorderWidth: 1.5,
                pointBackgroundColor: '#15803D',
                pointBorderColor: '#FFFFFF',
            });
        }

        return {
            type: 'line',
            data: { datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'nearest', intersect: true },
                plugins: {
                    legend: {
                        position: 'bottom',
                        align: 'start',
                        labels: {
                            usePointStyle: true,
                            boxWidth: 8,
                            boxHeight: 8,
                            padding: 12,
                            color: '#5B666E',
                        },
                    },
                    tooltip: {
                        filter: (tooltipItem) => {
                            const ds = tooltipItem.dataset.label ?? '';
                            return !ds.startsWith('Rata-rata tertimbang');
                        },
                        callbacks: {
                            title: (items) => {
                                const first = items[0];
                                if (!first) {
                                    return '';
                                }
                                if ((first.dataset.label ?? '').startsWith('Catatan pasar')) {
                                    const note = noteChartPoints[first.dataIndex];
                                    return note
                                        ? `${formatCompactDate(note.isoDate)} · Catatan manual`
                                        : '';
                                }
                                const point = comparablePoints[first.dataIndex];
                                return point
                                    ? `${formatCompactDate(point.isoDate)} · ${point.receiptNumber}`
                                    : '';
                            },
                            label: (ctx) => {
                                if ((ctx.dataset.label ?? '').startsWith('Catatan pasar')) {
                                    const note = noteChartPoints[ctx.dataIndex];
                                    return note
                                        ? `Catatan pasar: ${formatRupiah(note.price)}/${note.unit} (${note.changedBy})`
                                        : '';
                                }
                                const point = comparablePoints[ctx.dataIndex];
                                if (!point) {
                                    return '';
                                }
                                return `Harga: ${formatRupiah(point.price)}/${item.unit} (${formatDecimal(point.quantity, 3)} ${point.unit}, ${point.supplierName})`;
                            },
                            afterLabel: (ctx) => {
                                if ((ctx.dataset.label ?? '').startsWith('Catatan pasar')) {
                                    return 'Tidak masuk bobot rata-rata nota.';
                                }
                                const point = comparablePoints[ctx.dataIndex];
                                if (!point || !point.isMultiPrice) {
                                    return '';
                                }
                                const avg = dailyAvgByDate.get(point.isoDate) ?? null;
                                return avg !== null
                                    ? `Multi-harga hari sama · Rerata harian ${formatRupiah(avg)}/${item.unit}`
                                    : 'Multi-harga hari sama';
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        type: 'linear',
                        min: 0,
                        max: Math.max(0, totalDays - 1),
                        ticks: {
                            precision: 0,
                            maxTicksLimit: 10,
                            callback: (val) => {
                                const num = Math.round(Number(val));
                                if (!Number.isInteger(Number(val)) || num < 0 || num >= totalDays) {
                                    return '';
                                }
                                return formatShortAxisDate(
                                    addDaysIso(referenceStart, num),
                                    crossesYear,
                                );
                            },
                        },
                        grid: { display: false },
                    },
                    y: {
                        beginAtZero: minPrice <= 0,
                        grace: '15%',
                        ticks: {
                            callback: (val) => formatRupiah(Number(val)),
                        },
                    },
                },
            },
        };
    }, [
        comparablePoints,
        crossesYear,
        dailyAvgByDate,
        item.daily_trend,
        item.unit,
        noteChartPoints,
        referenceStart,
        totalDays,
    ]);

    return (
        <>
            <div className="flex items-start justify-between gap-3">
                <DialogTitle>{`Riwayat Pembelian ${item.name} (${item.unit})`}</DialogTitle>
                <DialogClose asChild>
                    <Button type="button" size="sm" variant="outline">
                        Tutup
                    </Button>
                </DialogClose>
            </div>
            <DialogDescription>
                {`Transaksi pembelian terkonfirmasi pada ${periodLabel} (${formatRangeLabel(referenceStart, referenceEnd)}). Klik nomor penerimaan untuk membuka dokumen sumber.`}
            </DialogDescription>

            {item.multi_price_dates.length > 0 ? (
                <p className="mt-3 rounded-lg border border-warning-border bg-warning-bg p-3 text-xs text-warning-text">
                    {`Multi-harga ditemukan pada tanggal: ${item.multi_price_dates.map(formatCompactDate).join(', ')}. Semua transaksi ditampilkan tanpa mengasumsikan urutan waktu intra-hari.`}
                </p>
            ) : (
                item.same_day_order_ambiguous &&
                item.same_day_order_note && (
                    <p className="mt-3 rounded-lg border border-warning-border bg-warning-bg p-3 text-xs text-warning-text">
                        {item.same_day_order_note}
                    </p>
                )
            )}

            {item.incompatible_lines_count > 0 && (
                <p className="mt-3 rounded-lg border border-warning-border bg-warning-bg p-3 text-xs text-warning-text">
                    {`${item.incompatible_lines_count} baris memiliki satuan tidak sebanding dengan ${item.unit} dan dikecualikan dari tren harian, minimum, maksimum, serta rata-rata tertimbang.`}
                </p>
            )}

            <div className="mt-4 rounded-xl border border-line bg-surface-low/60 p-4">
                <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                    <h4 className="text-xs font-bold text-ink">
                        {`Tren Harga Harian Sebanding (per ${item.unit})`}
                    </h4>
                    <span className="text-[11px] text-muted tabular-nums">
                        {formatRangeLabel(referenceStart, referenceEnd)}
                    </span>
                </div>
                {comparablePoints.length > 0 || noteChartPoints.length > 0 ? (
                    <>
                        <div className="h-[220px]">
                            <ChartCanvas
                                config={dailyTrendConfig}
                                ariaLabel={`Grafik tren harga beli harian ${item.name} per ${item.unit} pada ${formatRangeLabel(referenceStart, referenceEnd)}`}
                            />
                        </div>
                        <p className="mt-2 text-[11px] text-muted">
                            Garis terputus menunjukkan hari tanpa pembelian. Segitiga hijau menampilkan catatan pasar manual sebagai pembanding terpisah.
                        </p>
                    </>
                ) : (
                    <p className="rounded-lg border border-dashed border-line bg-white px-4 py-5 text-center text-xs text-muted">
                        Belum ada pembelian terkonfirmasi pada rentang ini untuk menampilkan tren harian.
                    </p>
                )}
            </div>

            {item.transactions.length === 0 ? (
                <p className="mt-4 text-sm text-muted">
                    Belum ada pembelian terkonfirmasi pada rentang ini untuk SKU ini.
                </p>
            ) : (
                <div
                    role="region"
                    tabIndex={0}
                    aria-labelledby={tableCaptionId}
                    className="table-region mt-4 max-h-[50vh] overflow-auto rounded-xl border border-line bg-white"
                >
                    <table className="w-full min-w-[680px] text-left text-xs tabular-nums text-ink">
                        <caption id={tableCaptionId} className="px-3 py-2.5 text-left font-semibold text-ink">
                            {`Seluruh transaksi ${item.name} (${formatRangeLabel(referenceStart, referenceEnd)})`}
                        </caption>
                        <thead className="sticky top-0 z-10 border-b border-line bg-canvas text-muted">
                            <tr>
                                <th scope="col" className="p-3">Penerimaan &amp; Tanggal</th>
                                <th scope="col" className="p-3">Pemasok</th>
                                <th scope="col" className="p-3 text-right">Jumlah</th>
                                <th scope="col" className="p-3 text-right">Harga Satuan</th>
                                <th scope="col" className="p-3 text-right">{`Harga per ${item.unit}`}</th>
                                <th scope="col" className="p-3 text-right">Nilai Pembelian</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {item.transactions.map((tx, idx) => {
                                const txDate = tx.purchase_date ?? tx.receipt_date;
                                const isMultiDay = tx.comparable && multiPriceDateSet.has(txDate);
                                return (
                                    <tr key={`${tx.receipt_id}-${idx}`}>
                                        <th scope="row" className="p-3 font-medium">
                                            <AppLink
                                                href={tx.receipt_url}
                                                className="font-semibold text-primary underline underline-offset-2 hover:text-primary-dark"
                                            >
                                                {tx.receipt_number}
                                            </AppLink>
                                            <p className="whitespace-nowrap font-normal text-muted">
                                                {`Beli ${formatCompactDate(txDate)}`}
                                            </p>
                                            {tx.purchase_date && tx.purchase_date !== tx.receipt_date && (
                                                <p className="whitespace-nowrap font-normal text-muted">
                                                    {`Diterima ${formatCompactDate(tx.receipt_date)}`}
                                                </p>
                                            )}
                                            {tx.confirmed_at && (
                                                <p className="font-normal text-muted">
                                                    {`Dikonfirmasi ${formatCompactDateTime(tx.confirmed_at)}`}
                                                </p>
                                            )}
                                            {isMultiDay && (
                                                <Badge variant="warning" className="mt-1">
                                                    Multi-harga
                                                </Badge>
                                            )}
                                        </th>
                                        <td className="p-3">{tx.supplier_name}</td>
                                        <td className="whitespace-nowrap p-3 text-right">
                                            {`${formatDecimal(tx.quantity, 3)} ${tx.unit}`}
                                        </td>
                                        <td className="whitespace-nowrap p-3 text-right">
                                            {formatPrice(tx.unit_price)}
                                        </td>
                                        <td className="whitespace-nowrap p-3 text-right">
                                            {tx.comparable ? formatPrice(tx.normalized_unit_price) : 'Satuan tidak sebanding'}
                                        </td>
                                        <td className="whitespace-nowrap p-3 text-right">
                                            {formatPrice(tx.total_value)}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}

            {noteGroups.length > 0 && (
                <div className="mt-4 rounded-xl border border-line bg-surface-low/50 p-3.5 text-xs">
                    <h4 className="font-bold text-ink">
                        Catatan pasar manual (terpisah dari rata-rata nota)
                    </h4>
                    <ul className="mt-2 space-y-2">
                        {noteGroups.map((grp) => (
                            <li key={grp.key} className="rounded-lg border border-line bg-white px-3 py-2">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="font-semibold text-ink">
                                        {`${formatCompactDate(grp.date)} · ${formatRupiah(grp.active.price)}/${grp.unit}`}
                                    </span>
                                    <Badge variant="info">
                                        {grp.history.length > 0 ? `Aktif (${grp.history.length} versi lama)` : 'Aktif'}
                                    </Badge>
                                </div>
                                <p className="mt-0.5 text-[11px] text-muted">
                                    {`${formatCompactDateTime(grp.active.recorded_at)} · ${grp.active.changed_by}`}
                                    {grp.active.reason ? ` · ${grp.active.reason}` : ''}
                                </p>
                                {grp.history.length > 0 && (
                                    <details className="mt-1.5">
                                        <summary className="cursor-pointer text-[11px] font-medium text-secondary">
                                            {`Lihat ${grp.history.length} versi sebelumnya`}
                                        </summary>
                                        <ul className="mt-1 space-y-1 border-t border-line pt-1 text-[11px] text-muted">
                                            {grp.history.map((rev) => (
                                                <li key={rev.id}>
                                                    {`${formatRupiah(rev.price)}/${rev.unit} · ${formatCompactDateTime(rev.recorded_at)} · ${rev.changed_by}`}
                                                    {rev.reason ? ` — ${rev.reason}` : ''}
                                                </li>
                                            ))}
                                        </ul>
                                    </details>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </>
    );
}

export default function PurchaseReferencePanel({
    catalog,
    itemsById,
    refWindow,
    hasUnappliedRange,
}: PurchaseReferencePanelProps) {
    const searchInputId = useId();
    const tableCaptionId = useId();
    const [skuQuery, setSkuQuery] = useState('');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [error, setError] = useState('');
    const data = useMemo(() => {
        if (!refWindow || !selectedIds.length) {
            return null;
        }

        return {
            reference_start: refWindow.start,
            reference_end: refWindow.end,
            reference_period_label: refWindow.label,
            items: selectedIds.map((id) => itemsById[id]).filter(Boolean),
        };
    }, [refWindow, selectedIds, itemsById]);

    const filteredCatalog = useMemo(() => {
        const needle = skuQuery.trim().toLowerCase();
        if (!needle) {
            return catalog;
        }
        return catalog.filter((item) =>
            `#${item.id} ${item.name} ${item.unit}`.toLowerCase().includes(needle),
        );
    }, [catalog, skuQuery]);

    const handleSearchKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key !== 'Enter') {
            return;
        }
        if (event.nativeEvent.isComposing || event.keyCode === 229) {
            return;
        }
        event.preventDefault();
    };

    const toggleSku = (id: number) => {
        const isSelected = selectedIds.includes(id);
        if (!isSelected && selectedIds.length >= MAX_SELECT_SKUS) {
            setError(`Pilih maksimal ${MAX_SELECT_SKUS} SKU sekaligus.`);
            return;
        }

        const nextIds = isSelected
            ? selectedIds.filter((item) => item !== id)
            : [...selectedIds, id];
        setSelectedIds(nextIds);
        setError('');
    };

    const chartItems = useMemo(
        () => (data?.items ?? []).slice(0, CHART_SKU_LIMIT),
        [data],
    );

    const hasComparableChartData = useMemo(
        () =>
            chartItems.some(
                (item) =>
                    item.min_buy_price !== null ||
                    item.weighted_avg_buy_price !== null ||
                    item.max_buy_price !== null,
            ),
        [chartItems],
    );

    const barConfig = useMemo<ChartConfiguration<'bar'>>(
        () => ({
            type: 'bar',
            data: {
                labels: chartItems.map((item) => `${item.name} (${item.unit})`),
                datasets: [
                    {
                        label: 'Min',
                        data: chartItems.map((item) => item.min_buy_price),
                        backgroundColor: '#9AA8BC',
                        borderRadius: 6,
                    },
                    {
                        label: 'Rata-rata Tertimbang',
                        data: chartItems.map((item) => item.weighted_avg_buy_price),
                        backgroundColor: '#B91C1C',
                        borderRadius: 6,
                    },
                    {
                        label: 'Maks',
                        data: chartItems.map((item) => item.max_buy_price),
                        backgroundColor: '#15803D',
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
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
                        callbacks: {
                            label: (ctx) =>
                                ctx.raw === null || ctx.raw === undefined
                                    ? `${ctx.dataset.label}: Belum tersedia`
                                    : `${ctx.dataset.label}: ${formatRupiah(Number(ctx.parsed.y ?? 0))}`,
                        },
                    },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (val) => formatRupiah(Number(val)),
                        },
                    },
                },
            },
        }),
        [chartItems],
    );

    return (
        <section className="space-y-3 rounded-xl border border-line bg-surface-low/60 p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="text-sm font-bold text-ink">
                            Grafik Perbandingan Acuan Pembelian
                        </h3>
                        <Badge variant="warning">Khusus Pemilik · Baca-saja</Badge>
                    </div>
                    <p className="mt-1 text-xs text-muted">
                        {refWindow
                            ? `Rentang acuan aktif: ${formatRangeLabel(refWindow.start, refWindow.end)}. Sinkron dengan tabel draf di atas.`
                            : 'Isi tanggal mulai draf atau tentukan rentang acuan untuk membandingkan harga beli.'}
                    </p>
                </div>
            </div>

            {hasUnappliedRange && (
                <p role="status" className="rounded-lg border border-warning-border bg-warning-bg px-3 py-2 text-xs text-warning-text">
                    Rentang baru belum diterapkan pada tabel draf. Tekan <strong>Terapkan acuan</strong> untuk menyamakan tabel dan grafik.
                </p>
            )}

            <div className="space-y-2">
                <div className="flex flex-wrap items-end gap-2">
                    <div className="min-w-[200px] flex-1">
                        <label htmlFor={searchInputId} className="mb-1 block text-xs font-semibold text-ink">
                            Cari &amp; Pilih SKU untuk Grafik
                        </label>
                        <input
                            id={searchInputId}
                            type="search"
                            placeholder="Ketik nama barang atau #kode..."
                            autoCorrect="off"
                            autoCapitalize="none"
                            spellCheck={false}
                            className={`${FORM_INPUT_CLASS} h-9 w-full bg-white text-xs`}
                            value={skuQuery}
                            onChange={(e) => setSkuQuery(e.target.value)}
                            onKeyDown={handleSearchKeyDown}
                        />
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={selectedIds.length === 0}
                        onClick={() => {
                            setSelectedIds([]);
                            setError('');
                        }}
                    >
                        Kosongkan Pilihan
                    </Button>
                </div>

                <div
                    role="group"
                    aria-label="Daftar pilihan SKU referensi harga beli"
                    className="grid max-h-40 gap-1 overflow-y-auto rounded-lg border border-line bg-white p-2 sm:grid-cols-2 lg:grid-cols-3"
                >
                    {filteredCatalog.length === 0 ? (
                        <p className="col-span-full py-2 text-center text-xs text-muted">
                            Tidak ada SKU yang cocok dengan pencarian.
                        </p>
                    ) : (
                        filteredCatalog.map((item) => {
                            const checkboxId = `${searchInputId}-sku-${item.id}`;
                            const checked = selectedIds.includes(item.id);
                            return (
                                <label
                                    key={item.id}
                                    htmlFor={checkboxId}
                                    className="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1 text-xs text-ink hover:bg-canvas"
                                >
                                    <input
                                        id={checkboxId}
                                        type="checkbox"
                                        className="rounded border-line text-primary focus:ring-primary"
                                        checked={checked}
                                        onChange={() => toggleSku(item.id)}
                                    />
                                    <span className="min-w-0 truncate">
                                        {`#${item.id} ${item.name} (${item.unit})`}
                                    </span>
                                </label>
                            );
                        })
                    )}
                </div>
            </div>

            {error && (
                <div
                    role="alert"
                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-danger-border bg-danger-bg px-3 py-2 text-xs text-danger-text"
                >
                    <div className="flex items-center gap-2">
                        <Icon name="alert" className="h-4 w-4 shrink-0" />
                        <span>{error}</span>
                    </div>
                </div>
            )}

            {data && (
                <div className="space-y-4">
                    <div className="rounded-xl border border-line bg-white p-4">
                        <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                            <h4 className="text-xs font-bold text-ink">
                                {`Ringkasan Min / Rata-rata Tertimbang / Maks · ${formatRangeLabel(data.reference_start, data.reference_end)}`}
                            </h4>
                            <span className="text-[11px] text-muted tabular-nums">
                                {formatRangeLabel(data.reference_start, data.reference_end)}
                            </span>
                        </div>
                        {data.items.length > CHART_SKU_LIMIT && (
                            <p className="mb-3 rounded-lg border border-line bg-canvas px-3 py-2 text-xs text-muted">
                                {`Grafik ringkas menampilkan ${CHART_SKU_LIMIT} SKU pertama. Seluruh ${data.items.length} SKU tersedia pada tabel di bawah.`}
                            </p>
                        )}
                        {hasComparableChartData ? (
                            <div className="h-[240px]">
                                <ChartCanvas
                                    config={barConfig}
                                    ariaLabel={`Grafik perbandingan harga beli minimum, rata-rata tertimbang, dan maksimum rentang ${formatRangeLabel(data.reference_start, data.reference_end)}`}
                                />
                            </div>
                        ) : (
                            <p className="rounded-lg border border-dashed border-line px-4 py-6 text-center text-xs text-muted">
                                Belum ada pembelian terkonfirmasi pada rentang ini untuk 6 SKU pertama.
                            </p>
                        )}
                    </div>

                    <div
                        role="region"
                        tabIndex={0}
                        aria-labelledby={tableCaptionId}
                        className="table-region max-h-[60vh] overflow-auto rounded-xl border border-line bg-white"
                    >
                        <table className="w-full min-w-[740px] text-left text-xs tabular-nums text-ink">
                            <caption id={tableCaptionId} className="px-4 py-2.5 text-left font-bold text-ink">
                                {`Referensi Harga Beli Terkonfirmasi (${data.items.length} SKU · ${formatRangeLabel(data.reference_start, data.reference_end)})`}
                            </caption>
                            <thead className="sticky top-0 z-10 border-b border-line bg-canvas text-muted">
                                <tr>
                                    <th scope="col" className="p-3">SKU &amp; Satuan</th>
                                    <th scope="col" className="p-3 text-right">Transaksi</th>
                                    <th scope="col" className="p-3 text-right">Min</th>
                                    <th scope="col" className="p-3 text-right">Maks</th>
                                    <th scope="col" className="p-3 text-right">Rata-rata Tertimbang</th>
                                    <th scope="col" className="p-3">Catatan</th>
                                    <th scope="col" className="p-3 text-right">Rincian</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {data.items.map((item) => {
                                    const noteCount = groupMarketNotes(item.market_notes).length;
                                    return (
                                        <tr key={item.ingredient_id} className="hover:bg-surface-low/60">
                                            <th scope="row" className="min-w-44 p-3 font-semibold text-ink">
                                                <span className="mr-1 text-muted">{`#${item.ingredient_id}`}</span>
                                                {item.name}
                                                <span className="block font-normal text-muted">{item.unit}</span>
                                            </th>
                                            <td className="whitespace-nowrap p-3 text-right">
                                                {item.period_transaction_count}
                                            </td>
                                            <td className="whitespace-nowrap p-3 text-right">
                                                {formatPrice(item.min_buy_price)}
                                            </td>
                                            <td className="whitespace-nowrap p-3 text-right">
                                                {formatPrice(item.max_buy_price)}
                                            </td>
                                            <td className="whitespace-nowrap p-3 text-right font-semibold">
                                                {formatPrice(item.weighted_avg_buy_price)}
                                            </td>
                                            <td className="min-w-48 p-3 text-muted">
                                                <div className="flex flex-wrap gap-1.5">
                                                    {item.transactions.length === 0 && (
                                                        <span>Belum ada nota</span>
                                                    )}
                                                    {noteCount > 0 && (
                                                        <Badge variant="info">{`${noteCount} tgl catatan manual`}</Badge>
                                                    )}
                                                    {item.incompatible_lines_count > 0 && (
                                                        <Badge variant="warning">
                                                            {`${item.incompatible_lines_count} satuan tak sebanding`}
                                                        </Badge>
                                                    )}
                                                    {item.multi_price_dates.length > 0 ? (
                                                        <Badge variant="warning">
                                                            {item.multi_price_dates.length === 1
                                                                ? `Multi-harga · ${formatCompactDate(item.multi_price_dates[0])}`
                                                                : `Multi-harga · ${item.multi_price_dates.length} tanggal`}
                                                        </Badge>
                                                    ) : (
                                                        item.same_day_order_ambiguous && (
                                                            <Badge variant="warning">Multi-harga hari sama</Badge>
                                                        )
                                                    )}
                                                    {item.transactions.length > 0 &&
                                                        item.incompatible_lines_count === 0 &&
                                                        item.multi_price_dates.length === 0 &&
                                                        !item.same_day_order_ambiguous && (
                                                            <span>Siap dijadikan acuan</span>
                                                        )}
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap p-3 text-right">
                                                <Dialog>
                                                    <DialogTrigger asChild>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="secondary"
                                                            aria-label={`Lihat transaksi ${item.name}`}
                                                        >
                                                            Lihat Transaksi
                                                        </Button>
                                                    </DialogTrigger>
                                                    <DialogContent className="max-h-[90vh] max-w-5xl overflow-y-auto text-left">
                                                        <ReferenceTransactionsDialog
                                                            item={item}
                                                            periodLabel={data.reference_period_label}
                                                            referenceStart={data.reference_start}
                                                            referenceEnd={data.reference_end}
                                                        />
                                                    </DialogContent>
                                                </Dialog>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </section>
    );
}
