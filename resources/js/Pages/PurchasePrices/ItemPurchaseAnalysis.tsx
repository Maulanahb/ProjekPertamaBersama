import type { ChartConfiguration } from 'chart.js';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import { DateInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox, { type ComboboxOption } from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import {
    formatCompactDate,
    formatCompactDateTime,
    formatDecimal,
    formatRupiah,
} from '@/lib/units';
import type { CatalogItem } from '@/Pages/PricePeriods/ImportPreviewPanel';
import MarketNoteDialog from '@/Pages/PricePeriods/MarketNoteDialog';
import {
    addDaysIso,
    computeComparableStats,
    computeMovingAverage7d,
    dailyPriceSeries,
    dayIndexFromStart,
    diffDaysInclusive,
    fetchPurchaseReferenceBatched,
    formatRangeLabel,
    formatShortAxisDate,
    groupMarketNotes,
    lastNDaysRange,
    monthRangeUpToToday,
    previewPreviousCalendarMonth,
    validateReferenceRange,
} from '@/Pages/PricePeriods/referenceUtils';
import type {
    PreviousMonthPurchaseReferenceItem,
    PurchaseMarketNote,
    PurchasePriceTransaction,
} from '@/types/ptmas';

type RangePreset = '7d' | '30d' | 'this_month' | 'prev_month' | 'custom';

interface ItemDayRow {
    date: string;
    transactions: PurchasePriceTransaction[];
    totalQty: number;
    weightedAvg: number | null;
    minPrice: number | null;
    maxPrice: number | null;
    isMultiPrice: boolean;
    ma7: { value: number; daysInWindow: number; totalQty: number } | null;
    activeNote: PurchaseMarketNote | null;
    noteHistory: PurchaseMarketNote[];
}

export interface ItemPurchaseAnalysisProps {
    catalog: CatalogItem[];
    todayIso: string;
    selectedIngredientId: number | null;
    onSelectIngredient: (id: number | null) => void;
    onUseRangeInDraft: (payload: {
        referenceStart: string;
        referenceEnd: string;
        ingredientId: number;
        ingredientName: string;
    }) => void;
    canUseInContractDraft?: boolean;
    externalReloadTick?: number;
}

export default function ItemPurchaseAnalysis({
    catalog,
    todayIso,
    selectedIngredientId,
    onSelectIngredient,
    onUseRangeInDraft,
    canUseInContractDraft = true,
    externalReloadTick = 0,
}: ItemPurchaseAnalysisProps) {
    const comboboxId = useId();
    const startInputId = useId();
    const endInputId = useId();
    const tableCaptionId = useId();

    const defaultRange = useMemo(() => lastNDaysRange(todayIso, 30), [todayIso]);
    const [preset, setPreset] = useState<RangePreset>('30d');
    const [draftStart, setDraftStart] = useState(defaultRange.start);
    const [draftEnd, setDraftEnd] = useState(defaultRange.end);
    const [appliedRange, setAppliedRange] = useState(defaultRange);
    const [rangeError, setRangeError] = useState<{
        start: string | null;
        end: string | null;
        range: string | null;
    }>({ start: null, end: null, range: null });

    const [itemData, setItemData] = useState<PreviousMonthPurchaseReferenceItem | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [reloadTick, setReloadTick] = useState(0);
    const [statusBanner, setStatusBanner] = useState('');
    const [lastUpdatedAt, setLastUpdatedAt] = useState<string | null>(null);

    const abortRef = useRef<AbortController | null>(null);
    const reqIdRef = useRef(0);

    const [noteDialogState, setNoteDialogState] = useState<{
        open: boolean;
        date: string;
        ingredientId: number | null;
        previousNote: PurchaseMarketNote | null;
        noteHistory: PurchaseMarketNote[];
    }>({
        open: false,
        date: todayIso,
        ingredientId: selectedIngredientId,
        previousNote: null,
        noteHistory: [],
    });

    const selectedItem = useMemo(
        () => catalog.find((c) => c.id === selectedIngredientId) ?? null,
        [catalog, selectedIngredientId],
    );

    const comboboxOptions = useMemo<ComboboxOption[]>(
        () =>
            catalog.map((item) => ({
                value: String(item.id),
                label: `${item.name} (${item.unit})`,
                description: `#${item.id}`,
                keywords: `#${item.id} ${item.name} ${item.unit}`,
            })),
        [catalog],
    );

    useEffect(() => {
        return () => {
            abortRef.current?.abort();
        };
    }, []);

    useEffect(() => {
        if (!selectedItem) {
            setItemData(null);
            setLoading(false);
            setError('');
            return;
        }

        abortRef.current?.abort();
        const controller = new AbortController();
        abortRef.current = controller;
        const reqId = ++reqIdRef.current;

        const selectedId = selectedItem.id;
        setLoading(true);
        setError('');
        setItemData((prev) => (prev && prev.ingredient_id === selectedId ? prev : null));

        void (async () => {
            try {
                const res = await fetchPurchaseReferenceBatched({
                    startsOn: appliedRange.end,
                    ingredientIds: [selectedItem.id],
                    referenceStart: appliedRange.start,
                    referenceEnd: appliedRange.end,
                    signal: controller.signal,
                });
                if (reqId !== reqIdRef.current) {
                    return;
                }
                setItemData(res.items[0] ?? null);
                setLastUpdatedAt(
                    new Intl.DateTimeFormat('id-ID', {
                        hour: '2-digit',
                        minute: '2-digit',
                        timeZone: 'Asia/Jakarta',
                    }).format(new Date()),
                );
            } catch (err) {
                if (
                    (err as { name?: string })?.name === 'AbortError' ||
                    reqId !== reqIdRef.current
                ) {
                    return;
                }
                setError(
                    err instanceof Error
                        ? err.message
                        : 'Gagal memuat riwayat harga beli bahan.',
                );
            } finally {
                if (reqId === reqIdRef.current) {
                    abortRef.current = null;
                    setLoading(false);
                }
            }
        })();
    }, [selectedItem, appliedRange, reloadTick, externalReloadTick]);

    const applyRange = (nextStart: string, nextEnd: string, nextPreset: RangePreset) => {
        const check = validateReferenceRange(nextStart, nextEnd, todayIso);
        if (check.startError || check.endError || check.rangeError) {
            setRangeError({
                start: check.startError,
                end: check.endError,
                range: check.rangeError,
            });
            return;
        }
        setRangeError({ start: null, end: null, range: null });
        setPreset(nextPreset);
        setDraftStart(nextStart);
        setDraftEnd(nextEnd);
        setAppliedRange({ start: nextStart, end: nextEnd });
    };

    const handlePreset = (nextPreset: RangePreset) => {
        setPreset(nextPreset);
        setRangeError({ start: null, end: null, range: null });
        if (nextPreset === '7d') {
            const r = lastNDaysRange(todayIso, 7);
            applyRange(r.start, r.end, '7d');
        } else if (nextPreset === '30d') {
            const r = lastNDaysRange(todayIso, 30);
            applyRange(r.start, r.end, '30d');
        } else if (nextPreset === 'this_month') {
            const r = monthRangeUpToToday(todayIso, todayIso);
            applyRange(r.start, r.end, 'this_month');
        } else if (nextPreset === 'prev_month') {
            const prev = previewPreviousCalendarMonth(todayIso, todayIso);
            if (prev) {
                applyRange(prev.start, prev.end, 'prev_month');
            }
        }
    };

    const rangePending =
        appliedRange.start !== draftStart || appliedRange.end !== draftEnd;

    const stats = useMemo(
        () => (itemData ? computeComparableStats(itemData) : null),
        [itemData],
    );

    const ma7Series = useMemo(
        () => (itemData ? computeMovingAverage7d(itemData.daily_trend, appliedRange.start) : null),
        [itemData, appliedRange.start],
    );

    const matchingNoteGroups = useMemo(
        () =>
            groupMarketNotes(itemData?.market_notes).filter(
                (group) =>
                    group.unit.trim().toLowerCase() === itemData?.unit.trim().toLowerCase(),
            ),
        [itemData],
    );

    const otherUnitNotes = useMemo(
        () =>
            (itemData?.market_notes ?? []).filter(
                (note) =>
                    note.unit.trim().toLowerCase() !== itemData?.unit.trim().toLowerCase(),
            ),
        [itemData],
    );

    const dayRows = useMemo<ItemDayRow[]>(() => {
        if (!itemData || !ma7Series) {
            return [];
        }
        const txByDate = new Map<string, PurchasePriceTransaction[]>();
        for (const tx of itemData.transactions) {
            const date = tx.purchase_date ?? tx.receipt_date;
            const list = txByDate.get(date) ?? [];
            list.push(tx);
            txByDate.set(date, list);
        }
        const trendByDate = new Map(itemData.daily_trend.map((pt) => [pt.date, pt]));
        const noteByDate = new Map(matchingNoteGroups.map((g) => [g.date, g]));
        const allDates = new Set<string>([...txByDate.keys(), ...noteByDate.keys()]);

        return Array.from(allDates)
            .sort((a, b) => b.localeCompare(a))
            .map((date) => {
                const txs = txByDate.get(date) ?? [];
                const trend = trendByDate.get(date);
                const noteGrp = noteByDate.get(date);
                const totalQty = txs
                    .filter((t) => t.comparable)
                    .reduce((acc, t) => acc + (t.normalized_quantity ?? 0), 0);
                return {
                    date,
                    transactions: txs,
                    totalQty: Number(totalQty.toFixed(3)),
                    weightedAvg: trend?.weighted_avg_buy_price ?? null,
                    minPrice: trend?.min_buy_price ?? null,
                    maxPrice: trend?.max_buy_price ?? null,
                    isMultiPrice: Boolean(
                        trend?.is_multi_price || itemData.multi_price_dates.includes(date),
                    ),
                    ma7: ma7Series.byDate[date] ?? null,
                    activeNote: noteGrp?.active ?? null,
                    noteHistory: noteGrp ? [noteGrp.active, ...noteGrp.history] : [],
                };
            });
    }, [itemData, ma7Series, matchingNoteGroups]);

    const chartConfig = useMemo<ChartConfiguration<'line'> | null>(() => {
        if (!itemData || !ma7Series) {
            return null;
        }
        const totalDays = Math.max(1, diffDaysInclusive(appliedRange.start, appliedRange.end));
        const crossesYear = appliedRange.start.slice(0, 4) !== appliedRange.end.slice(0, 4);
        const dailySeries = dailyPriceSeries(itemData.daily_trend, appliedRange.start);
        const trendByDate = new Map(itemData.daily_trend.map((pt) => [pt.date, pt]));

        const notePoints = matchingNoteGroups
            .map((g) => ({
                x: dayIndexFromStart(g.date, appliedRange.start),
                y: g.active.price,
                date: g.date,
                unit: g.unit,
                changedBy: g.active.changed_by,
            }))
            .filter((pt) => pt.x >= 0 && pt.x < totalDays);

        const hasDaily = dailySeries.some((pt) => pt.y !== null);
        if (!hasDaily && notePoints.length === 0) {
            return null;
        }

        const datasets: ChartConfiguration<'line'>['data']['datasets'] = [];
        if (hasDaily) {
            datasets.push({
                label: `Harga beli harian (per ${itemData.unit})`,
                data: dailySeries as Array<{ x: number; y: number }>,
                spanGaps: false,
                borderColor: '#EA580C',
                backgroundColor: '#EA580C',
                borderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                pointHitRadius: 14,
                tension: 0,
                fill: false,
            });
            datasets.push({
                label: 'MA 7 hari (tertimbang volume)',
                data: ma7Series.chartPoints as Array<{ x: number; y: number }>,
                spanGaps: false,
                borderColor: '#15803D',
                backgroundColor: '#15803D',
                borderWidth: 2.5,
                pointRadius: 3,
                pointHoverRadius: 5,
                pointHitRadius: 14,
                tension: 0.2,
                fill: false,
            });
        }

        if (notePoints.length > 0) {
            datasets.push({
                label: 'Catatan harga beli harian',
                data: notePoints.map((pt) => ({ x: pt.x, y: pt.y })),
                showLine: false,
                pointStyle: 'triangle',
                pointRadius: 6,
                pointHoverRadius: 8,
                pointHitRadius: 14,
                pointBackgroundColor: '#1D4ED8',
                pointBorderColor: '#FFFFFF',
                pointBorderWidth: 1.5,
            });
        }

        return {
            type: 'line',
            data: { datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'x', intersect: true },
                plugins: {
                    legend: {
                        position: 'bottom',
                        align: 'start',
                        labels: {
                            usePointStyle: true,
                            boxWidth: 8,
                            boxHeight: 8,
                            padding: 14,
                            color: '#5B666E',
                        },
                    },
                    tooltip: {
                        callbacks: {
                            title: (items) => {
                                const first = items[0];
                                if (!first) {
                                    return '';
                                }
                                const xVal = Math.round(Number(first.parsed.x));
                                return formatCompactDate(addDaysIso(appliedRange.start, xVal));
                            },
                            label: (ctx) => {
                                const label = ctx.dataset.label ?? '';
                                if (label.startsWith('Catatan pasar')) {
                                    const pt = notePoints[ctx.dataIndex];
                                    return pt
                                        ? `Catatan manual: ${formatRupiah(pt.y)}/${pt.unit} (${pt.changedBy})`
                                        : '';
                                }
                                if (label.startsWith('MA 7 hari')) {
                                    const pt = ma7Series.chartPoints[ctx.dataIndex];
                                    if (!pt || pt.y === null) {
                                        return '';
                                    }
                                    const volSuffix =
                                        pt.totalQty && pt.totalQty > 0
                                            ? ` · ${formatDecimal(pt.totalQty, 3)} ${itemData.unit}`
                                            : '';
                                    return `MA 7 hari: ${formatRupiah(pt.y)}/${itemData.unit} (${pt.daysInWindow ?? 1} hr beli${volSuffix})`;
                                }
                                if (ctx.parsed.y === null) {
                                    return '';
                                }
                                const isoDate = addDaysIso(
                                    appliedRange.start,
                                    Math.round(Number(ctx.parsed.x)),
                                );
                                const dayTrend = trendByDate.get(isoDate);
                                const suffix = dayTrend?.is_multi_price
                                    ? ` (multi-harga ${formatRupiah(dayTrend.min_buy_price)}–${formatRupiah(dayTrend.max_buy_price)})`
                                    : '';
                                return `Harga harian: ${formatRupiah(Number(ctx.parsed.y))}/${itemData.unit}${suffix}`;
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
                                    addDaysIso(appliedRange.start, num),
                                    crossesYear,
                                );
                            },
                        },
                        grid: { display: false },
                    },
                    y: {
                        beginAtZero: false,
                        grace: '15%',
                        ticks: {
                            callback: (val) => formatRupiah(Number(val)),
                        },
                    },
                },
            },
        };
    }, [itemData, ma7Series, appliedRange, matchingNoteGroups]);

    const openCreateNote = () => {
        setNoteDialogState({
            open: true,
            date: todayIso,
            ingredientId: selectedItem?.id ?? null,
            previousNote: null,
            noteHistory: [],
        });
    };

    const openCorrectNote = (activeNote: PurchaseMarketNote, history: PurchaseMarketNote[]) => {
        if (!selectedItem) {
            return;
        }
        setNoteDialogState({
            open: true,
            date: activeNote.date,
            ingredientId: selectedItem.id,
            previousNote: activeNote,
            noteHistory: history,
        });
    };

    if (catalog.length === 0) {
        return (
            <div className="bento-card p-6 text-center text-sm text-muted">
                Belum ada bahan aktif di katalog untuk dianalisis.
            </div>
        );
    }

    return (
        <div className="space-y-4">
            {/* Toolbar Pencarian Bahan & Rentang */}
            <div className="bento-card space-y-3 p-4">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div className="min-w-0 flex-1 lg:max-w-md">
                        <label
                            htmlFor={comboboxId}
                            className="mb-1 block text-xs font-semibold text-ink"
                        >
                            Pilih bahan
                        </label>
                        <Combobox
                            id={comboboxId}
                            value={selectedItem ? String(selectedItem.id) : ''}
                            options={comboboxOptions}
                            clearable
                            onValueChange={(val) => {
                                if (!val) {
                                    onSelectIngredient(null);
                                    return;
                                }
                                const parsed = Number(val);
                                if (Number.isInteger(parsed) && parsed > 0) {
                                    onSelectIngredient(parsed);
                                }
                            }}
                            placeholder="Cari bahan (mis. tempe, ayam)..."
                            searchPlaceholder="Ketik nama atau #kode bahan..."
                            emptyText="Bahan tidak ditemukan."
                        />
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {lastUpdatedAt && !loading && (
                            <span className="text-[11px] text-muted tabular-nums">
                                {`Diperbarui pukul ${lastUpdatedAt}`}
                            </span>
                        )}
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={loading || !selectedItem}
                            onClick={() => setReloadTick((t) => t + 1)}
                        >
                            <Icon name="rotate-ccw" className="h-3.5 w-3.5" />
                            <span>Muat ulang</span>
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={openCreateNote}
                        >
                            <Icon name="plus" className="h-3.5 w-3.5" />
                            <span>Catat harga pasar</span>
                        </Button>
                    </div>
                </div>

                <div className="space-y-2.5 border-t border-line pt-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap gap-1.5" role="group" aria-label="Pilihan rentang cepat">
                            {(
                                [
                                    ['7d', '7 hari terakhir'],
                                    ['30d', '30 hari terakhir'],
                                    ['this_month', 'Bulan ini'],
                                    ['prev_month', 'Bulan lalu'],
                                    ['custom', 'Pilih tanggal'],
                                ] as Array<[RangePreset, string]>
                            ).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={preset === key}
                                    onClick={() => handlePreset(key)}
                                    className={`inline-flex min-h-8 items-center rounded-full px-3 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary ${
                                        preset === key
                                            ? 'bg-primary text-white'
                                            : 'border border-outline bg-white text-ink hover:bg-surface-low'
                                    }`}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>

                        <div className="grid w-full gap-2 sm:w-auto sm:grid-cols-[auto_auto_auto] sm:items-end">
                            <div>
                                <label
                                    htmlFor={startInputId}
                                    className="mb-1 block text-[11px] font-semibold text-ink"
                                >
                                    Dari
                                </label>
                                <DateInput
                                    id={startInputId}
                                    max={todayIso}
                                    value={draftStart}
                                    onChange={(iso) => {
                                        setPreset('custom');
                                        setDraftStart(iso);
                                        setRangeError({ start: null, end: null, range: null });
                                    }}
                                />
                                {rangeError.start && (
                                    <p className="mt-0.5 text-[11px] text-danger-text">
                                        {rangeError.start}
                                    </p>
                                )}
                            </div>
                            <div>
                                <label
                                    htmlFor={endInputId}
                                    className="mb-1 block text-[11px] font-semibold text-ink"
                                >
                                    Sampai
                                </label>
                                <DateInput
                                    id={endInputId}
                                    max={todayIso}
                                    value={draftEnd}
                                    onChange={(iso) => {
                                        setPreset('custom');
                                        setDraftEnd(iso);
                                        setRangeError({ start: null, end: null, range: null });
                                    }}
                                />
                                {rangeError.end && (
                                    <p className="mt-0.5 text-[11px] text-danger-text">
                                        {rangeError.end}
                                    </p>
                                )}
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                className="h-[34px]"
                                onClick={() => applyRange(draftStart, draftEnd, 'custom')}
                            >
                                Terapkan
                            </Button>
                        </div>
                    </div>

                    {rangeError.range && (
                        <p role="alert" className="text-xs text-danger-text">
                            {rangeError.range}
                        </p>
                    )}

                    {rangePending && !rangeError.range && (
                        <p role="status" className="text-xs text-warning-text">
                            Rentang tanggal baru belum diterapkan. Tekan Terapkan untuk memperbarui grafik dan tabel.
                        </p>
                    )}
                </div>
            </div>

            {statusBanner && (
                <div
                    role="status"
                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-success-border bg-success-bg px-4 py-2.5 text-xs text-success-text"
                >
                    <span>{statusBanner}</span>
                    <button
                        type="button"
                        onClick={() => setStatusBanner('')}
                        className="font-semibold underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary"
                    >
                        Tutup
                    </button>
                </div>
            )}

            {error && (
                <div
                    role="alert"
                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-danger-border bg-danger-bg px-4 py-3 text-xs text-danger-text"
                >
                    <div className="flex items-center gap-2">
                        <Icon name="alert" className="h-4 w-4 shrink-0" />
                        <span>{error}</span>
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => setReloadTick((t) => t + 1)}
                    >
                        Coba lagi
                    </Button>
                </div>
            )}

            {!selectedItem && !loading && (
                <div className="bento-card flex flex-col items-center justify-center gap-1.5 px-6 py-12 text-center text-sm text-muted">
                    <Icon name="search" className="h-6 w-6 text-muted/70" />
                    <p className="font-semibold text-ink">Cari dan pilih bahan terlebih dahulu</p>
                    <p className="max-w-md text-xs">
                        {`Ketik nama atau kode bahan pada kolom pencarian di atas untuk menampilkan grafik dan riwayat harga beli (${catalog.length} bahan tersedia).`}
                    </p>
                </div>
            )}

            {loading && (!itemData || itemData.ingredient_id !== selectedItem?.id) && (
                <div className="bento-card p-8 text-center text-sm text-muted" role="status">
                    {`Memuat riwayat harga beli ${selectedItem?.name ?? ''}...`}
                </div>
            )}

            {selectedItem && itemData && itemData.ingredient_id === selectedItem.id && stats && ma7Series && (
                <div className={`space-y-4 transition-opacity ${loading ? 'opacity-60' : 'opacity-100'}`}>
                    {loading && (
                        <p role="status" className="text-right text-xs font-medium text-muted">
                            Memperbarui data...
                        </p>
                    )}
                    {/* Strip 4 KPI */}
                    <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4 tabular-nums">
                        <div className="bento-card border-primary/25 p-4">
                            <dt className="text-xs font-medium text-muted">Rata-rata tertimbang</dt>
                            <dd className="mt-1 text-lg font-bold text-ink">
                                {stats.weightedAvg !== null
                                    ? `${formatRupiah(stats.weightedAvg)}/${selectedItem.unit}`
                                    : 'Belum tersedia'}
                            </dd>
                            <p className="mt-1 text-xs text-muted">
                                {stats.receiptCount > 0
                                    ? `${stats.receiptCount} nota · ${stats.purchaseDays} hari · ${formatDecimal(stats.totalQty, 3)} ${selectedItem.unit}`
                                    : 'Acuan simulasi kontrak RS'}
                            </p>
                        </div>

                        <div className="bento-card border-secondary/25 p-4">
                            <dt className="text-xs font-medium text-muted">Rata-rata bergerak 7 hari</dt>
                            <dd className="mt-1 text-lg font-bold text-secondary">
                                {ma7Series.latest !== null
                                    ? `${formatRupiah(ma7Series.latest.value)}/${selectedItem.unit}`
                                    : 'Belum tersedia'}
                            </dd>
                            <p className="mt-1 text-xs text-muted">
                                {ma7Series.latest !== null
                                    ? `Per ${formatCompactDate(ma7Series.latest.date)} (${ma7Series.latest.daysInWindow} hr beli${ma7Series.latest.totalQty > 0 ? ` · ${formatDecimal(ma7Series.latest.totalQty, 3)} ${selectedItem.unit}` : ''})`
                                    : 'Arah harga 7 hari kalender'}
                            </p>
                        </div>

                        <div className="bento-card p-4">
                            <dt className="text-xs font-medium text-muted">Harga terendah</dt>
                            <dd className="mt-1 text-lg font-bold text-ink">
                                {stats.minPrice !== null
                                    ? formatRupiah(stats.minPrice)
                                    : '—'}
                            </dd>
                            <p className="mt-1 text-xs text-muted">
                                {stats.minPrice !== null
                                    ? `per ${selectedItem.unit}`
                                    : 'Belum ada nota sebanding'}
                            </p>
                        </div>

                        <div className="bento-card p-4">
                            <dt className="text-xs font-medium text-muted">Harga tertinggi</dt>
                            <dd className="mt-1 text-lg font-bold text-ink">
                                {stats.maxPrice !== null
                                    ? formatRupiah(stats.maxPrice)
                                    : '—'}
                            </dd>
                            <p className="mt-1 text-xs text-muted">
                                {stats.maxPrice !== null
                                    ? `per ${selectedItem.unit}`
                                    : 'Belum ada nota sebanding'}
                            </p>
                        </div>
                    </dl>

                    {stats.latestIsMultiPrice &&
                        stats.latestDate &&
                        stats.latestPriceMin !== null &&
                        stats.latestPriceMax !== null && (
                            <p className="rounded-xl border border-warning-border bg-warning-bg px-4 py-2.5 text-xs text-warning-text">
                                {`Multi-harga pada tanggal terakhir (${formatCompactDate(stats.latestDate)}): ${formatRupiah(stats.latestPriceMin)}–${formatRupiah(stats.latestPriceMax)}/${selectedItem.unit}. Urutan waktu intra-hari tidak diasumsikan.`}
                            </p>
                        )}

                    {stats.excludedCount > 0 && (
                        <p className="rounded-xl border border-warning-border bg-warning-bg px-4 py-2.5 text-xs text-warning-text">
                            {`${stats.excludedCount} baris transaksi memiliki satuan tidak sebanding dengan ${selectedItem.unit} dan dikecualikan dari grafik, MA 7 hari, serta rata-rata tertimbang.`}
                        </p>
                    )}

                    {/* Grafik Harga Harian & Moving Average 7 Hari */}
                    <section className="bento-card p-4 sm:p-5">
                        <div className="mb-3 flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h2 className="text-sm font-bold text-ink">
                                    {`Grafik Harga Harian & Rata-rata Bergerak 7 Hari — ${selectedItem.name} (/${selectedItem.unit})`}
                                </h2>
                                <p className="mt-0.5 text-xs text-muted tabular-nums">
                                    {`Rentang aktif: ${formatRangeLabel(appliedRange.start, appliedRange.end)}`}
                                </p>
                            </div>
                            {canUseInContractDraft && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="primary"
                                    disabled={rangePending}
                                    onClick={() =>
                                        onUseRangeInDraft({
                                            referenceStart: appliedRange.start,
                                            referenceEnd: appliedRange.end,
                                            ingredientId: selectedItem.id,
                                            ingredientName: selectedItem.name,
                                        })
                                    }
                                >
                                    <span>Gunakan rentang di draf</span>
                                    <Icon name="arrow-right" className="h-3.5 w-3.5" />
                                </Button>
                            )}
                        </div>

                        {chartConfig ? (
                            <div className="h-[260px] sm:h-[310px]">
                                <ChartCanvas
                                    config={chartConfig}
                                    ariaLabel={`Grafik harga beli harian dan rata-rata bergerak 7 hari untuk ${selectedItem.name} per ${selectedItem.unit} pada ${formatRangeLabel(appliedRange.start, appliedRange.end)}`}
                                />
                            </div>
                        ) : (
                            <p className="rounded-xl border border-dashed border-line bg-surface-low/50 px-4 py-10 text-center text-xs text-muted">
                                Belum ada pembelian terkonfirmasi maupun catatan pasar pada rentang ini.
                            </p>
                        )}

                        <p className="mt-3 text-xs text-muted">
                            Garis oranye menampilkan harga beli harian dari nota terkonfirmasi, segitiga biru menampilkan catatan harga beli harian, dan garis hijau menampilkan rata-rata bergerak 7 hari (MA 7 hari).
                        </p>
                    </section>

                    {/* Tabel Harian Per Bahan */}
                    <section className="bento-card overflow-hidden">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
                            <div>
                                <h2 className="text-sm font-bold text-ink">
                                    {`Tabel Harian ${selectedItem.name} (/${selectedItem.unit})`}
                                </h2>
                                <p className="text-xs text-muted tabular-nums">
                                    {`${dayRows.length} tanggal tercatat · ${formatRangeLabel(appliedRange.start, appliedRange.end)}`}
                                </p>
                            </div>
                        </div>

                        {dayRows.length === 0 ? (
                            <p className="px-5 py-10 text-center text-sm text-muted">
                                Belum ada transaksi terkonfirmasi maupun catatan pasar pada rentang ini.
                            </p>
                        ) : (
                            <>
                                {/* Desktop / Tablet sticky responsive table */}
                                <div
                                    tabIndex={0}
                                    role="region"
                                    aria-labelledby={tableCaptionId}
                                    className="table-region hidden max-h-[60vh] overflow-auto md:block"
                                >
                                    <table className="w-full min-w-[760px] text-left text-sm tabular-nums">
                                        <caption id={tableCaptionId} className="sr-only">
                                            {`Tabel harga beli harian ${selectedItem.name} per ${selectedItem.unit} pada ${formatRangeLabel(appliedRange.start, appliedRange.end)}`}
                                        </caption>
                                        <thead className="sticky top-0 z-20 border-b border-line bg-surface-low text-xs font-semibold text-muted">
                                            <tr>
                                                <th
                                                    scope="col"
                                                    className="sticky left-0 z-30 bg-surface-low px-4 py-3"
                                                >
                                                    Tanggal
                                                </th>
                                                <th scope="col" className="px-3 py-3 text-right">
                                                    Jumlah
                                                </th>
                                                <th scope="col" className="px-3 py-3 text-right">
                                                    {`Harga / ${selectedItem.unit}`}
                                                </th>
                                                <th scope="col" className="px-3 py-3 text-right">
                                                    MA 7 hari
                                                </th>
                                                <th scope="col" className="px-4 py-3">
                                                    Sumber nota &amp; catatan
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-line">
                                            {dayRows.map((day) => (
                                                <tr key={day.date} className="bg-white align-top hover:bg-surface-low/50">
                                                    <th
                                                        scope="row"
                                                        className="sticky left-0 z-10 whitespace-nowrap bg-white px-4 py-3 font-semibold text-ink"
                                                    >
                                                        <div>{formatCompactDate(day.date)}</div>
                                                        {day.isMultiPrice && (
                                                            <Badge variant="warning" className="mt-1">
                                                                Multi-harga
                                                            </Badge>
                                                        )}
                                                    </th>
                                                    <td className="whitespace-nowrap px-3 py-3 text-right text-ink">
                                                        {day.totalQty > 0
                                                            ? `${formatDecimal(day.totalQty, 3)} ${selectedItem.unit}`
                                                            : '—'}
                                                    </td>
                                                    <td className="whitespace-nowrap px-3 py-3 text-right">
                                                        {day.weightedAvg !== null ? (
                                                            <div>
                                                                <span className="font-semibold text-ink">
                                                                    {formatRupiah(day.weightedAvg)}
                                                                </span>
                                                                {day.isMultiPrice &&
                                                                    day.minPrice !== null &&
                                                                    day.maxPrice !== null && (
                                                                        <span className="block text-[11px] text-warning-text">
                                                                            {`${formatRupiah(day.minPrice)}–${formatRupiah(day.maxPrice)}`}
                                                                        </span>
                                                                    )}
                                                            </div>
                                                        ) : (
                                                            <span className="text-muted">—</span>
                                                        )}
                                                    </td>
                                                    <td className="whitespace-nowrap px-3 py-3 text-right">
                                                        {day.ma7 !== null ? (
                                                            <div>
                                                                <span className="font-semibold text-secondary">
                                                                    {formatRupiah(day.ma7.value)}
                                                                </span>
                                                                <span className="block text-[11px] text-muted">
                                                                    {`${day.ma7.daysInWindow} hr beli`}
                                                                </span>
                                                            </div>
                                                        ) : (
                                                            <span className="text-muted">—</span>
                                                        )}
                                                    </td>
                                                    <td className="space-y-2 px-4 py-3 text-xs">
                                                        {day.transactions.length > 0 && (
                                                            <ul className="space-y-1.5">
                                                                {day.transactions.map((tx, idx) => (
                                                                    <li
                                                                        key={`${tx.receipt_id}-${idx}`}
                                                                        className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5"
                                                                    >
                                                                        <div className="min-w-0">
                                                                            <AppLink
                                                                                href={tx.receipt_url}
                                                                                className="font-semibold text-primary underline underline-offset-2 hover:text-primary-dark"
                                                                            >
                                                                                {tx.receipt_number}
                                                                            </AppLink>
                                                                            <span className="ml-1.5 text-muted">
                                                                                {tx.supplier_name}
                                                                            </span>
                                                                            {!tx.comparable && (
                                                                                <Badge variant="warning" className="ml-1.5">
                                                                                    Satuan beda
                                                                                </Badge>
                                                                            )}
                                                                        </div>
                                                                        <span className="shrink-0 text-muted tabular-nums">
                                                                            {`${formatDecimal(tx.quantity, 3)} ${tx.unit} × ${formatRupiah(tx.unit_price)}`}
                                                                        </span>
                                                                    </li>
                                                                ))}
                                                            </ul>
                                                        )}
                                                        {day.activeNote && (
                                                            <div className="rounded-lg border border-info-border bg-info-bg/70 px-2.5 py-2">
                                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                                    <div>
                                                                        <Badge variant="info" className="mr-1.5">
                                                                            Catatan pasar
                                                                        </Badge>
                                                                        <span className="font-semibold text-ink">
                                                                            {`${formatRupiah(day.activeNote.price)}/${day.activeNote.unit}`}
                                                                        </span>
                                                                        <span className="ml-1.5 text-[11px] text-muted">
                                                                            {`${day.activeNote.changed_by} · ${formatCompactDateTime(day.activeNote.recorded_at)}`}
                                                                        </span>
                                                                    </div>
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        onClick={() =>
                                                                            openCorrectNote(
                                                                                day.activeNote!,
                                                                                day.noteHistory,
                                                                            )
                                                                        }
                                                                    >
                                                                        Koreksi
                                                                    </Button>
                                                                </div>
                                                                {day.activeNote.reason && (
                                                                    <p className="mt-1 text-[11px] text-ink">
                                                                        {day.activeNote.reason}
                                                                    </p>
                                                                )}
                                                                {day.noteHistory.length > 1 && (
                                                                    <details className="mt-1">
                                                                        <summary className="cursor-pointer text-[11px] font-medium text-secondary">
                                                                            {`Lihat ${day.noteHistory.length - 1} versi sebelumnya`}
                                                                        </summary>
                                                                        <ul className="mt-1 space-y-0.5 border-t border-line pt-1 text-[11px] text-muted">
                                                                            {day.noteHistory.slice(1).map((rev) => (
                                                                                <li key={rev.id}>
                                                                                    {`${formatRupiah(rev.price)}/${rev.unit} · ${formatCompactDateTime(rev.recorded_at)} · ${rev.changed_by}`}
                                                                                    {rev.reason ? ` — ${rev.reason}` : ''}
                                                                                </li>
                                                                            ))}
                                                                        </ul>
                                                                    </details>
                                                                )}
                                                            </div>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                {/* Mobile stacked cards (360-430px tanpa overflow horizontal) */}
                                <ul className="divide-y divide-line md:hidden">
                                    {dayRows.map((day) => (
                                        <li key={day.date} className="space-y-2.5 bg-white p-4">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="text-sm font-semibold text-ink">
                                                    {formatCompactDate(day.date)}
                                                </span>
                                                {day.isMultiPrice && (
                                                    <Badge variant="warning">Multi-harga</Badge>
                                                )}
                                            </div>

                                            <dl className="grid grid-cols-3 gap-2 text-xs tabular-nums">
                                                <div>
                                                    <dt className="text-muted">Jumlah</dt>
                                                    <dd className="font-medium text-ink">
                                                        {day.totalQty > 0
                                                            ? `${formatDecimal(day.totalQty, 3)} ${selectedItem.unit}`
                                                            : '—'}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-muted">{`Harga/${selectedItem.unit}`}</dt>
                                                    <dd className="font-semibold text-ink">
                                                        {day.weightedAvg !== null
                                                            ? formatRupiah(day.weightedAvg)
                                                            : '—'}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-muted">MA 7 hari</dt>
                                                    <dd className="font-semibold text-secondary">
                                                        {day.ma7 !== null
                                                            ? formatRupiah(day.ma7.value)
                                                            : '—'}
                                                    </dd>
                                                </div>
                                            </dl>

                                            {day.transactions.length > 0 && (
                                                <ul className="space-y-1 rounded-lg border border-line bg-surface-low/50 p-2.5 text-xs">
                                                    {day.transactions.map((tx, idx) => (
                                                        <li
                                                            key={`${tx.receipt_id}-${idx}`}
                                                            className="flex flex-wrap items-baseline justify-between gap-1"
                                                        >
                                                            <AppLink
                                                                href={tx.receipt_url}
                                                                className="font-semibold text-primary underline underline-offset-2"
                                                            >
                                                                {tx.receipt_number}
                                                            </AppLink>
                                                            <span className="text-muted tabular-nums">
                                                                {`${formatDecimal(tx.quantity, 3)} ${tx.unit} × ${formatRupiah(tx.unit_price)}`}
                                                            </span>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}

                                            {day.activeNote && (
                                                <div className="rounded-lg border border-info-border bg-info-bg/70 p-2.5 text-xs">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span className="font-semibold text-ink tabular-nums">
                                                            {`Manual: ${formatRupiah(day.activeNote.price)}/${day.activeNote.unit}`}
                                                        </span>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                openCorrectNote(
                                                                    day.activeNote!,
                                                                    day.noteHistory,
                                                                )
                                                            }
                                                        >
                                                            Koreksi
                                                        </Button>
                                                    </div>
                                                    {day.activeNote.reason && (
                                                        <p className="mt-1 text-[11px] text-muted">
                                                            {day.activeNote.reason}
                                                        </p>
                                                    )}
                                                </div>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}

                        {otherUnitNotes.length > 0 && (
                            <details className="border-t border-line bg-surface-low/40 px-4 py-2.5 text-xs text-muted">
                                <summary className="cursor-pointer font-medium">
                                    Catatan pasar satuan lain di luar grafik
                                </summary>
                                <ul className="mt-1.5 space-y-1">
                                    {otherUnitNotes.map((note) => (
                                        <li key={note.id}>
                                            {`${formatCompactDate(note.date)} · ${formatRupiah(note.price)}/${note.unit} · ${note.changed_by}`}
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        )}
                    </section>
                </div>
            )}

            <MarketNoteDialog
                open={noteDialogState.open}
                onOpenChange={(open) => setNoteDialogState((prev) => ({ ...prev, open }))}
                catalog={catalog}
                todayIso={todayIso}
                initialDate={noteDialogState.date}
                initialIngredientId={noteDialogState.ingredientId}
                previousNote={noteDialogState.previousNote}
                noteHistory={noteDialogState.noteHistory}
                onSaved={(info) => {
                    setStatusBanner(info.message);
                    if (selectedItem && info.ingredientId === selectedItem.id) {
                        setReloadTick((t) => t + 1);
                    }
                }}
                onRequestReload={() => setReloadTick((t) => t + 1)}
            />
        </div>
    );
}
