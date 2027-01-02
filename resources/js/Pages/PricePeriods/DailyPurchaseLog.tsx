import type { ChartConfiguration } from 'chart.js';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import ChartCanvas from '@/Components/Charts/ChartCanvas';
import { DateInput, FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox from '@/Components/Ui/Combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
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
    PurchaseMarketNote,
    PurchasePriceTransaction,
} from '@/types/ptmas';
import type { CatalogItem } from './ImportPreviewPanel';
import MarketNoteDialog from './MarketNoteDialog';
import {
    addDaysIso,
    dailyPriceSeries,
    computeComparableStats,
    dayIndexFromStart,
    diffDaysInclusive,
    fetchPurchaseReferenceBatched,
    formatRangeLabel,
    formatShortAxisDate,
    getActiveMarketNoteForDate,
    getNoteHistoryForDate,
    groupMarketNotes,
    isIsoDate,
    lastNDaysRange,
    monthRangeUpToToday,
    previewPreviousCalendarMonth,
    validateReferenceRange,
} from './referenceUtils';

type SourceFilter = '' | 'receipt' | 'note_only' | 'empty';
type HistoryPreset = '7d' | 'this_month' | 'prev_month' | 'custom';

export interface ActiveDraftSummary {
    isOpen: boolean;
    isEditing: boolean;
    customerLabel: string;
    startsOn: string;
    endsOn: string;
}

export interface DailyPurchaseLogProps {
    catalog: CatalogItem[];
    todayIso: string;
    activeDraft: ActiveDraftSummary;
    onUseRangeInDraft: (payload: {
        referenceStart: string;
        referenceEnd: string;
        ingredientId: number;
        ingredientName: string;
    }) => void;
    onInspectItem?: (ingredientId: number) => void;
    canUseInContractDraft?: boolean;
    externalReloadTick?: number;
}

interface DailyRowView {
    catalogItem: CatalogItem;
    refItem: PreviousMonthPurchaseReferenceItem | null;
    receiptCount: number;
    totalQty: number;
    weightedAvg: number | null;
    incompatibleCount: number;
    hasMultiPrice: boolean;
    activeNote: PurchaseMarketNote | null;
    noteHistory: PurchaseMarketNote[];
    sortRank: number;
}

interface DayBreakdownRow {
    date: string;
    transactions: PurchasePriceTransaction[];
    weightedAvg: number | null;
    totalQty: number;
    isMultiPrice: boolean;
    activeNote: PurchaseMarketNote | null;
    noteHistory: PurchaseMarketNote[];
}

