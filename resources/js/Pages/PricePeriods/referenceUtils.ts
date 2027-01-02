import { getCsrfToken } from '@/lib/navigation';
import { formatCompactDate, formatPeriodMonth } from '@/lib/units';
import type {
    PreviousMonthPurchaseReferenceItem,
    PreviousMonthPurchaseReferenceResponse,
    PurchaseMarketNote,
    PurchasePriceTransaction,
} from '@/types/ptmas';
import { dayIndexFromStart, isIsoDate } from './priceMath';

export {
    MAX_REFERENCE_RANGE_DAYS,
    addDaysIso,
    applyRupiahInputChange,
    caretIndexForSignificantCount,
    computeEstimatedMarginPct,
    computeMovingAverage7d,
    countSignificantInputChars,
    dayIndexFromStart,
    diffDaysInclusive,
    formatRupiahInputLive,
    isIsoDate,
    normalizeRupiahInputValue,
    parseIndonesianPrice,
    suggestPriceFromMargin,
    validateReferenceRange,
    validateTargetMarginInput,
    type DailyTrendMathInput,
    type FormatRupiahInputOptions,
    type MovingAverage7dPoint,
    type MovingAverage7dSeries,
    type RupiahInputChangeResult,
    type RupiahInputSelectionRange,
} from './priceMath';

export const REFERENCE_ENDPOINT = '/admin/price-periods/purchase-reference';
export const MARKET_NOTES_ENDPOINT = '/admin/price-periods/market-notes';
export const MAX_REF_BATCH = 100;

export function getTodayJakartaIso(): string {
    try {
        return new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Jakarta',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
        }).format(new Date());
    } catch {
        const now = new Date();
        return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
    }
}

export function formatShortAxisDate(isoDate: string, showYear: boolean): string {
    const label = formatCompactDate(isoDate);
    return showYear ? label : label.replace(/\s+\d{4}$/, '');
}

/** Sisipkan satu jeda per rentang kosong tanpa membuat titik untuk setiap tanggal kalender. */
export function dailyPriceSeries(trend: PreviousMonthPurchaseReferenceItem['daily_trend'], start: string) {
    const points: Array<{ x: number; y: number | null }> = [];
    for (const entry of trend) {
        const x = dayIndexFromStart(entry.date, start);
        const previous = points.at(-1);
        if (previous && x > previous.x + 1) {
            points.push({ x: previous.x + 1, y: null });
        }
        points.push({ x, y: entry.weighted_avg_buy_price });
    }
    return points;
}

export function formatRangeLabel(startIso: string, endIso: string): string {
    if (!startIso || !endIso) {
        return '';
    }
    if (startIso === endIso) {
        return formatCompactDate(startIso);
    }
    return `${formatCompactDate(startIso)} – ${formatCompactDate(endIso)}`;
}

export function previewPreviousCalendarMonth(
    startsOn: string,
    maxEndIso?: string,
): {
    label: string;
    start: string;
    end: string;
} | null {
    if (!isIsoDate(startsOn)) {
        return null;
    }

    const [year, month] = startsOn.split('-').map(Number);
    const prevYear = month === 1 ? year - 1 : year;
    const prevMonth = month === 1 ? 12 : month - 1;
    const lastDay = new Date(Date.UTC(prevYear, prevMonth, 0)).getUTCDate();
    const mm = String(prevMonth).padStart(2, '0');
    const start = `${prevYear}-${mm}-01`;
    const rawEnd = `${prevYear}-${mm}-${String(lastDay).padStart(2, '0')}`;
    const end = maxEndIso && isIsoDate(maxEndIso) && rawEnd > maxEndIso ? maxEndIso : rawEnd;

    if (end < start) {
        return null;
    }

    return {
        label: formatPeriodMonth(`${prevYear}-${mm}`),
        start,
        end,
    };
}

