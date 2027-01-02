export const MAX_REFERENCE_RANGE_DAYS = 366;

export interface DailyTrendMathInput {
    date: string;
    weighted_avg_buy_price: number | null;
    total_quantity?: number;
    total_value?: number;
}

export interface MovingAverage7dPoint {
    date: string;
    x: number;
    value: number;
    daysInWindow: number;
    totalQty: number;
}

export interface MovingAverage7dSeries {
    byDate: Record<string, { value: number; daysInWindow: number; totalQty: number }>;
    chartPoints: Array<{
        x: number;
        y: number | null;
        date?: string;
        daysInWindow?: number;
        totalQty?: number;
    }>;
    latest: MovingAverage7dPoint | null;
}

export function isIsoDate(value: string): boolean {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return false;
    }
    const [y, m, d] = value.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d));
    return dt.getUTCFullYear() === y && dt.getUTCMonth() === m - 1 && dt.getUTCDate() === d;
}

export function addDaysIso(isoDate: string, days: number): string {
    const [y, m, d] = isoDate.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d + days));
    return `${dt.getUTCFullYear()}-${String(dt.getUTCMonth() + 1).padStart(2, '0')}-${String(dt.getUTCDate()).padStart(2, '0')}`;
}

export function diffDaysInclusive(startIso: string, endIso: string): number {
    if (!isIsoDate(startIso) || !isIsoDate(endIso) || endIso < startIso) {
        return 0;
    }
    const [sy, sm, sd] = startIso.split('-').map(Number);
    const [ey, em, ed] = endIso.split('-').map(Number);
    const ms = Date.UTC(ey, em - 1, ed) - Date.UTC(sy, sm - 1, sd);
    return Math.floor(ms / 86_400_000) + 1;
}

export function dayIndexFromStart(isoDate: string, startIso: string): number {
    const [sy, sm, sd] = startIso.split('-').map(Number);
    const [y, m, d] = isoDate.split('-').map(Number);
    return Math.round((Date.UTC(y, m - 1, d) - Date.UTC(sy, sm - 1, sd)) / 86_400_000);
}

export function validateReferenceRange(
    start: string,
    end: string,
    todayIso: string,
): { startError: string | null; endError: string | null; rangeError: string | null } {
    if (!start && !end) {
        return {
            startError: 'Isi tanggal awal acuan.',
            endError: 'Isi tanggal akhir acuan.',
            rangeError: 'Isi tanggal awal dan akhir acuan pembelian.',
        };
    }
    const startError = !start
        ? 'Tanggal awal wajib diisi.'
        : !isIsoDate(start)
          ? 'Format tanggal awal tidak valid.'
          : start > todayIso
            ? 'Tanggal awal tidak boleh di masa depan.'
            : null;
    const endError = !end
        ? 'Tanggal akhir wajib diisi.'
        : !isIsoDate(end)
          ? 'Format tanggal akhir tidak valid.'
          : end > todayIso
            ? 'Tanggal akhir tidak boleh di masa depan.'
            : null;
    const rangeError =
        !startError && !endError && start > end
            ? 'Tanggal awal tidak boleh melewati tanggal akhir.'
            : !startError && !endError && diffDaysInclusive(start, end) > MAX_REFERENCE_RANGE_DAYS
              ? `Rentang tanggal acuan maksimal ${MAX_REFERENCE_RANGE_DAYS} hari (1 tahun).`
              : null;

    return { startError, endError, rangeError };
}

/**
 * Hitung rata-rata bergerak 7 hari kalender inklusif [d-6, d] dari tren harian terkonfirmasi.
 * Memakai pembobotan volume (total_value / total_quantity) bila seluruh titik dalam jendela
 * memiliki bobot volume valid; jeda > 6 hari memutus garis karena jendela tidak tumpang tindih.
 */