export default function DailyPurchaseLog({
    catalog,
    todayIso,
    activeDraft,
    onUseRangeInDraft,
    onInspectItem,
    canUseInContractDraft = true,
    externalReloadTick = 0,
}: DailyPurchaseLogProps) {
    const dateInputId = useId();
    const searchInputId = useId();
    const sourceFilterId = useId();
    const tableCaptionId = useId();

    const [selectedDate, setSelectedDate] = useState(todayIso);
    const [dateError, setDateError] = useState('');
    const [searchQuery, setSearchQuery] = useState('');
    const [sourceFilter, setSourceFilter] = useState<SourceFilter>('');

    const [dailyDataById, setDailyDataById] = useState<
        Record<number, PreviousMonthPurchaseReferenceItem>
    >({});
    const [loadedDate, setLoadedDate] = useState<string | null>(null);
    const [lastUpdatedAt, setLastUpdatedAt] = useState<string | null>(null);
    const [dailyLoading, setDailyLoading] = useState(false);
    const [dailyError, setDailyError] = useState('');
    const [reloadTick, setReloadTick] = useState(0);
    const [statusBanner, setStatusBanner] = useState('');
    const [highlightedIngredientId, setHighlightedIngredientId] = useState<number | null>(null);

    const dailyAbortRef = useRef<AbortController | null>(null);
    const dailyReqIdRef = useRef(0);
    const visibleRowButton = (id: number) =>
        Array.from(document.querySelectorAll<HTMLButtonElement>(`[data-daily-sku="${id}"]`))
            .find((button) => button.getClientRects().length > 0);
    const savedScrollYRef = useRef<number>(0);
    const restoreFocusIngredientIdRef = useRef<number | null>(null);
    const pendingFocusAfterSaveRef = useRef<number | null>(null);

    // Side panel riwayat bahan
    const [historyItem, setHistoryItem] = useState<CatalogItem | null>(null);
    const [historyPreset, setHistoryPreset] = useState<HistoryPreset>('this_month');
    const [historyDraftStart, setHistoryDraftStart] = useState('');
    const [historyDraftEnd, setHistoryDraftEnd] = useState('');
    const [historyAppliedRange, setHistoryAppliedRange] = useState<{
        start: string;
        end: string;
    } | null>(null);
    const [historyRangeError, setHistoryRangeError] = useState<{
        start: string | null;
        end: string | null;
        range: string | null;
    }>({ start: null, end: null, range: null });
    const [historyData, setHistoryData] = useState<PreviousMonthPurchaseReferenceItem | null>(null);
    const [historyLoading, setHistoryLoading] = useState(false);
    const [historyError, setHistoryError] = useState('');
    const [historyReloadTick, setHistoryReloadTick] = useState(0);
    const historyAbortRef = useRef<AbortController | null>(null);
    const historyReqIdRef = useRef(0);
    const historyHeadingRef = useRef<HTMLHeadingElement>(null);

    // Dialog catat / koreksi catatan pasar
    const [noteDialogState, setNoteDialogState] = useState<{
        open: boolean;
        date: string;
        ingredientId: number | null;
        previousNote: PurchaseMarketNote | null;
        noteHistory: PurchaseMarketNote[];
    }>({
        open: false,
        date: todayIso,
        ingredientId: null,
        previousNote: null,
        noteHistory: [],
    });

    // Dialog konfirmasi jika draf sudah terbuka saat "Gunakan rentang di draf"
    const [confirmUseRange, setConfirmUseRange] = useState(false);

    useEffect(() => {
        return () => {
            dailyAbortRef.current?.abort();
            historyAbortRef.current?.abort();
        };
    }, []);

    // Muat data harian untuk seluruh katalog aktif (batch <=100)
    useEffect(() => {
        if (!isIsoDate(selectedDate)) {
            return;
        }
        if (selectedDate > todayIso) {
            setDateError('Tanggal tidak boleh di masa depan.');
            return;
        }
        setDateError('');

        if (catalog.length === 0) {
            setDailyDataById({});
            setLoadedDate(selectedDate);
            setDailyLoading(false);
            return;
        }

        dailyAbortRef.current?.abort();
        const controller = new AbortController();
        dailyAbortRef.current = controller;
        const reqId = ++dailyReqIdRef.current;

        setDailyLoading(true);
        setDailyError('');
        // Kosongkan data lama agar angka tanggal sebelumnya tidak tampil di bawah tanggal baru.
        if (loadedDate !== selectedDate) {
            setDailyDataById({});
            setLoadedDate(null);
        }

        void (async () => {
            try {
                const res = await fetchPurchaseReferenceBatched({
                    startsOn: selectedDate,
                    ingredientIds: catalog.map((c) => c.id),
                    referenceStart: selectedDate,
                    referenceEnd: selectedDate,
                    signal: controller.signal,
                });
                if (reqId !== dailyReqIdRef.current) {
                    return;
                }
                const nextMap: Record<number, PreviousMonthPurchaseReferenceItem> = {};
                for (const item of res.items) {
                    nextMap[item.ingredient_id] = item;
                }
                setDailyDataById(nextMap);
                setLoadedDate(selectedDate);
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
                    reqId !== dailyReqIdRef.current
                ) {
                    return;
                }
                setDailyError(
                    err instanceof Error
                        ? err.message
                        : 'Gagal memuat data harga beli harian.',
                );
            } finally {
                if (reqId === dailyReqIdRef.current) {
                    dailyAbortRef.current = null;
                    setDailyLoading(false);
                }
            }
        })();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selectedDate, todayIso, catalog, reloadTick, externalReloadTick]);

    // Pulihkan fokus ke baris yang baru disimpan catatan pasarnya
    useEffect(() => {
        if (dailyLoading || pendingFocusAfterSaveRef.current === null) {
            return;
        }
        const targetId = pendingFocusAfterSaveRef.current;
        pendingFocusAfterSaveRef.current = null;
        window.requestAnimationFrame(() => {
            const btn = visibleRowButton(targetId);
            if (btn) {
                btn.scrollIntoView({ behavior: 'smooth', block: 'center' });
                btn.focus({ preventScroll: true });
            }
        });
    }, [dailyLoading, loadedDate, reloadTick]);

    // Muat data riwayat satu bahan untuk rentang terpilih
    useEffect(() => {
        if (!historyItem || !historyAppliedRange) {
            return;
        }

        historyAbortRef.current?.abort();
        const controller = new AbortController();
        historyAbortRef.current = controller;
        const reqId = ++historyReqIdRef.current;

        setHistoryLoading(true);
        setHistoryError('');
        setHistoryData(null);

        void (async () => {
            try {
                const res = await fetchPurchaseReferenceBatched({
                    startsOn: historyAppliedRange.end,
                    ingredientIds: [historyItem.id],
                    referenceStart: historyAppliedRange.start,
                    referenceEnd: historyAppliedRange.end,
                    signal: controller.signal,
                });
                if (reqId !== historyReqIdRef.current) {
                    return;
                }
                setHistoryData(res.items[0] ?? null);
            } catch (err) {
                if (
                    (err as { name?: string })?.name === 'AbortError' ||
                    reqId !== historyReqIdRef.current
                ) {
                    return;
                }
                setHistoryError(
                    err instanceof Error
                        ? err.message
                        : 'Gagal memuat riwayat harga bahan.',
                );
            } finally {
                if (reqId === historyReqIdRef.current) {
                    historyAbortRef.current = null;
                    setHistoryLoading(false);
                }
            }
        })();
    }, [historyItem, historyAppliedRange, historyReloadTick]);

    // Escape menutup panel riwayat bila tidak ada dialog terbuka
    useEffect(() => {
        if (!historyItem) {
            return;
        }
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && !noteDialogState.open && !confirmUseRange) {
                event.preventDefault();
                closeHistoryPanel();
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [historyItem, noteDialogState.open, confirmUseRange]);

    const openHistoryPanel = (item: CatalogItem) => {
        savedScrollYRef.current = window.scrollY;
        restoreFocusIngredientIdRef.current = item.id;
        const initialRange = monthRangeUpToToday(selectedDate, todayIso);
        setHistoryItem(item);
        setHistoryPreset('this_month');
        setHistoryDraftStart(initialRange.start);
        setHistoryDraftEnd(initialRange.end);
        setHistoryAppliedRange(initialRange);
        setHistoryRangeError({ start: null, end: null, range: null });
        window.requestAnimationFrame(() => {
            historyHeadingRef.current?.focus();
        });
    };

    const closeHistoryPanel = () => {
        const targetId = restoreFocusIngredientIdRef.current;
        const scrollY = savedScrollYRef.current;
        historyAbortRef.current?.abort();
        setHistoryItem(null);
        setHistoryData(null);
        setHistoryError('');
        setConfirmUseRange(false);
        window.requestAnimationFrame(() => {
            window.scrollTo({ top: scrollY, behavior: 'auto' });
            if (targetId !== null) {
                visibleRowButton(targetId)?.focus({ preventScroll: true });
            }
        });
    };

    const applyHistoryRange = (nextStart: string, nextEnd: string, preset: HistoryPreset) => {
        const check = validateReferenceRange(nextStart, nextEnd, todayIso);
        if (check.startError || check.endError || check.rangeError) {
            setHistoryRangeError({
                start: check.startError,
                end: check.endError,
                range: check.rangeError,
            });
            return;
        }
        setHistoryRangeError({ start: null, end: null, range: null });
        setHistoryPreset(preset);
        setHistoryDraftStart(nextStart);
        setHistoryDraftEnd(nextEnd);
        setHistoryAppliedRange({ start: nextStart, end: nextEnd });
    };

    const handleHistoryPreset = (preset: HistoryPreset) => {
        setHistoryPreset(preset);
        setHistoryRangeError({ start: null, end: null, range: null });
        if (preset === '7d') {
            const r = lastNDaysRange(todayIso, 7);
            applyHistoryRange(r.start, r.end, '7d');
        } else if (preset === 'this_month') {
            const r = monthRangeUpToToday(selectedDate, todayIso);
            applyHistoryRange(r.start, r.end, 'this_month');
        } else if (preset === 'prev_month') {
            const prev = previewPreviousCalendarMonth(selectedDate, todayIso);
            if (prev) {
                applyHistoryRange(prev.start, prev.end, 'prev_month');
            }
        }
    };

    const dailyRows = useMemo<DailyRowView[]>(() => {
        const needle = searchQuery.trim().toLowerCase();
        const rows: DailyRowView[] = [];

        for (const catItem of catalog) {
            if (needle && !`#${catItem.id} ${catItem.name} ${catItem.unit}`.toLowerCase().includes(needle)) {
                continue;
            }
            const refItem = loadedDate === selectedDate ? (dailyDataById[catItem.id] ?? null) : null;
            const stats = refItem ? computeComparableStats(refItem) : null;
            const receiptCount = stats?.receiptCount ?? 0;
            const activeNote = refItem
                ? getActiveMarketNoteForDate(refItem.market_notes, selectedDate, catItem.unit)
                : null;
            const noteHistory = refItem
                ? getNoteHistoryForDate(refItem.market_notes, selectedDate, catItem.unit)
                : [];

            const hasReceipt = Boolean(
                refItem && (receiptCount > 0 || refItem.transactions.length > 0),
            );
            const hasNote = activeNote !== null;

            if (sourceFilter === 'receipt' && !hasReceipt) {
                continue;
            }
            if (sourceFilter === 'note_only' && !(hasNote && !hasReceipt)) {
                continue;
            }
            if (sourceFilter === 'empty' && (hasReceipt || hasNote)) {
                continue;
            }

            const sortRank = hasReceipt ? 0 : hasNote ? 1 : 2;
            rows.push({
                catalogItem: catItem,
                refItem,
                receiptCount,
                totalQty: stats?.totalQty ?? 0,
                weightedAvg: stats?.weightedAvg ?? null,
                incompatibleCount: stats?.excludedCount ?? 0,
                hasMultiPrice: Boolean(
                    refItem && refItem.multi_price_dates.includes(selectedDate),
                ),
                activeNote,
                noteHistory,
                sortRank,
            });
        }

        rows.sort(
            (a, b) =>
                a.sortRank - b.sortRank ||
                a.catalogItem.name.localeCompare(b.catalogItem.name, 'id'),
        );
        return rows;
    }, [catalog, dailyDataById, loadedDate, selectedDate, searchQuery, sourceFilter]);

    const dailySummary = useMemo(() => {
        let withReceipt = 0;
        let noteOnly = 0;
        let empty = 0;
        if (loadedDate === selectedDate) {
            for (const item of catalog) {
                const ref = dailyDataById[item.id];
                const hasTx = Boolean(ref && ref.transactions.length > 0);
                const hasNote = Boolean(
                    ref && getActiveMarketNoteForDate(ref.market_notes, selectedDate, item.unit),
                );
                if (hasTx) {
                    withReceipt += 1;
                } else if (hasNote) {
                    noteOnly += 1;
                } else {
                    empty += 1;
                }
            }
        }
        return { withReceipt, noteOnly, empty };
    }, [catalog, dailyDataById, loadedDate, selectedDate]);

    const openCreateNote = (item?: CatalogItem, dateOverride?: string) => {
        setNoteDialogState({
            open: true,
            date: dateOverride || selectedDate,
            ingredientId: item?.id ?? null,
            previousNote: null,
            noteHistory: [],
        });
    };

    const openCorrectNote = (
        item: CatalogItem,
        activeNote: PurchaseMarketNote,
        history: PurchaseMarketNote[],
    ) => {
        setNoteDialogState({
            open: true,
            date: activeNote.date,
            ingredientId: item.id,
            previousNote: activeNote,
            noteHistory: history,
        });
    };

    const handleNoteSaved = (info: { ingredientId: number; date: string; message: string }) => {
        setHighlightedIngredientId(info.ingredientId);
        setStatusBanner(info.message);
        if (info.date === selectedDate) {
            pendingFocusAfterSaveRef.current = info.ingredientId;
        }
        setReloadTick((t) => t + 1);
        if (historyItem && historyItem.id === info.ingredientId) {
            setHistoryReloadTick((t) => t + 1);
        }
        window.setTimeout(() => {
            setHighlightedIngredientId((cur) => (cur === info.ingredientId ? null : cur));
        }, 4500);
    };

    const historyStats = useMemo(
        () => (historyData ? computeComparableStats(historyData) : null),
        [historyData],
    );

    const historyNoteGroups = useMemo(
        () => groupMarketNotes(historyData?.market_notes).filter(
            (group) => group.unit.trim().toLowerCase() === historyData?.unit.trim().toLowerCase(),
        ),
        [historyData],
    );

    const historyDayBreakdowns = useMemo<DayBreakdownRow[]>(() => {
        if (!historyData || !historyAppliedRange) {
            return [];
        }
        const txByDate = new Map<string, PurchasePriceTransaction[]>();
        for (const tx of historyData.transactions) {
            const d = tx.purchase_date ?? tx.receipt_date;
            const list = txByDate.get(d) ?? [];
            list.push(tx);
            txByDate.set(d, list);
        }
        const trendByDate = new Map(
            historyData.daily_trend.map((pt) => [pt.date, pt]),
        );
        const noteGroupByDate = new Map(
            historyNoteGroups.map((g) => [g.date, g]),
        );
        const allDates = new Set<string>([
            ...txByDate.keys(),
            ...noteGroupByDate.keys(),
        ]);

        return Array.from(allDates)
            .sort((a, b) => b.localeCompare(a))
            .map((date) => {
                const txs = txByDate.get(date) ?? [];
                const trend = trendByDate.get(date);
                const noteGrp = noteGroupByDate.get(date);
                const totalQty = txs
                    .filter((t) => t.comparable)
                    .reduce((acc, t) => acc + (t.normalized_quantity ?? 0), 0);
                return {
                    date,
                    transactions: txs,
                    weightedAvg: trend?.weighted_avg_buy_price ?? null,
                    totalQty: Number(totalQty.toFixed(3)),
                    isMultiPrice: Boolean(
                        trend?.is_multi_price ||
                            historyData.multi_price_dates.includes(date),
                    ),
                    activeNote: noteGrp?.active ?? null,
                    noteHistory: noteGrp ? [noteGrp.active, ...noteGrp.history] : [],
                };
            });
    }, [historyData, historyAppliedRange, historyNoteGroups]);

    const historyChartConfig = useMemo<ChartConfiguration<'line'> | null>(() => {
        if (!historyData || !historyAppliedRange) {
            return null;
        }
        const totalDays = Math.max(
            1,
            diffDaysInclusive(historyAppliedRange.start, historyAppliedRange.end),
        );
        const crossesYear =
            historyAppliedRange.start.slice(0, 4) !== historyAppliedRange.end.slice(0, 4);
        const avgSeries = dailyPriceSeries(historyData.daily_trend, historyAppliedRange.start);

        const notePoints = historyNoteGroups
            .map((g) => ({
                x: dayIndexFromStart(g.date, historyAppliedRange.start),
                y: g.active.price,
                date: g.date,
                unit: g.unit,
                changedBy: g.active.changed_by,
            }))
            .filter((pt) => pt.x >= 0 && pt.x < totalDays);

        const hasAvg = avgSeries.some((pt) => pt.y !== null);
        if (!hasAvg && notePoints.length === 0) {
            return null;
        }

        const datasets: ChartConfiguration<'line'>['data']['datasets'] = [];
        if (hasAvg) {
            datasets.push({
                label: `Rata-rata beli (per ${historyData.unit})`,
                data: avgSeries as Array<{ x: number; y: number }>,
                spanGaps: false,
                borderColor: '#B91C1C',
                backgroundColor: '#B91C1C',
                borderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                pointHitRadius: 12,
                tension: 0,
                fill: false,
            });
        }
        if (notePoints.length > 0) {
            datasets.push({
                label: 'Catatan pasar manual',
                data: notePoints.map((pt) => ({ x: pt.x, y: pt.y })),
                showLine: false,
                pointStyle: 'triangle',
                pointRadius: 6,
                pointHoverRadius: 8,
                pointHitRadius: 12,
                pointBackgroundColor: '#15803D',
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
                        callbacks: {
                            title: (items) => {
                                const first = items[0];
                                if (!first) {
                                    return '';
                                }
                                const xVal = Math.round(Number(first.parsed.x));
                                return formatCompactDate(
                                    addDaysIso(historyAppliedRange.start, xVal),
                                );
                            },
                            label: (ctx) => {
                                if ((ctx.dataset.label ?? '').startsWith('Catatan pasar')) {
                                    const pt = notePoints[ctx.dataIndex];
                                    return pt
                                        ? `Catatan manual: ${formatRupiah(pt.y)}/${pt.unit} (${pt.changedBy})`
                                        : '';
                                }
                                return ctx.parsed.y !== null
                                    ? `Rata-rata beli: ${formatRupiah(Number(ctx.parsed.y))}/${historyData.unit}`
                                    : '';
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
                            maxTicksLimit: 8,
                            callback: (val) => {
                                const num = Math.round(Number(val));
                                if (!Number.isInteger(Number(val)) || num < 0 || num >= totalDays) {
                                    return '';
                                }
                                return formatShortAxisDate(
                                    addDaysIso(historyAppliedRange.start, num),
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
    }, [historyData, historyAppliedRange, historyNoteGroups]);

    const historyRangePending = historyAppliedRange &&
        (historyAppliedRange.start !== historyDraftStart || historyAppliedRange.end !== historyDraftEnd);
    const handleRequestUseRangeInDraft = () => {
        if (!historyItem || !historyAppliedRange || historyRangePending) {
            return;
        }
        if (activeDraft.isOpen) {
            setConfirmUseRange(true);
            return;
        }
        onUseRangeInDraft({
            referenceStart: historyAppliedRange.start,
            referenceEnd: historyAppliedRange.end,
            ingredientId: historyItem.id,
            ingredientName: historyItem.name,
        });
    };

    const confirmApplyRangeToOpenDraft = () => {
        if (!historyItem || !historyAppliedRange) {
            return;
        }
        setConfirmUseRange(false);
        onUseRangeInDraft({
            referenceStart: historyAppliedRange.start,
            referenceEnd: historyAppliedRange.end,
            ingredientId: historyItem.id,
            ingredientName: historyItem.name,
        });
    };

    const renderSourceBadge = (row: DailyRowView) => {
        if (row.receiptCount > 0 && row.activeNote) {
            return (
                <div className="flex flex-wrap gap-1">
                    <Badge variant="success">{`${row.receiptCount} nota`}</Badge>
                    <Badge variant="info">Catatan</Badge>
                </div>
            );
        }
        if (row.receiptCount > 0) {
            return <Badge variant="success">{`${row.receiptCount} nota`}</Badge>;
        }
        if (row.refItem && row.refItem.transactions.length > 0) {
            return <Badge variant="warning">Satuan beda</Badge>;
        }
        if (row.activeNote) {
            return <Badge variant="info">Manual</Badge>;
        }
        return <Badge variant="neutral">Belum dicatat</Badge>;
    };

    return (
        <div className="space-y-4">
            <div className="bento-card p-4">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div className="grid flex-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="flex items-end gap-2 sm:col-span-2 lg:col-span-1">
                            <Button
                                type="button"
                                size="sm"
                                variant={selectedDate === todayIso ? 'secondary' : 'outline'}
                                className="h-[34px] shrink-0"
                                onClick={() => {
                                    setDateError('');
                                    setSelectedDate(todayIso);
                                }}
                            >
                                Hari ini
                            </Button>
                            <div className="min-w-0 flex-1">
                                <label
                                    htmlFor={dateInputId}
                                    className="mb-1 block text-xs font-semibold text-ink"
                                >
                                    Tanggal beli
                                </label>
                                <DateInput
                                    id={dateInputId}
                                    max={todayIso}
                                    value={selectedDate}
                                    onChange={(iso) => {
                                        if (iso && iso > todayIso) {
                                            setDateError('Tanggal tidak boleh di masa depan.');
                                            return;
                                        }
                                        setDateError('');
                                        if (iso) {
                                            setSelectedDate(iso);
                                        }
                                    }}
                                />
                            </div>
                        </div>

                        <div>
                            <label
                                htmlFor={searchInputId}
                                className="mb-1 block text-xs font-semibold text-ink"
                            >
                                Cari bahan
                            </label>
                            <input
                                id={searchInputId}
                                type="search"
                                placeholder="Cari nama atau #kode..."
                                autoCorrect="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                className={`${FORM_INPUT_CLASS} h-[34px] py-1 text-xs`}
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                            />
                        </div>

                        <div>
                            <label
                                htmlFor={sourceFilterId}
                                className="mb-1 block text-xs font-semibold text-ink"
                            >
                                Sumber harga
                            </label>
                            <Combobox
                                id={sourceFilterId}
                                value={sourceFilter}
                                clearable
                                options={[
                                    { value: '', label: 'Semua sumber', keywords: 'semua all' },
                                    { value: 'receipt', label: 'Ada nota', keywords: 'nota penerimaan receipt' },
                                    { value: 'note_only', label: 'Hanya catatan', keywords: 'catatan manual harian' },
                                    { value: 'empty', label: 'Belum dicatat', keywords: 'kosong belum' },
                                ]}
                                onValueChange={(val) => setSourceFilter(val as SourceFilter)}
                                placeholder="Cari sumber harga..."
                                className="h-[34px] py-1 text-xs"
                            />
                        </div>

                        <div className="flex items-end justify-start lg:justify-end">
                            <Button
                                type="button"
                                variant="primary"
                                size="sm"
                                className="h-[34px] w-full sm:w-auto"
                                onClick={() => openCreateNote()}
                            >
                                <Icon name="plus" className="h-3.5 w-3.5" />
                                <span>Catat harga pasar</span>
                            </Button>
                        </div>
                    </div>
                </div>

                {dateError && (
                    <p role="alert" className="mt-2 text-xs text-danger-text">
                        {dateError}
                    </p>
                )}

                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2.5 text-xs text-muted">
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 tabular-nums">
                        <span className="font-semibold text-ink">
                            {formatCompactDate(selectedDate)}
                        </span>
                        <span>{`${dailySummary.withReceipt} bahan ada nota`}</span>
                        <span>{`${dailySummary.noteOnly} bahan catatan manual`}</span>
                        <span>{`${dailySummary.empty} bahan belum dicatat (dari ${catalog.length} bahan aktif)`}</span>
                    </div>
                    <div className="flex items-center gap-2">
                        {dailyLoading && loadedDate === selectedDate ? (
                            <span role="status" className="text-[11px] font-medium text-muted">
                                Memperbarui data...
                            </span>
                        ) : (
                            lastUpdatedAt &&
                            loadedDate === selectedDate && (
                                <span className="text-[11px] tabular-nums">
                                    {`Diperbarui pukul ${lastUpdatedAt}`}
                                </span>
                            )
                        )}
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={dailyLoading}
                            onClick={() => setReloadTick((t) => t + 1)}
                        >
                            <Icon name="rotate-ccw" className="h-3 w-3" />
                            <span>Muat ulang</span>
                        </Button>
                    </div>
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

            {dailyError && (
                <div
                    role="alert"
                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-danger-border bg-danger-bg px-4 py-3 text-xs text-danger-text"
                >
                    <div className="flex items-center gap-2">
                        <Icon name="alert" className="h-4 w-4 shrink-0" />
                        <span>{dailyError}</span>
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

            <div
                className={
                    historyItem
                        ? 'grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_440px] xl:grid-cols-[minmax(0,1fr)_500px]'
                        : 'grid grid-cols-1 gap-4'
                }
            >
                {/* Daftar Harian */}
                <div
                    className={`bento-card min-w-0 overflow-hidden transition-opacity ${
                        dailyLoading && loadedDate === selectedDate ? 'opacity-60' : 'opacity-100'
                    }`}
                >
                    {dailyLoading && loadedDate !== selectedDate ? (
                        <p role="status" className="px-5 py-10 text-center text-sm text-muted">
                            {`Memuat harga beli harian untuk ${formatCompactDate(selectedDate)}...`}
                        </p>
                    ) : dailyError && loadedDate !== selectedDate ? (
                        <p className="p-4 text-sm text-muted">Data untuk tanggal ini belum dapat ditampilkan.</p>
                    ) : dailyRows.length === 0 ? (
                        <p className="px-5 py-10 text-center text-sm text-muted">
                            Tidak ada bahan yang cocok dengan pencarian atau filter sumber ini.
                        </p>
                    ) : (
                        <>
                            {/* Desktop / Tablet table */}
                            <div
                                tabIndex={0}
                                role="region"
                                aria-labelledby={tableCaptionId}
                                className="table-region hidden max-h-[68vh] overflow-auto md:block"
                            >
                                <table className="w-full min-w-[660px] text-left text-sm tabular-nums">
                                    <caption id={tableCaptionId} className="sr-only">
                                        {`Daftar harga beli harian ${formatCompactDate(selectedDate)}`}
                                    </caption>
                                    <thead className="sticky top-0 z-20 border-b border-line bg-surface-low text-xs font-semibold text-muted">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="sticky left-0 z-30 bg-surface-low px-4 py-3"
                                            >
                                                Bahan
                                            </th>
                                            <th scope="col" className="px-3 py-3 text-right">
                                                Dibeli
                                            </th>
                                            <th scope="col" className="px-3 py-3 text-right">
                                                Beli rata-rata
                                            </th>
                                            <th scope="col" className="px-3 py-3 text-right">
                                                Catatan pasar
                                            </th>
                                            <th scope="col" className="px-3 py-3">
                                                Sumber
                                            </th>
                                            <th scope="col" className="px-4 py-3 text-right">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {dailyRows.map((row) => {
                                            const item = row.catalogItem;
                                            const isSelected = historyItem?.id === item.id;
                                            const isHighlighted = highlightedIngredientId === item.id;
                                            const rowBg = isHighlighted
                                                ? 'bg-success-bg/50'
                                                : isSelected
                                                  ? 'bg-primary-soft/50'
                                                  : 'bg-white hover:bg-surface-low/60';
                                            return (
                                                <tr key={item.id} className={rowBg}>
                                                    <th
                                                        scope="row"
                                                        className={`sticky left-0 z-10 px-4 py-3 font-medium text-ink ${rowBg}`}
                                                    >
                                                        <button
                                                            data-daily-sku={item.id}
                                                            type="button"
                                                            onClick={() => openHistoryPanel(item)}
                                                            className="text-left font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary"
                                                        >
                                                            <span className="sr-only">
                                                                Lihat riwayat{' '}
                                                            </span>
                                                            {item.name}
                                                            <span className="ml-1 font-normal text-muted">
                                                                {`/ ${item.unit}`}
                                                            </span>
                                                        </button>
                                                        {row.hasMultiPrice && (
                                                            <p className="mt-0.5 text-[11px] font-normal text-warning-text">
                                                                Multi-harga hari ini
                                                            </p>
                                                        )}
                                                        {row.incompatibleCount > 0 && (
                                                            <p className="mt-0.5 text-[11px] font-normal text-warning-text">
                                                                {`${row.incompatibleCount} nota satuan berbeda`}
                                                            </p>
                                                        )}
                                                    </th>
                                                    <td className="whitespace-nowrap px-3 py-3 text-right text-ink">
                                                        {row.receiptCount > 0
                                                            ? `${formatDecimal(row.totalQty, 3)} ${item.unit}`
                                                            : '—'}
                                                    </td>
                                                    <td className="whitespace-nowrap px-3 py-3 text-right font-semibold text-ink">
                                                        {row.weightedAvg !== null
                                                            ? formatRupiah(row.weightedAvg)
                                                            : '—'}
                                                    </td>
                                                    <td className="whitespace-nowrap px-3 py-3 text-right text-ink">
                                                        {row.activeNote ? (
                                                            <div>
                                                                <span className="font-semibold">
                                                                    {formatRupiah(row.activeNote.price)}
                                                                </span>
                                                                {row.noteHistory.length > 1 && (
                                                                    <span className="block text-[11px] text-muted">
                                                                        {`${row.noteHistory.length} versi`}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        ) : (
                                                            '—'
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-3">
                                                        {renderSourceBadge(row)}
                                                    </td>
                                                    <td className="whitespace-nowrap px-4 py-3 text-right">
                                                        {row.activeNote ? (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    openCorrectNote(
                                                                        item,
                                                                        row.activeNote!,
                                                                        row.noteHistory,
                                                                    )
                                                                }
                                                            >
                                                                Koreksi
                                                            </Button>
                                                        ) : (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => openCreateNote(item)}
                                                            >
                                                                Catat
                                                            </Button>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Mobile stacked cards (360-430px tanpa overflow horizontal) */}
                            <ul className="divide-y divide-line md:hidden">
                                {dailyRows.map((row) => {
                                    const item = row.catalogItem;
                                    const isHighlighted = highlightedIngredientId === item.id;
                                    return (
                                        <li
                                            key={item.id}
                                            className={`space-y-2.5 p-4 ${isHighlighted ? 'bg-success-bg/50' : 'bg-white'}`}
                                        >
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    <button
                                                        type="button"
                                                        data-daily-sku={item.id}
                                                        onClick={() => openHistoryPanel(item)}
                                                        className="text-left text-sm font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary"
                                                    >
                                                        {item.name}
                                                        <span className="ml-1 font-normal text-muted">
                                                            {`/ ${item.unit}`}
                                                        </span>
                                                    </button>
                                                </div>
                                                {renderSourceBadge(row)}
                                            </div>
                                            <dl className="grid grid-cols-3 gap-2 text-xs tabular-nums">
                                                <div>
                                                    <dt className="text-muted">Dibeli</dt>
                                                    <dd className="font-medium text-ink">
                                                        {row.receiptCount > 0
                                                            ? `${formatDecimal(row.totalQty, 3)} ${item.unit}`
                                                            : '—'}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-muted">Rata-rata</dt>
                                                    <dd className="font-semibold text-ink">
                                                        {row.weightedAvg !== null
                                                            ? formatRupiah(row.weightedAvg)
                                                            : '—'}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt className="text-muted">Catatan</dt>
                                                    <dd className="font-semibold text-ink">
                                                        {row.activeNote
                                                            ? formatRupiah(row.activeNote.price)
                                                            : '—'}
                                                    </dd>
                                                </div>
                                            </dl>
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="secondary"
                                                    onClick={() => openHistoryPanel(item)}
                                                >
                                                    Lihat riwayat
                                                </Button>
                                                {row.activeNote ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            openCorrectNote(
                                                                item,
                                                                row.activeNote!,
                                                                row.noteHistory,
                                                            )
                                                        }
                                                    >
                                                        Koreksi
                                                    </Button>
                                                ) : (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => openCreateNote(item)}
                                                    >
                                                        Catat
                                                    </Button>
                                                )}
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                        </>
                    )}
                </div>

                {/* Panel Riwayat Satu Bahan: samping daftar (lg+) / layar penuh (HP) */}
                {historyItem && (
                    <aside
                        aria-label={`Riwayat harga ${historyItem.name}`}
                        className="fixed inset-0 z-40 flex flex-col overflow-y-auto bg-white lg:static lg:z-auto lg:max-h-[76vh] lg:rounded-card lg:border lg:border-line lg:shadow-bento"
                    >
                        <div className="sticky top-0 z-20 flex items-start justify-between gap-3 border-b border-line bg-white px-4 py-3.5">
                            <div className="min-w-0">
                                <h2
                                    ref={historyHeadingRef}
                                    tabIndex={-1}
                                    className="truncate text-base font-bold text-ink focus:outline-none"
                                >
                                    {`${historyItem.name} per ${historyItem.unit}`}
                                </h2>
                                {historyAppliedRange && (
                                    <p className="mt-0.5 text-xs text-muted tabular-nums">
                                        {formatRangeLabel(
                                            historyAppliedRange.start,
                                            historyAppliedRange.end,
                                        )}
                                    </p>
                                )}
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                className="shrink-0"
                                onClick={closeHistoryPanel}
                            >
                                <Icon name="arrow-left" className="h-3.5 w-3.5 lg:hidden" />
                                <span className="lg:hidden">Kembali</span>
                                <span className="hidden lg:inline">Tutup</span>
                            </Button>
                        </div>

                        <div className="flex-1 space-y-4 p-4">
                            {/* Pilihan rentang */}
                            <div className="space-y-2.5 rounded-xl border border-line bg-surface-low/60 p-3">
                                <div className="flex flex-wrap gap-1.5">
                                    {(
                                        [
                                            ['7d', '7 hari terakhir'],
                                            ['this_month', 'Bulan ini'],
                                            ['prev_month', 'Bulan lalu'],
                                            ['custom', 'Pilih tanggal'],
                                        ] as Array<[HistoryPreset, string]>
                                    ).map(([key, label]) => (
                                        <button
                                            key={key}
                                            type="button"
                                            aria-pressed={historyPreset === key}
                                            onClick={() => handleHistoryPreset(key)}
                                            className={`inline-flex min-h-8 items-center rounded-full px-3 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary ${
                                                historyPreset === key
                                                    ? 'bg-primary text-white'
                                                    : 'border border-outline bg-white text-ink hover:bg-surface-low'
                                            }`}
                                        >
                                            {label}
                                        </button>
                                    ))}
                                </div>

                                <div className="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                                    <div>
                                        <label
                                            htmlFor="hist-range-start"
                                            className="mb-1 block text-[11px] font-semibold text-ink"
                                        >
                                            Dari
                                        </label>
                                        <DateInput
                                            id="hist-range-start"
                                            max={todayIso}
                                            value={historyDraftStart}
                                            onChange={(iso) => {
                                                setHistoryPreset('custom');
                                                setHistoryDraftStart(iso);
                                                setHistoryRangeError({
                                                    start: null,
                                                    end: null,
                                                    range: null,
                                                });
                                            }}
                                        />
                                        {historyRangeError.start && (
                                            <p className="mt-0.5 text-[11px] text-danger-text">
                                                {historyRangeError.start}
                                            </p>
                                        )}
                                    </div>
                                    <div>
                                        <label
                                            htmlFor="hist-range-end"
                                            className="mb-1 block text-[11px] font-semibold text-ink"
                                        >
                                            Sampai
                                        </label>
                                        <DateInput
                                            id="hist-range-end"
                                            max={todayIso}
                                            value={historyDraftEnd}
                                            onChange={(iso) => {
                                                setHistoryPreset('custom');
                                                setHistoryDraftEnd(iso);
                                                setHistoryRangeError({
                                                    start: null,
                                                    end: null,
                                                    range: null,
                                                });
                                            }}
                                        />
                                        {historyRangeError.end && (
                                            <p className="mt-0.5 text-[11px] text-danger-text">
                                                {historyRangeError.end}
                                            </p>
                                        )}
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="secondary"
                                        className="h-[34px]"
                                        onClick={() =>
                                            applyHistoryRange(
                                                historyDraftStart,
                                                historyDraftEnd,
                                                'custom',
                                            )
                                        }
                                    >
                                        Terapkan
                                    </Button>
                                </div>
                                {historyRangeError.range && (
                                    <p role="alert" className="text-[11px] text-danger-text">
                                        {historyRangeError.range}
                                    </p>
                                )}
                            </div>

                            {historyLoading && (
                                <p role="status" className="py-6 text-center text-xs text-muted">
                                    Memuat riwayat harga beli...
                                </p>
                            )}

                            {historyError && (
                                <div
                                    role="alert"
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-danger-border bg-danger-bg px-3 py-2.5 text-xs text-danger-text"
                                >
                                    <span>{historyError}</span>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setHistoryReloadTick((t) => t + 1)}
                                    >
                                        Coba lagi
                                    </Button>
                                </div>
                            )}

                            {!historyLoading && historyData && historyStats && (
                                <>
                                    {/* Ringkasan KPI */}
                                    <dl className="grid grid-cols-2 gap-2.5 text-xs tabular-nums">
                                        <div className="col-span-2 rounded-xl border border-line bg-surface-low/70 p-3">
                                            <dt className="text-muted">Rata-rata tertimbang</dt>
                                            <dd className="mt-0.5 text-lg font-bold text-ink">
                                                {historyStats.weightedAvg !== null
                                                    ? `${formatRupiah(historyStats.weightedAvg)}/${historyItem.unit}`
                                                    : 'Belum tersedia'}
                                            </dd>
                                        </div>
                                        <div className="rounded-lg border border-line p-2.5">
                                            <dt className="text-muted">Total jumlah</dt>
                                            <dd className="mt-0.5 font-semibold text-ink">
                                                {historyStats.totalQty > 0
                                                    ? `${formatDecimal(historyStats.totalQty, 3)} ${historyItem.unit}`
                                                    : '—'}
                                            </dd>
                                        </div>
                                        <div className="rounded-lg border border-line p-2.5">
                                            <dt className="text-muted">Nota · Hari beli</dt>
                                            <dd className="mt-0.5 font-semibold text-ink">
                                                {`${historyStats.receiptCount} nota · ${historyStats.purchaseDays} hari`}
                                            </dd>
                                        </div>
                                        <div className="rounded-lg border border-line p-2.5">
                                            <dt className="text-muted">Terendah</dt>
                                            <dd className="mt-0.5 font-semibold text-ink">
                                                {historyStats.minPrice !== null
                                                    ? formatRupiah(historyStats.minPrice)
                                                    : '—'}
                                            </dd>
                                        </div>
                                        <div className="rounded-lg border border-line p-2.5">
                                            <dt className="text-muted">Tertinggi</dt>
                                            <dd className="mt-0.5 font-semibold text-ink">
                                                {historyStats.maxPrice !== null
                                                    ? formatRupiah(historyStats.maxPrice)
                                                    : '—'}
                                            </dd>
                                        </div>
                                    </dl>

                                    {historyStats.latestIsMultiPrice &&
                                        historyStats.latestDate &&
                                        historyStats.latestPriceMin !== null &&
                                        historyStats.latestPriceMax !== null && (
                                            <p className="rounded-lg border border-warning-border bg-warning-bg px-3 py-2 text-xs text-warning-text">
                                                {`Multi-harga pada tanggal terakhir (${formatCompactDate(historyStats.latestDate)}): ${formatRupiah(historyStats.latestPriceMin)}–${formatRupiah(historyStats.latestPriceMax)}/${historyItem.unit}. Urutan waktu intra-hari tidak diasumsikan.`}
                                            </p>
                                        )}

                                    {historyStats.excludedCount > 0 && (
                                        <p className="rounded-lg border border-warning-border bg-warning-bg px-3 py-2 text-xs text-warning-text">
                                            {`${historyStats.excludedCount} baris transaksi dikecualikan karena satuannya tidak sebanding dengan ${historyItem.unit}.`}
                                        </p>
                                    )}

                                    {/* Grafik harian */}
                                    <div className="rounded-xl border border-line bg-white p-3">
                                        <h3 className="mb-2 text-xs font-bold text-ink">
                                            Grafik harian (jeda pada hari tanpa beli)
                                        </h3>
                                        {historyChartConfig ? (
                                            <div className="h-[190px]">
                                                <ChartCanvas
                                                    config={historyChartConfig}
                                                    ariaLabel={`Grafik harga beli harian ${historyItem.name} per ${historyItem.unit}`}
                                                />
                                            </div>
                                        ) : (
                                            <p className="rounded-lg border border-dashed border-line py-6 text-center text-xs text-muted">
                                                Belum ada pembelian terkonfirmasi pada rentang ini.
                                            </p>
                                        )}
                                    </div>

                                    {/* Tabel tanggal aksesibel (tanpa perlu hover) */}
                                    <div className="space-y-2">
                                        <h3 className="text-xs font-bold text-ink">
                                            Rincian per tanggal
                                        </h3>
                                        {historyData.market_notes?.some((note) =>
                                            note.unit.trim().toLowerCase() !== historyData.unit.trim().toLowerCase(),
                                        ) && (
                                            <details className="text-xs text-muted">
                                                <summary className="cursor-pointer">Catatan satuan lain di luar grafik</summary>
                                                {historyData.market_notes.filter((note) =>
                                                    note.unit.trim().toLowerCase() !== historyData.unit.trim().toLowerCase(),
                                                ).map((note) => (
                                                    <p key={note.id}>{formatCompactDate(note.date)} · {formatRupiah(note.price)}/{note.unit} · {note.changed_by}</p>
                                                ))}
                                            </details>
                                        )}
                                        {historyDayBreakdowns.length === 0 ? (
                                            <p className="rounded-lg border border-dashed border-line px-3 py-4 text-center text-xs text-muted">
                                                Tidak ada transaksi terkonfirmasi maupun catatan manual pada rentang ini.
                                            </p>
                                        ) : (
                                            <div className="divide-y divide-line overflow-hidden rounded-xl border border-line">
                                                {historyDayBreakdowns.map((day) => (
                                                    <details
                                                        key={day.date}
                                                        open={day.date === selectedDate}
                                                        className="group bg-white"
                                                    >
                                                        <summary className="flex cursor-pointer items-center justify-between gap-2 px-3 py-2.5 text-xs hover:bg-surface-low/60">
                                                            <div className="min-w-0">
                                                                <span className="font-semibold text-ink">
                                                                    {formatCompactDate(day.date)}
                                                                </span>
                                                                {day.isMultiPrice && (
                                                                    <Badge
                                                                        variant="warning"
                                                                        className="ml-2"
                                                                    >
                                                                        Multi-harga
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                            <div className="shrink-0 text-right tabular-nums">
                                                                {day.weightedAvg !== null ? (
                                                                    <span className="font-semibold text-ink">
                                                                        {formatRupiah(day.weightedAvg)}
                                                                    </span>
                                                                ) : (
                                                                    <span className="text-muted">
                                                                        —
                                                                    </span>
                                                                )}
                                                                {day.activeNote && (
                                                                    <span className="block text-[11px] text-secondary">
                                                                        {`Manual ${formatRupiah(day.activeNote.price)}`}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </summary>
                                                        <div className="space-y-2.5 border-t border-line bg-surface-low/40 px-3 py-2.5 text-xs">
                                                            {day.transactions.length > 0 ? (
                                                                <ul className="space-y-2">
                                                                    {day.transactions.map((tx, idx) => (
                                                                        <li
                                                                            key={`${tx.receipt_id}-${idx}`}
                                                                            className="rounded-lg border border-line bg-white p-2.5"
                                                                        >
                                                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                                                <span className="font-semibold text-ink">
                                                                                    {tx.supplier_name}
                                                                                </span>
                                                                                <AppLink
                                                                                    href={tx.receipt_url}
                                                                                    className="text-[11px] font-semibold text-primary underline underline-offset-2"
                                                                                >
                                                                                    {`Lihat nota ${tx.receipt_number}`}
                                                                                </AppLink>
                                                                            </div>
                                                                            <p className="mt-1 tabular-nums text-muted">
                                                                                {`${formatDecimal(tx.quantity, 3)} ${tx.unit} × ${formatRupiah(tx.unit_price)}`}
                                                                                {tx.comparable &&
                                                                                    tx.normalized_unit_price !== null &&
                                                                                    tx.unit.toLowerCase() !==
                                                                                        historyItem.unit.toLowerCase() &&
                                                                                    ` (${formatRupiah(tx.normalized_unit_price)}/${historyItem.unit})`}
                                                                                {!tx.comparable &&
                                                                                    ' · Satuan tidak sebanding'}
                                                                            </p>
                                                                        </li>
                                                                    ))}
                                                                </ul>
                                                            ) : (
                                                                <p className="text-[11px] text-muted">
                                                                    Tidak ada transaksi terkonfirmasi pada tanggal ini.
                                                                </p>
                                                            )}

                                                            <div className="border-t border-line pt-2">
                                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                                    <span className="font-semibold text-ink">
                                                                        Catatan pasar manual
                                                                    </span>
                                                                    {day.activeNote ? (
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            variant="outline"
                                                                            onClick={() =>
                                                                                openCorrectNote(
                                                                                    historyItem,
                                                                                    day.activeNote!,
                                                                                    day.noteHistory,
                                                                                )
                                                                            }
                                                                        >
                                                                            Koreksi
                                                                        </Button>
                                                                    ) : (
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            variant="outline"
                                                                            onClick={() =>
                                                                                openCreateNote(
                                                                                    historyItem,
                                                                                    day.date,
                                                                                )
                                                                            }
                                                                        >
                                                                            Catat
                                                                        </Button>
                                                                    )}
                                                                </div>
                                                                {day.activeNote ? (
                                                                    <div className="mt-1.5 space-y-1">
                                                                        <p className="font-semibold text-ink tabular-nums">
                                                                            {`${formatRupiah(day.activeNote.price)} / ${day.activeNote.unit}`}
                                                                        </p>
                                                                        <p className="text-[11px] text-muted">
                                                                            {`${formatCompactDateTime(day.activeNote.recorded_at)} · ${day.activeNote.changed_by}`}
                                                                            {day.activeNote.reason
                                                                                ? ` — ${day.activeNote.reason}`
                                                                                : ''}
                                                                        </p>
                                                                        {day.noteHistory.length > 1 && (
                                                                            <ul className="mt-1 space-y-1 border-t border-line pt-1 text-[11px] text-muted">
                                                                                {day.noteHistory
                                                                                    .slice(1)
                                                                                    .map((rev) => (
                                                                                        <li key={rev.id}>
                                                                                            {`Versi lama: ${formatRupiah(rev.price)}/${rev.unit} · ${formatCompactDateTime(rev.recorded_at)} · ${rev.changed_by}`}
                                                                                            {rev.reason
                                                                                                ? ` — ${rev.reason}`
                                                                                                : ''}
                                                                                        </li>
                                                                                    ))}
                                                                            </ul>
                                                                        )}
                                                                    </div>
                                                                ) : (
                                                                    <p className="mt-1 text-[11px] text-muted">
                                                                        Belum ada catatan pasar pada tanggal ini.
                                                                    </p>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </details>
                                                ))}
                                            </div>
                                        )}
                                    </div>

                                    {/* Aksi ke Draf Kontrak */}
                                    <div className="sticky bottom-0 -mx-4 space-y-2 border-t border-line bg-white px-4 py-3">
                                        {historyRangePending && (
                                            <p role="status" className="text-xs text-warning-text">
                                                Terapkan perubahan tanggal sebelum membawa rentang ke draf.
                                            </p>
                                        )}
                                        {onInspectItem && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="w-full"
                                                onClick={() => onInspectItem(historyItem.id)}
                                            >
                                                <Icon name="bar" className="h-4 w-4" />
                                                <span>Buka grafik MA 7 hari</span>
                                            </Button>
                                        )}
                                        {canUseInContractDraft && (
                                            <Button
                                                type="button"
                                                variant="primary"
                                                className="w-full"
                                                disabled={Boolean(historyRangePending)}
                                                onClick={handleRequestUseRangeInDraft}
                                            >
                                                <span>Gunakan rentang di draf</span>
                                                <Icon name="arrow-right" className="h-4 w-4" />
                                            </Button>
                                        )}
                                    </div>
                                </>
                            )}
                        </div>
                    </aside>
                )}
            </div>

            <MarketNoteDialog
                open={noteDialogState.open}
                onOpenChange={(open) => setNoteDialogState((prev) => ({ ...prev, open }))}
                catalog={catalog}
                todayIso={todayIso}
                initialDate={noteDialogState.date}
                initialIngredientId={noteDialogState.ingredientId}
                previousNote={noteDialogState.previousNote}
                noteHistory={noteDialogState.noteHistory}
                onSaved={handleNoteSaved}
                onRequestReload={() => {
                    setReloadTick((t) => t + 1);
                    if (historyItem) {
                        setHistoryReloadTick((t) => t + 1);
                    }
                }}
            />

            <Dialog open={confirmUseRange} onOpenChange={setConfirmUseRange}>
                <DialogContent className="max-w-md">
                    <DialogTitle>Gunakan rentang pada draf terbuka?</DialogTitle>
                    <DialogDescription className="mt-1">
                        Rentang acuan pembelian akan diperbarui pada draf berikut tanpa mengubah harga jual yang sudah diketik atau tanggal kontrak.
                    </DialogDescription>
                    <dl className="mt-3 space-y-1.5 rounded-xl border border-line bg-surface-low/70 p-3 text-xs">
                        <div>
                            <dt className="text-muted">Tujuan draf</dt>
                            <dd className="font-semibold text-ink">
                                {activeDraft.customerLabel || 'Harga Umum (Semua RS)'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted">Periode berlaku</dt>
                            <dd className="font-semibold text-ink tabular-nums">
                                {activeDraft.startsOn && activeDraft.endsOn
                                    ? `${formatCompactDate(activeDraft.startsOn)} – ${formatCompactDate(activeDraft.endsOn)}`
                                    : 'Belum ditentukan'}
                            </dd>
                        </div>
                        {historyAppliedRange && (
                            <div>
                                <dt className="text-muted">Rentang acuan baru</dt>
                                <dd className="font-semibold text-ink tabular-nums">
                                    {formatRangeLabel(
                                        historyAppliedRange.start,
                                        historyAppliedRange.end,
                                    )}
                                </dd>
                            </div>
                        )}
                    </dl>
                    <div className="mt-4 flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setConfirmUseRange(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="primary"
                            onClick={confirmApplyRangeToOpenDraft}
                        >
                            Terapkan ke draf
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        </div>
    );
}