export function monthRangeUpToToday(anchorIso: string, todayIso: string): { start: string; end: string } {
    const base = isIsoDate(anchorIso) ? anchorIso : todayIso;
    const [year, month] = base.split('-').map(Number);
    const mm = String(month).padStart(2, '0');
    const start = `${year}-${mm}-01`;
    const lastDay = new Date(Date.UTC(year, month, 0)).getUTCDate();
    const monthEnd = `${year}-${mm}-${String(lastDay).padStart(2, '0')}`;
    const end = monthEnd > todayIso ? todayIso : monthEnd;
    return end < start ? { start: todayIso, end: todayIso } : { start, end };
}

export function lastNDaysRange(todayIso: string, days: number): { start: string; end: string } {
    const safeDays = Math.max(1, Math.floor(days));
    const [y, m, d] = todayIso.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d - (safeDays - 1)));
    const start = `${dt.getUTCFullYear()}-${String(dt.getUTCMonth() + 1).padStart(2, '0')}-${String(dt.getUTCDate()).padStart(2, '0')}`;
    return {
        start,
        end: todayIso,
    };
}

export function extractApiErrorMessage(payload: unknown, fallback: string): string {
    if (payload && typeof payload === 'object') {
        const record = payload as { errors?: unknown; message?: unknown };
        if (record.errors && typeof record.errors === 'object') {
            const messages = Object.values(record.errors)
                .flatMap((val) => (Array.isArray(val) ? val : [val]))
                .map((val) => String(val).trim())
                .filter(Boolean);
            if (messages.length > 0) {
                return messages.join(' ');
            }
        }
        if (typeof record.message === 'string' && record.message.trim()) {
            return record.message.trim();
        }
    }
    return fallback;
}

export interface FetchReferenceParams {
    startsOn: string;
    ingredientIds: number[];
    referenceStart?: string;
    referenceEnd?: string;
    signal?: AbortSignal;
}

export async function fetchPurchaseReferenceBatched({
    startsOn,
    ingredientIds,
    referenceStart,
    referenceEnd,
    signal,
}: FetchReferenceParams): Promise<PreviousMonthPurchaseReferenceResponse> {
    const uniqueIds = Array.from(new Set(ingredientIds)).filter((id) => Number.isInteger(id) && id > 0);
    if (uniqueIds.length === 0) {
        throw new Error('Pilih minimal satu bahan untuk memuat referensi pembelian.');
    }

    const useCustomRange = Boolean(referenceStart && referenceEnd);
    let baseResponse: PreviousMonthPurchaseReferenceResponse | null = null;
    const items: PreviousMonthPurchaseReferenceItem[] = [];

    for (let offset = 0; offset < uniqueIds.length; offset += MAX_REF_BATCH) {
        const batch = uniqueIds.slice(offset, offset + MAX_REF_BATCH);
        const params = new URLSearchParams({ starts_on: startsOn });
        if (useCustomRange && referenceStart && referenceEnd) {
            params.set('reference_start', referenceStart);
            params.set('reference_end', referenceEnd);
        }
        for (const id of batch) {
            params.append('ingredient_ids[]', String(id));
        }

        const response = await fetch(`${REFERENCE_ENDPOINT}?${params.toString()}`, {
            method: 'GET',
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal,
        });

        const payload = await response.json().catch(() => null);
        if (!response.ok) {
            const fallback =
                response.status === 419
                    ? 'Sesi halaman berakhir. Muat ulang halaman lalu coba lagi.'
                    : response.status === 403
                      ? 'Akses ditolak. Fitur ini khusus pemilik usaha dan staf gudang.'
                      : 'Gagal memuat referensi harga beli.';
            throw new Error(extractApiErrorMessage(payload, fallback));
        }

        if (
            !payload ||
            typeof payload !== 'object' ||
            !Array.isArray((payload as { items?: unknown }).items)
        ) {
            throw new Error('Format respons referensi harga beli tidak valid.');
        }

        const parsed = payload as PreviousMonthPurchaseReferenceResponse;
        if (!baseResponse) {
            baseResponse = parsed;
        }
        items.push(...parsed.items);
    }

    return {
        ...(baseResponse as PreviousMonthPurchaseReferenceResponse),
        items,
    };
}