export function computeMovingAverage7d(
    trend: ReadonlyArray<DailyTrendMathInput>,
    startIso: string,
): MovingAverage7dSeries {
    const active = trend
        .filter((pt) => pt.weighted_avg_buy_price !== null)
        .map((pt) => ({
            date: pt.date,
            x: dayIndexFromStart(pt.date, startIso),
            price: pt.weighted_avg_buy_price as number,
            totalQuantity: pt.total_quantity,
            totalValue: pt.total_value,
        }))
        .filter((pt) => Number.isFinite(pt.x))
        .sort((a, b) => a.x - b.x);

    const byDate: Record<string, { value: number; daysInWindow: number; totalQty: number }> = {};
    const chartPoints: MovingAverage7dSeries['chartPoints'] = [];
    let latest: MovingAverage7dPoint | null = null;

    for (let i = 0; i < active.length; i++) {
        const cur = active[i];
        let sumPrice = 0;
        let sumQty = 0;
        let sumValue = 0;
        let count = 0;
        let allWeighted = true;

        for (let j = i; j >= 0; j--) {
            const candidate = active[j];
            if (cur.x - candidate.x > 6) {
                break;
            }
            sumPrice += candidate.price;
            count += 1;

            if (
                candidate.totalQuantity !== undefined &&
                Number.isFinite(candidate.totalQuantity) &&
                candidate.totalQuantity > 0 &&
                candidate.totalValue !== undefined &&
                Number.isFinite(candidate.totalValue)
            ) {
                sumQty += candidate.totalQuantity;
                sumValue += candidate.totalValue;
            } else {
                allWeighted = false;
            }
        }

        const totalQty = allWeighted ? Number(sumQty.toFixed(3)) : 0;
        const value =
            allWeighted && sumQty > 0
                ? Number((sumValue / sumQty).toFixed(2))
                : Number((sumPrice / count).toFixed(2));

        byDate[cur.date] = { value, daysInWindow: count, totalQty };

        const prev = chartPoints.at(-1);
        if (prev && prev.y !== null && cur.x - prev.x > 6) {
            chartPoints.push({ x: prev.x + 1, y: null });
        }
        chartPoints.push({ x: cur.x, y: value, date: cur.date, daysInWindow: count, totalQty });
        latest = { date: cur.date, x: cur.x, value, daysInWindow: count, totalQty };
    }

    return { byDate, chartPoints, latest };
}

/**
 * Hitung saran harga jual dari rata-rata tertimbang dan target margin (%).
 * Pembulatan ke atas ke rupiah bulat: contoh 38.875 / (1 - 0.15) = 45.735,29 -> 45.736.
 */
export function suggestPriceFromMargin(avgBuyPrice: number | null, targetMarginPct: number): number | null {
    if (
        avgBuyPrice === null ||
        !Number.isFinite(avgBuyPrice) ||
        avgBuyPrice <= 0 ||
        !Number.isFinite(targetMarginPct) ||
        targetMarginPct < 0 ||
        targetMarginPct >= 100
    ) {
        return null;
    }

    const raw = avgBuyPrice / (1 - targetMarginPct / 100);
    if (!Number.isFinite(raw)) {
        return null;
    }
    return Math.ceil(Number(raw.toFixed(6)));
}

/**
 * Hitung estimasi margin (%) terhadap harga beli acuan: (harga_jual - acuan) / harga_jual * 100.
 * Nilai jual Rp0 atau kosong mengembalikan null.
 */
export function computeEstimatedMarginPct(
    sellPrice: number | null,
    avgBuyPrice: number | null,
): number | null {
    if (
        sellPrice === null ||
        !Number.isFinite(sellPrice) ||
        sellPrice <= 0 ||
        avgBuyPrice === null ||
        !Number.isFinite(avgBuyPrice)
    ) {
        return null;
    }
    return ((sellPrice - avgBuyPrice) / sellPrice) * 100;
}

export function validateTargetMarginInput(raw: string): { value: number | null; error: string | null } {
    const trimmed = raw.trim();
    if (!trimmed) {
        return { value: null, error: null };
    }
    const normalized = trimmed.replace(',', '.');
    if (!/^\d+(\.\d+)?$/.test(normalized)) {
        return { value: null, error: 'Masukkan angka persen yang valid.' };
    }
    const num = Number(normalized);
    if (!Number.isFinite(num)) {
        return { value: null, error: 'Masukkan angka persen yang valid.' };
    }
    if (num < 0 || num >= 100) {
        return { value: null, error: 'Target margin harus di antara 0% sampai kurang dari 100%.' };
    }
    return { value: num, error: null };
}

/**
 * Parser angka harga rupiah Indonesia yang menolak format ambigu (mis. ribuan koma "34,000").
 */
