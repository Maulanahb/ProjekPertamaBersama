import type { ChartConfiguration } from 'chart.js';
import { useEffect, useId, useMemo, useRef, useState, type KeyboardEvent } from 'react';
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
    formatPeriodMonth,
    formatRupiah,
} from '@/lib/units';
import type {
    PreviousMonthPurchaseReferenceItem,
    PreviousMonthPurchaseReferenceResponse,
} from '@/types/ptmas';
import type { CatalogItem } from './ImportPreviewPanel';

interface PurchaseReferencePanelProps {
    catalog: CatalogItem[];
    startsOn: string;
    onReferenceLoaded?: (data: PreviousMonthPurchaseReferenceResponse | null) => void;
}

const REFERENCE_ENDPOINT = '/admin/price-periods/purchase-reference';
const CHART_SKU_LIMIT = 6;
const MAX_SELECT_SKUS = 100;

function formatPrice(value: number | null): string {
    return value === null ? 'Belum tersedia' : formatRupiah(value);
}

export function previewPreviousCalendarMonth(startsOn: string): {
    label: string;
    start: string;
    end: string;
} | null {
    const match = startsOn.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!match) {
        return null;
    }

    const year = Number(match[1]);
    const month = Number(match[2]);
    const prevYear = month === 1 ? year - 1 : year;
    const prevMonth = month === 1 ? 12 : month - 1;
    const lastDay = new Date(Date.UTC(prevYear, prevMonth, 0)).getUTCDate();
    const mm = String(prevMonth).padStart(2, '0');

    return {
        label: formatPeriodMonth(`${prevYear}-${mm}`),
        start: `${prevYear}-${mm}-01`,
        end: `${prevYear}-${mm}-${String(lastDay).padStart(2, '0')}`,
    };
}

function dayOfMonth(isoDate: string): number {
    return Number(isoDate.slice(8, 10));
}