export interface SaveMarketNotePayload {
    ingredient_id: number;
    date: string;
    price: number;
    reason?: string | null;
    previous_id: number | null;
}

export interface SaveMarketNoteResult {
    ok: boolean;
    status: number;
    stale: boolean;
    message: string;
    fieldErrors: Record<string, string>;
    note?: PurchaseMarketNote | null;
}

export async function postMarketNote(payload: SaveMarketNotePayload): Promise<SaveMarketNoteResult> {
    try {
        const response = await fetch(MARKET_NOTES_ENDPOINT, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        const body = await response.json().catch(() => null);

        if (response.status === 201 && body?.note?.id) {
            return {
                ok: true,
                status: response.status,
                stale: false,
                message:
                    body && typeof body === 'object' && 'message' in body && typeof body.message === 'string'
                        ? body.message
                        : payload.previous_id !== null
                          ? 'Koreksi catatan harga pasar berhasil disimpan.'
                          : 'Catatan harga pasar berhasil disimpan.',
                fieldErrors: {},
                note: body.note,
            };
        }

        const fieldErrors: Record<string, string> = {};
        if (body && typeof body === 'object' && 'errors' in body && body.errors && typeof body.errors === 'object') {
            for (const [k, v] of Object.entries(body.errors as Record<string, unknown>)) {
                const first = Array.isArray(v) ? v[0] : v;
                if (first) {
                    fieldErrors[k] = String(first);
                }
            }
        }

        const fallback =
            response.status === 419
                ? 'Sesi halaman berakhir. Muat ulang halaman lalu coba kembali.'
                : response.status === 403
                  ? 'Hanya pemilik usaha dan staf gudang yang dapat mencatat atau mengoreksi harga beli.'
                  : response.status === 409
                    ? 'Catatan ini sudah diperbarui sebelumnya. Muat ulang data terbaru sebelum menyimpan.'
                    : 'Gagal menyimpan catatan harga pasar.';

        const message = extractApiErrorMessage(body, fallback);
        const stale =
            response.status === 409 ||
            Boolean(fieldErrors.previous_id) ||
            /previous_id|sudah berubah|sudah diperbarui|kedaluwarsa|stale/i.test(message);

        return {
            ok: false,
            status: response.status,
            stale,
            message,
            fieldErrors,
        };
    } catch {
        return {
            ok: false,
            status: 0,
            stale: false,
            message: 'Koneksi ke server terputus. Isian Anda tetap dipertahankan.',
            fieldErrors: {},
        };
    }
}

export interface ComparableReferenceStats {
    weightedAvg: number | null;
    totalQty: number;
    totalValue: number;
    purchaseDays: number;
    receiptCount: number;
    minPrice: number | null;
    maxPrice: number | null;
    excludedCount: number;
    latestDate: string | null;
    latestPriceMin: number | null;
    latestPriceMax: number | null;
    latestIsMultiPrice: boolean;
    comparableTxs: PurchasePriceTransaction[];
}

export function computeComparableStats(item: PreviousMonthPurchaseReferenceItem): ComparableReferenceStats {
    const comparableTxs = item.transactions.filter(
        (tx) => tx.comparable && tx.normalized_unit_price !== null,
    );
    const receiptIds = new Set<number>();
    const dates = new Set<string>();
    const pricesByDate = new Map<string, Set<number>>();
    let totalQty = 0;
    let totalValue = 0;
    let minPrice = Number.POSITIVE_INFINITY;
    let maxPrice = Number.NEGATIVE_INFINITY;

    for (const tx of comparableTxs) {
        const txDate = tx.purchase_date ?? tx.receipt_date;
        receiptIds.add(tx.receipt_id);
        dates.add(txDate);

        totalQty += tx.normalized_quantity ?? 0;
        totalValue += tx.total_value;

        const normPrice = tx.normalized_unit_price as number;
        if (normPrice < minPrice) {
            minPrice = normPrice;
        }
        if (normPrice > maxPrice) {
            maxPrice = normPrice;
        }

        const priceSet = pricesByDate.get(txDate) ?? new Set<number>();
        priceSet.add(Number(normPrice.toFixed(2)));
        pricesByDate.set(txDate, priceSet);
    }

    const sortedDates = Array.from(dates).sort((a, b) => b.localeCompare(a));
    const latestDate = sortedDates[0] ?? null;
    const latestPrices = latestDate ? Array.from(pricesByDate.get(latestDate) ?? []) : [];

    return {
        weightedAvg: item.weighted_avg_buy_price,
        totalQty: Number(totalQty.toFixed(3)),
        totalValue: Number(totalValue.toFixed(2)),
        purchaseDays: dates.size,
        receiptCount: receiptIds.size,
        minPrice: item.min_buy_price ?? (Number.isFinite(minPrice) ? minPrice : null),
        maxPrice: item.max_buy_price ?? (Number.isFinite(maxPrice) ? maxPrice : null),
        excludedCount: item.incompatible_lines_count,
        latestDate,
        latestPriceMin: latestPrices.length > 0 ? Math.min(...latestPrices) : null,
        latestPriceMax: latestPrices.length > 0 ? Math.max(...latestPrices) : null,
        latestIsMultiPrice: latestPrices.length > 1,
        comparableTxs,
    };
}

export interface MarketNoteGroup {
    key: string;
    date: string;
    unit: string;
    active: PurchaseMarketNote;
    history: PurchaseMarketNote[];
}

/**
 * Kelompokkan catatan pasar berdasarkan tanggal + satuan.
 * API mengirim urutan terbaru lebih dulu, sehingga entri pertama dianggap aktif.
 */
export function groupMarketNotes(notes: PurchaseMarketNote[] | undefined): MarketNoteGroup[] {
    if (!notes || notes.length === 0) {
        return [];
    }

    const sorted = [...notes].sort(
        (a, b) => b.date.localeCompare(a.date) || b.id - a.id,
    );

    const map = new Map<string, MarketNoteGroup>();
    for (const note of sorted) {
        const key = `${note.date}::${note.unit.trim().toLowerCase()}`;
        const existing = map.get(key);
        if (!existing) {
            map.set(key, {
                key,
                date: note.date,
                unit: note.unit,
                active: note,
                history: [],
            });
        } else {
            existing.history.push(note);
        }
    }

    return Array.from(map.values());
}

export function getActiveMarketNoteForDate(
    notes: PurchaseMarketNote[] | undefined,
    dateIso: string,
    unit?: string,
): PurchaseMarketNote | null {
    const groups = groupMarketNotes(notes);
    if (unit) {
        const unitNorm = unit.trim().toLowerCase();
        const exact = groups.find(
            (g) => g.date === dateIso && g.unit.trim().toLowerCase() === unitNorm,
        );
        return exact?.active ?? null;
    }
    return groups.find((g) => g.date === dateIso)?.active ?? null;
}

export function getNoteHistoryForDate(
    notes: PurchaseMarketNote[] | undefined,
    dateIso: string,
    unit?: string,
): PurchaseMarketNote[] {
    const groups = groupMarketNotes(notes);
    const matching = unit
        ? groups.find(
              (g) => g.date === dateIso && g.unit.trim().toLowerCase() === unit.trim().toLowerCase(),
          )
        : groups.find((g) => g.date === dateIso);
    if (!matching) {
        return [];
    }
    return [matching.active, ...matching.history];
}