export function parseIndonesianPrice(raw: string): { value: number | null; error: string | null } {
    const cleaned = raw.trim().replace(/^rp\.?\s*/i, '').trim();
    if (!cleaned) {
        return { value: null, error: 'Harga pasar wajib diisi.' };
    }
    if (cleaned.startsWith('-')) {
        return { value: null, error: 'Harga pasar harus lebih dari nol.' };
    }
    if (!/^[\d.,]+$/.test(cleaned)) {
        return { value: null, error: 'Format harga tidak valid. Contoh: 29500 atau 29.500.' };
    }

    let numericString: string;
    if (cleaned.includes(',')) {
        const match = cleaned.match(/^([1-9]\d{0,2}(?:\.\d{3})*|\d+),(\d{1,2})$/);
        if (!match) {
            return {
                value: null,
                error: 'Format angka tidak valid. Gunakan titik untuk ribuan dan koma untuk maksimal 2 desimal (contoh: 34.000,50).',
            };
        }
        numericString = `${match[1].replaceAll('.', '')}.${match[2]}`;
    } else if (cleaned.includes('.')) {
        if (/^[1-9]\d{0,2}(?:\.\d{3})+$/.test(cleaned)) {
            numericString = cleaned.replaceAll('.', '');
        } else if (/^\d+\.\d{1,2}$/.test(cleaned)) {
            numericString = cleaned;
        } else {
            return {
                value: null,
                error: 'Format harga tidak valid. Gunakan contoh: 34.000 atau 34000.5.',
            };
        }
    } else {
        numericString = cleaned;
    }

    const value = Number(numericString);
    if (!Number.isFinite(value) || value <= 0) {
        return { value: null, error: 'Harga pasar harus lebih dari nol.' };
    }
    if (value > 999_999_999_999.99) {
        return { value: null, error: 'Harga pasar melebihi batas maksimum.' };
    }

    return { value: Number(value.toFixed(2)), error: null };
}

export interface FormatRupiahInputOptions {
    preserveDecimalZeros?: boolean;
}

export interface RupiahInputChangeResult {
    display: string;
    normalized: string;
    caret: number;
}

function isIndonesianThousandsGroup(cleaned: string): boolean {
    return /^[1-9]\d{0,2}(?:\.\d{3})+$/.test(cleaned);
}

function findDecimalDotIndex(text: string): number {
    const cleaned = text
        .trim()
        .replace(/^rp\.?\s*/i, '')
        .replace(/[^\d.,]/g, '');
    if (!cleaned || cleaned.includes(',')) {
        return -1;
    }
    const dotCount = (cleaned.match(/\./g) ?? []).length;
    if (dotCount === 1 && !isIndonesianThousandsGroup(cleaned)) {
        return text.lastIndexOf('.');
    }
    return -1;
}

function parseRupiahInputParts(raw: string): {
    intDigits: string;
    decDigits: string;
    hasDecimalSeparator: boolean;
} | null {
    const cleaned = raw
        .trim()
        .replace(/^rp\.?\s*/i, '')
        .replace(/[^\d.,]/g, '');
    if (!cleaned || !/\d/.test(cleaned)) {
        return null;
    }

    let rawInt = '';
    let rawDec = '';
    let hasDecimalSeparator = false;

    if (cleaned.includes(',')) {
        hasDecimalSeparator = true;
        const commaIndex = cleaned.indexOf(',');
        rawInt = cleaned.slice(0, commaIndex).replace(/\D/g, '');
        rawDec = cleaned.slice(commaIndex + 1).replace(/\D/g, '').slice(0, 2);
    } else if (cleaned.includes('.')) {
        const dotCount = (cleaned.match(/\./g) ?? []).length;
        const isDotDecimal = dotCount === 1 && !isIndonesianThousandsGroup(cleaned);
        if (isDotDecimal) {
            hasDecimalSeparator = true;
            const dotIndex = cleaned.indexOf('.');
            rawInt = cleaned.slice(0, dotIndex).replace(/\D/g, '');
            rawDec = cleaned.slice(dotIndex + 1).replace(/\D/g, '').slice(0, 2);
        } else {
            rawInt = cleaned.replace(/\D/g, '');
        }
    } else {
        rawInt = cleaned.replace(/\D/g, '');
    }

    const intDigits = rawInt.replace(/^0+(?=\d)/, '') || '0';
    return { intDigits, decDigits: rawDec, hasDecimalSeparator };
}

/**
 * Format ketikan atau nilai numerik harga menjadi tampilan Rupiah Indonesia dengan titik ribuan.
 * Nol desimal penuh (mis. ".00" atau ",00") dipangkas kecuali preserveDecimalZeros aktif.
 */