function formatDayTick(yearMonthPrefix: string, rawDay: number): string {
    const day = String(Math.round(rawDay)).padStart(2, '0');
    return formatCompactDate(`${yearMonthPrefix}-${day}`).replace(/\s+\d{4}$/, '');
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
    const yearMonthPrefix = referenceStart.slice(0, 7);
    const minDay = dayOfMonth(referenceStart) || 1;
    const maxDay = dayOfMonth(referenceEnd) || 31;

    const comparablePoints = useMemo(
        () =>
            item.transactions
                .filter((tx) => tx.comparable && tx.normalized_unit_price !== null)
                .map((tx) => {
                    const txDate = tx.purchase_date ?? tx.receipt_date;
                    return {
                        isoDate: txDate,
                        day: dayOfMonth(txDate),
                        price: tx.normalized_unit_price as number,
                        receiptNumber: tx.receipt_number,
                        supplierName: tx.supplier_name,
                        quantity: tx.quantity,
                        unit: tx.unit,
                        isMultiPrice: multiPriceDateSet.has(txDate),
                    };
                })
                .filter((pt) => Number.isFinite(pt.day) && pt.day >= minDay && pt.day <= maxDay)
                .sort((a, b) => a.day - b.day),
        [item.transactions, maxDay, minDay, multiPriceDateSet],
    );

    const dailyAvgByDate = useMemo(
        () =>
            new Map(
                item.daily_trend.map((entry) => [entry.date, entry.weighted_avg_buy_price]),
            ),
        [item.daily_trend],
    );

    const dailyTrendConfig = useMemo<ChartConfiguration<'line'>>(() => {
        const minPrice = comparablePoints.reduce(
            (acc, pt) => Math.min(acc, pt.price),
            Number.POSITIVE_INFINITY,
        );
        const datasets: ChartConfiguration<'line'>['data']['datasets'] = [
            {
                label: `Harga transaksi sebanding (per ${item.unit})`,
                data: comparablePoints.map((pt) => ({ x: pt.day, y: pt.price })),
                showLine: false,
                pointRadius: 5,
                pointHoverRadius: 7,
                pointHitRadius: 12,
                pointBorderWidth: 1.5,
                pointBackgroundColor: comparablePoints.map((pt) =>
                    pt.isMultiPrice ? '#B45309' : '#3E68A8',
                ),
                pointBorderColor: comparablePoints.map((pt) =>
                    pt.isMultiPrice ? '#78350F' : '#FFFFFF',
                ),
            },
        ];

        if (item.daily_trend.length > 1) {
            datasets.push({
                label: 'Rata-rata tertimbang harian',
                data: item.daily_trend
                    .filter((entry) => entry.weighted_avg_buy_price !== null)
                    .map((entry) => ({
                        x: dayOfMonth(entry.date),
                        y: entry.weighted_avg_buy_price as number,
                    })),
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
                            color: '#526074',
                        },
                    },
                    tooltip: {
                        filter: (tooltipItem) => tooltipItem.datasetIndex === 0,
                        callbacks: {
                            title: (items) => {
                                const first = items[0];
                                const point = first ? comparablePoints[first.dataIndex] : undefined;
                                return point
                                    ? `${formatCompactDate(point.isoDate)} · ${point.receiptNumber}`
                                    : '';
                            },
                            label: (ctx) => {
                                const point = comparablePoints[ctx.dataIndex];
                                if (!point) {
                                    return '';
                                }
                                return `Harga: ${formatRupiah(point.price)}/${item.unit} (${formatDecimal(point.quantity, 3)} ${point.unit}, ${point.supplierName})`;
                            },
                            afterLabel: (ctx) => {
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
                        min: minDay,
                        max: maxDay,
                        ticks: {
                            precision: 0,
                            maxTicksLimit: 10,
                            callback: (val) => {
                                const num = Number(val);
                                if (!Number.isInteger(num) || num < minDay || num > maxDay) {
                                    return '';
                                }
                                return formatDayTick(yearMonthPrefix, num);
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
    }, [comparablePoints, dailyAvgByDate, item.daily_trend, item.unit, maxDay, minDay, yearMonthPrefix]);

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
                {`Transaksi pembelian terverifikasi pada ${periodLabel}. Klik nomor penerimaan untuk membuka dokumen sumber.`}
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

            <div className="mt-4 rounded-xl border border-line bg-[#F8FAFC] p-4">
                <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                    <h4 className="text-xs font-bold text-ink">
                        {`Tren Harga Harian Sebanding (per ${item.unit})`}
                    </h4>
                    <span className="text-[11px] text-muted tabular-nums">
                        {`${formatCompactDate(referenceStart)} – ${formatCompactDate(referenceEnd)}`}
                    </span>
                </div>
                {comparablePoints.length > 0 ? (
                    <>
                        <div className="h-[220px]">
                            <ChartCanvas
                                config={dailyTrendConfig}
                                ariaLabel={`Grafik tren harga beli harian ${item.name} per ${item.unit} pada ${periodLabel}`}
                            />
                        </div>
                        <p className="mt-2 text-[11px] text-muted">
                            {item.multi_price_dates.length > 0
                                ? 'Titik cokelat menandakan lebih dari satu harga pada tanggal yang sama tanpa urutan intra-hari.'
                                : 'Satu titik menampilkan satu transaksi sebanding pada tanggal pembeliannya.'}
                        </p>
                    </>
                ) : (
                    <p className="rounded-lg border border-dashed border-line bg-white px-4 py-5 text-center text-xs text-muted">
                        {`Belum ada pembelian dengan satuan sebanding pada ${periodLabel} untuk menampilkan tren harian.`}
                    </p>
                )}
            </div>

            {item.transactions.length === 0 ? (
                <p className="mt-4 text-sm text-muted">
                    {`Belum ada pembelian terverifikasi pada ${periodLabel} untuk SKU ini.`}
                </p>
            ) : (
                <div
                    role="region"
                    tabIndex={0}
                    aria-labelledby={tableCaptionId}
                    className="mt-4 max-h-[60vh] overflow-x-auto rounded-xl border border-line bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                >
                    <table className="w-full min-w-[680px] text-left text-xs tabular-nums text-ink">
                        <caption id={tableCaptionId} className="px-3 py-2.5 text-left font-semibold text-ink">
                            {`Seluruh transaksi ${item.name} periode ${periodLabel}`}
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
        </>
    );
}

export default function PurchaseReferencePanel({
    catalog,
    startsOn,
    onReferenceLoaded,
}: PurchaseReferencePanelProps) {
    const searchInputId = useId();
    const tableCaptionId = useId();
    const [skuQuery, setSkuQuery] = useState('');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [staleNotice, setStaleNotice] = useState('');
    const [data, setData] = useState<PreviousMonthPurchaseReferenceResponse | null>(null);
    const abortRef = useRef<AbortController | null>(null);
    const requestIdRef = useRef(0);
    const prevStartsOnRef = useRef(startsOn);
    const hasDataRef = useRef(false);

    const cancelActiveRequest = () => {
        requestIdRef.current += 1;
        if (abortRef.current) {
            abortRef.current.abort();
            abortRef.current = null;
        }
    };

    useEffect(() => {
        return () => cancelActiveRequest();
    }, []);

    useEffect(() => {
        if (prevStartsOnRef.current !== startsOn) {
            prevStartsOnRef.current = startsOn;
            const hadDataOrLoading = hasDataRef.current || abortRef.current !== null;
            cancelActiveRequest();
            hasDataRef.current = false;
            setData(null);
            setLoading(false);
            setError('');
            setStaleNotice(
                hadDataOrLoading
                    ? 'Tanggal mulai draf berubah. Klik Muat Referensi untuk memeriksa bulan kalender sebelumnya.'
                    : '',
            );
        }
    }, [startsOn]);

    const refWindow = useMemo(() => previewPreviousCalendarMonth(startsOn), [startsOn]);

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
        const hadDataOrLoading = hasDataRef.current || abortRef.current !== null || staleNotice !== '';

        cancelActiveRequest();
        hasDataRef.current = false;
        setSelectedIds(nextIds);
        setData(null);
        setLoading(false);
        setError('');
        setStaleNotice(
            hadDataOrLoading && nextIds.length > 0
                ? 'Pilihan SKU berubah. Klik Muat Referensi untuk memperbarui ringkasan.'
                : '',
        );
    };

    const loadReference = async () => {
        if (!startsOn) {
            cancelActiveRequest();
            hasDataRef.current = false;
            setData(null);
            setLoading(false);
            setError('Isi tanggal mulai draf terlebih dahulu.');
            return;
        }
        if (selectedIds.length === 0) {
            cancelActiveRequest();
            hasDataRef.current = false;
            setData(null);
            setLoading(false);
            setError('Pilih minimal satu SKU untuk melihat referensi.');
            return;
        }

        cancelActiveRequest();
        const requestId = requestIdRef.current;
        const controller = new AbortController();
        abortRef.current = controller;

        hasDataRef.current = false;
        setData(null);
        setLoading(true);
        setError('');
        setStaleNotice('');

        try {
            const params = new URLSearchParams({ starts_on: startsOn });
            for (const id of selectedIds) {
                params.append('ingredient_ids[]', String(id));
            }

            const response = await fetch(`${REFERENCE_ENDPOINT}?${params.toString()}`, {
                method: 'GET',
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            });

            const payload = await response.json().catch(() => null);
            if (requestId !== requestIdRef.current) {
                return;
            }

            if (!response.ok) {
                const firstError =
                    payload && typeof payload === 'object' && 'errors' in payload
                        ? Object.values(payload.errors as Record<string, string[]>).flat()[0]
                        : null;
                setError(
                    firstError ||
                        (payload && typeof payload === 'object' && 'message' in payload
                            ? String(payload.message)
                            : 'Gagal memuat referensi harga beli.'),
                );
                return;
            }

            if (
                !payload ||
                typeof payload !== 'object' ||
                !Array.isArray((payload as { items?: unknown }).items)
            ) {
                setError('Format respons referensi harga beli tidak valid. Silakan muat ulang halaman.');
                return;
            }

            hasDataRef.current = true;
            const parsed = payload as PreviousMonthPurchaseReferenceResponse;
            setData(parsed);
            onReferenceLoaded?.(parsed);
        } catch (err) {
            if ((err as { name?: string })?.name === 'AbortError' || requestId !== requestIdRef.current) {
                return;
            }
            setError('Koneksi gagal saat memuat referensi harga beli.');
        } finally {
            if (requestId === requestIdRef.current) {
                abortRef.current = null;
                setLoading(false);
            }
        }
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
                        backgroundColor: '#3E68A8',
                        borderRadius: 6,
                    },
                    {
                        label: 'Maks',
                        data: chartItems.map((item) => item.max_buy_price),
                        backgroundColor: '#276C55',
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
                            color: '#526074',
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
        <section className="space-y-3 rounded-xl border border-line bg-[#F8FAFC] p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div className="flex flex-wrap items-center gap-2">
                        <h3 className="text-sm font-bold text-ink">
                            Referensi Harga Beli Bulan Sebelumnya
                        </h3>
                        <Badge variant="warning">Khusus Admin · Baca-saja</Badge>
                    </div>
                    <p className="mt-1 text-xs text-muted">
                        {refWindow
                            ? `Acuan bulan sebelumnya: ${refWindow.label} (${formatCompactDate(refWindow.start)} – ${formatCompactDate(refWindow.end)}). `
                            : 'Isi tanggal mulai draf untuk menentukan bulan acuan. '}
                        Hanya baca; tidak mengubah draf atau kontrak terbit.
                    </p>
                </div>
            </div>

            <div className="space-y-2">
                <div className="flex flex-wrap items-end gap-2">
                    <div className="min-w-[200px] flex-1">
                        <label htmlFor={searchInputId} className="mb-1 block text-xs font-semibold text-ink">
                            Cari &amp; Pilih SKU untuk Referensi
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
                        disabled={selectedIds.length === 0 && !data}
                        onClick={() => {
                            cancelActiveRequest();
                            hasDataRef.current = false;
                            setSelectedIds([]);
                            setData(null);
                            setError('');
                            setStaleNotice('');
                            setLoading(false);
                        }}
                    >
                        Kosongkan Pilihan
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        loading={loading}
                        loadingText="Memuat..."
                        disabled={!startsOn || selectedIds.length === 0}
                        onClick={loadReference}
                    >
                        <Icon name="search" className="h-3.5 w-3.5" />
                        <span>{`Muat Referensi (${selectedIds.length})`}</span>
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
                    className="flex items-center gap-2 rounded-lg border border-danger-border bg-danger-bg px-3 py-2 text-xs text-danger-text"
                >
                    <Icon name="alert" className="h-4 w-4 shrink-0" />
                    <span>{error}</span>
                </div>
            )}

            {staleNotice && (
                <p role="status" className="rounded-lg border border-warning-border bg-warning-bg px-3 py-2 text-xs text-warning-text">
                    {staleNotice}
                </p>
            )}

            {data && (
                <div className="space-y-4">
                    <div className="rounded-xl border border-line bg-white p-4">
                        <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                            <h4 className="text-xs font-bold text-ink">
                                {`Ringkasan Min / Rata-rata Tertimbang / Maks · ${data.reference_period_label}`}
                            </h4>
                            <span className="text-[11px] text-muted tabular-nums">
                                {`${formatCompactDate(data.reference_start)} – ${formatCompactDate(data.reference_end)}`}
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
                                    ariaLabel={`Grafik perbandingan harga beli minimum, rata-rata tertimbang, dan maksimum bulan ${data.reference_period_label}`}
                                />
                            </div>
                        ) : (
                            <p className="rounded-lg border border-dashed border-line px-4 py-6 text-center text-xs text-muted">
                                {`Belum ada pembelian dengan satuan sebanding pada ${data.reference_period_label} untuk 6 SKU pertama.`}
                            </p>
                        )}
                    </div>

                    <div
                        role="region"
                        tabIndex={0}
                        aria-labelledby={tableCaptionId}
                        className="max-h-[60vh] overflow-x-auto rounded-xl border border-line bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        <table className="w-full min-w-[740px] text-left text-xs tabular-nums text-ink">
                            <caption id={tableCaptionId} className="px-4 py-2.5 text-left font-bold text-ink">
                                {`Referensi Harga Beli Terverifikasi (${data.items.length} SKU · ${data.reference_period_label})`}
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
                                {data.items.map((item) => (
                                    <tr key={item.ingredient_id} className="hover:bg-[#F8FAFC]">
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
                                                    <span>{`Kosong pada ${data.reference_period_label}`}</span>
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
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </section>
    );
}