export function formatRupiahInputLive(
    raw: string,
    options?: FormatRupiahInputOptions,
): string {
    const parts = parseRupiahInputParts(raw);
    if (!parts) {
        return '';
    }

    const grouped = parts.intDigits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    if (!parts.hasDecimalSeparator) {
        return grouped;
    }

    if (parts.decDigits === '') {
        return `${grouped},`;
    }

    if (!options?.preserveDecimalZeros && /^0+$/.test(parts.decDigits)) {
        return grouped;
    }

    return `${grouped},${parts.decDigits}`;
}

/**
 * Normalisasi tampilan harga berformat Indonesia menjadi string numerik bersih untuk payload Laravel.
 */
export function normalizeRupiahInputValue(displayOrRaw: string): string {
    const parts = parseRupiahInputParts(displayOrRaw);
    if (!parts) {
        return '';
    }

    const trimmedDec = parts.decDigits.replace(/0+$/, '');
    return trimmedDec ? `${parts.intDigits}.${trimmedDec}` : parts.intDigits;
}

/**
 * Hitung karakter signifikan (digit, koma desimal, atau titik desimal tunggal) sebelum endIndex.
 */
export function countSignificantInputChars(text: string, endIndex: number): number {
    const decimalDotIndex = findDecimalDotIndex(text);
    const limit = Math.min(Math.max(0, endIndex), text.length);
    let count = 0;
    for (let i = 0; i < limit; i++) {
        const ch = text[i];
        if ((ch >= '0' && ch <= '9') || ch === ',' || i === decimalDotIndex) {
            count += 1;
        }
    }
    return count;
}

/**
 * Cari indeks kursor pada string terformat setelah targetCount karakter signifikan.
 */
export function caretIndexForSignificantCount(formatted: string, targetCount: number): number {
    if (targetCount <= 0) {
        return 0;
    }

    let seen = 0;
    for (let i = 0; i < formatted.length; i++) {
        const ch = formatted[i];
        if ((ch >= '0' && ch <= '9') || ch === ',') {
            seen += 1;
            if (seen === targetCount) {
                return i + 1;
            }
        }
    }
    return formatted.length;
}

export interface RupiahInputSelectionRange {
    start: number;
    end: number;
}

/**
 * Proses satu event perubahan input Rupiah terhadap display sebelumnya agar titik ribuan
 * hasil generate tidak pernah diperlakukan sebagai titik desimal saat tempel/edit parsial.
 */
export function applyRupiahInputChange(
    previousDisplay: string,
    nextRaw: string,
    selectionEnd: number,
    inputType = '',
    data: string | null = null,
    preEditRange?: RupiahInputSelectionRange | null,
): RupiahInputChangeResult {
    const safeSelectionEnd = Math.min(Math.max(0, selectionEnd), nextRaw.length);
    const isDeletion =
        inputType === 'deleteContentBackward' ||
        inputType === 'deleteContentForward' ||
        inputType === 'deleteByCut';
    const isTextInsert =
        inputType === 'insertText' || inputType === 'insertCompositionText';
    const isSingleTyping =
        inputType === 'insertText' &&
        typeof data === 'string' &&
        data.length === 1 &&
        data !== '.' &&
        data !== ',';
    const preserveDecimalZeros =
        isDeletion ||
        isSingleTyping ||
        (isTextInsert && (data === '.' || data === ','));

    if (!previousDisplay) {
        const display = formatRupiahInputLive(nextRaw, { preserveDecimalZeros });
        const significantBefore = countSignificantInputChars(nextRaw, safeSelectionEnd);
        return {
            display,
            normalized: normalizeRupiahInputValue(display),
            caret: caretIndexForSignificantCount(display, significantBefore),
        };
    }

    let prefixLen = 0;
    let suffixLen = 0;
    const validPreEditRange =
        preEditRange &&
        preEditRange.start >= 0 &&
        preEditRange.end <= previousDisplay.length &&
        preEditRange.start <= preEditRange.end &&
        nextRaw.length >= preEditRange.start + (previousDisplay.length - preEditRange.end) &&
        nextRaw.slice(0, preEditRange.start) === previousDisplay.slice(0, preEditRange.start) &&
        nextRaw.slice(nextRaw.length - (previousDisplay.length - preEditRange.end)) ===
            previousDisplay.slice(preEditRange.end);

    if (validPreEditRange && preEditRange) {
        prefixLen = preEditRange.start;
        suffixLen = previousDisplay.length - preEditRange.end;
    } else {
        const maxPrefix = Math.min(previousDisplay.length, nextRaw.length, safeSelectionEnd);
        while (prefixLen < maxPrefix && previousDisplay[prefixLen] === nextRaw[prefixLen]) {
            prefixLen += 1;
        }
        const maxSuffix = Math.min(
            previousDisplay.length - prefixLen,
            nextRaw.length - prefixLen,
            nextRaw.length - safeSelectionEnd,
        );
        while (
            suffixLen < maxSuffix &&
            previousDisplay[previousDisplay.length - 1 - suffixLen] ===
                nextRaw[nextRaw.length - 1 - suffixLen]
        ) {
            suffixLen += 1;
        }
    }

    const unchangedPrefix = previousDisplay.slice(0, prefixLen);
    const unchangedSuffix = suffixLen > 0 ? previousDisplay.slice(previousDisplay.length - suffixLen) : '';
    const inserted = nextRaw.slice(prefixLen, nextRaw.length - suffixLen);

    if (!unchangedPrefix && !unchangedSuffix) {
        const display = formatRupiahInputLive(nextRaw, { preserveDecimalZeros });
        const significantBefore = countSignificantInputChars(nextRaw, safeSelectionEnd);
        return {
            display,
            normalized: normalizeRupiahInputValue(display),
            caret: caretIndexForSignificantCount(display, significantBefore),
        };
    }

    const prefixDigitsAndComma = unchangedPrefix.replace(/\./g, '');
    const suffixDigitsAndComma = unchangedSuffix.replace(/\./g, '');
    const hasExistingComma =
        prefixDigitsAndComma.includes(',') || suffixDigitsAndComma.includes(',');

    const insertedClean = inserted.replace(/[^\d.,]/g, '');
    let insertedPrepared = insertedClean;
    let insertedCaretSource = inserted;

    if (hasExistingComma) {
        insertedPrepared = insertedClean.replace(/[.,]/g, '');
        insertedCaretSource = inserted.replace(/[.,]/g, '');
    } else if (insertedClean.includes(',')) {
        insertedPrepared = insertedClean.replace(/\./g, '');
        insertedCaretSource = inserted.replace(/\./g, '');
    } else if (insertedClean.includes('.')) {
        const dotCount = (insertedClean.match(/\./g) ?? []).length;
        const isDecimalDotInsert =
            dotCount === 1 &&
            (insertedClean === '.' || !isIndonesianThousandsGroup(insertedClean));
        if (isDecimalDotInsert) {
            insertedPrepared = insertedClean.replace('.', ',');
            insertedCaretSource = inserted.replace('.', ',');
        } else {
            insertedPrepared = insertedClean.replace(/\./g, '');
            insertedCaretSource = inserted.replace(/\./g, '');
        }
    }

    const combined = `${prefixDigitsAndComma}${insertedPrepared}${suffixDigitsAndComma}`;
    const display = formatRupiahInputLive(combined, { preserveDecimalZeros });

    let significantBefore: number;
    if (safeSelectionEnd <= prefixLen) {
        const dotsBefore = unchangedPrefix.slice(0, safeSelectionEnd).match(/\./g)?.length ?? 0;
        significantBefore = countSignificantInputChars(
            prefixDigitsAndComma,
            safeSelectionEnd - dotsBefore,
        );
    } else if (safeSelectionEnd >= nextRaw.length - suffixLen) {
        const suffixOffset = safeSelectionEnd - (nextRaw.length - suffixLen);
        const dotsBefore = unchangedSuffix.slice(0, suffixOffset).match(/\./g)?.length ?? 0;
        significantBefore =
            countSignificantInputChars(prefixDigitsAndComma, prefixDigitsAndComma.length) +
            countSignificantInputChars(insertedCaretSource, insertedCaretSource.length) +
            countSignificantInputChars(suffixDigitsAndComma, suffixOffset - dotsBefore);
    } else {
        const insertedOffset = safeSelectionEnd - prefixLen;
        const adjustedInsertedOffset =
            insertedCaretSource.length === inserted.length
                ? insertedOffset
                : insertedOffset - (inserted.slice(0, insertedOffset).match(/[.,]/g)?.length ?? 0);
        significantBefore =
            countSignificantInputChars(prefixDigitsAndComma, prefixDigitsAndComma.length) +
            countSignificantInputChars(insertedCaretSource, adjustedInsertedOffset);
    }

    return {
        display,
        normalized: normalizeRupiahInputValue(display),
        caret: caretIndexForSignificantCount(display, significantBefore),
    };
}
