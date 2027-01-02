const UNIT_GROUPS: Array<Record<string, number>> = [
    {
        kg: 1000,
        kilogram: 1000,
        kilograms: 1000,
        kilo: 1000,
        ons: 100,
        hg: 100,
        g: 1,
        gram: 1,
        gramme: 1,
        grams: 1,
        gr: 1,
        grm: 1,
        mg: 0.001,
        miligram: 0.001,
        milligram: 0.001,
    },
    {
        l: 1000,
        liter: 1000,
        litre: 1000,
        liters: 1000,
        ltr: 1000,
        ml: 1,
        mililiter: 1,
        milliliter: 1,
        milliliters: 1,
        cc: 1,
        sdm: 15,
        'sendok makan': 15,
        tbsp: 15,
        sdt: 5,
        'sendok teh': 5,
        tsp: 5,
        cup: 240,
        gelas: 240,
    },
    {
        pcs: 1,
        pc: 1,
        piece: 1,
        pieces: 1,
        buah: 1,
        biji: 1,
        butir: 1,
        lembar: 1,
        ikat: 1,
        batang: 1,
        siung: 1,
        bungkus: 1,
        bks: 1,
        pack: 1,
        sachet: 1,
        kaleng: 1,
        can: 1,
        porsi: 1,
        portion: 1,
        pax: 1,
        box: 1,
    },
];

export function convertUnitFactor(fromUnit: string, toUnit: string): number {
    const f = fromUnit.trim().toLowerCase();
    const t = toUnit.trim().toLowerCase();
    if (!f || !t || f === t) {
        return 1;
    }

    for (const grp of UNIT_GROUPS) {
        if (f in grp && t in grp) {
            return grp[f] / grp[t];
        }
    }

    return 1;
}

export interface FormatRupiahOptions {
    signed?: boolean;
    decimals?: number;
}

export function formatRupiah(
    value: number | null | undefined,
    options?: FormatRupiahOptions,
): string {
    const num = Number(value ?? 0);
    if (!Number.isFinite(num)) {
        return 'Rp0';
    }

    const rounded = Math.round(num * 100) / 100;
    const isNegative = rounded < -0.0001;
    const isPositive = rounded > 0.0001;
    const abs = Math.abs(rounded);
    const hasFraction = Math.abs(abs - Math.round(abs)) > 0.001;
    const maxDecimals = options?.decimals ?? (hasFraction ? 2 : 0);
    const minDecimals = options?.decimals !== undefined ? options.decimals : hasFraction ? 2 : 0;

    const formatted = abs.toLocaleString('id-ID', {
        minimumFractionDigits: minDecimals,
        maximumFractionDigits: maxDecimals,
    });
    const prefix = isNegative ? '-Rp' : options?.signed && isPositive ? '+Rp' : 'Rp';

    return `${prefix}${formatted}`;
}

export function formatDecimal(
    value: number | null | undefined,
    maxDecimals = 2,
    minDecimals = 0,
): string {
    const num = Number(value ?? 0);
    if (!Number.isFinite(num)) {
        return '0';
    }

    return num.toLocaleString('id-ID', {
        minimumFractionDigits: minDecimals,
        maximumFractionDigits: maxDecimals,
    });
}

export function formatPercent(
    value: number | null | undefined,
    maxDecimals = 2,
    minDecimals = 0,
): string {
    if (value === null || value === undefined || !Number.isFinite(Number(value))) {
        return '-';
    }

    return `${Number(value).toLocaleString('id-ID', {
        minimumFractionDigits: minDecimals,
        maximumFractionDigits: maxDecimals,
    })}%`;
}

const SHORT_MONTHS_ID: Record<string, string> = {
    januari: 'Jan',
    january: 'Jan',
    jan: 'Jan',
    februari: 'Feb',
    february: 'Feb',
    feb: 'Feb',
    maret: 'Mar',
    march: 'Mar',
    mar: 'Mar',
    april: 'Apr',
    apr: 'Apr',
    mei: 'Mei',
    may: 'Mei',
    juni: 'Jun',
    june: 'Jun',
    jun: 'Jun',
    juli: 'Jul',
    july: 'Jul',
    jul: 'Jul',
    agustus: 'Agu',
    august: 'Agu',
    agu: 'Agu',
    aug: 'Agu',
    september: 'Sep',
    sep: 'Sep',
    oktober: 'Okt',
    october: 'Okt',
    okt: 'Okt',
    oct: 'Okt',
    november: 'Nov',
    nov: 'Nov',
    desember: 'Des',
    december: 'Des',
    des: 'Des',
    dec: 'Des',
    '01': 'Jan',
    '02': 'Feb',
    '03': 'Mar',
    '04': 'Apr',
    '05': 'Mei',
    '06': 'Jun',
    '07': 'Jul',
    '08': 'Agu',
    '09': 'Sep',
    '10': 'Okt',
    '11': 'Nov',
    '12': 'Des',
};

export function formatCompactDate(value: string | null | undefined): string {
    if (!value) {
        return '-';
    }

    const raw = value.trim();
    const isoMatch = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T\s].*)?$/);
    if (isoMatch) {
        const [, year, month, day] = isoMatch;
        return `${Number(day)} ${SHORT_MONTHS_ID[month] ?? month} ${year}`;
    }

    const datePart = raw.split(',')[0]?.trim() ?? '';
    const slashMatch = datePart.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (slashMatch) {
        const [, day, month, year] = slashMatch;
        return `${Number(day)} ${SHORT_MONTHS_ID[month] ?? month} ${year}`;
    }

    const wordMatch = datePart.match(/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})(?:\s+\d{2}:\d{2}.*)?$/);
    if (wordMatch) {
        const [, day, month, year] = wordMatch;
        const shortMonth = SHORT_MONTHS_ID[month.toLowerCase()] ?? month.slice(0, 3);
        return `${Number(day)} ${shortMonth} ${year}`;
    }

    return datePart || '-';
}

export function formatCompactDateTime(value: string | null | undefined): string {
    if (!value) {
        return '-';
    }

    const raw = value.trim();
    const isoMatch = raw.match(/^(\d{4})-(\d{2})-(\d{2})[T\s](\d{2}:\d{2})/);
    if (isoMatch) {
        const [, year, month, day, time] = isoMatch;
        return `${Number(day)} ${SHORT_MONTHS_ID[month] ?? month} ${year} ${time}`;
    }

    const wordTimeMatch = raw.match(/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})\s+(\d{2}:\d{2})$/);
    if (wordTimeMatch) {
        const [, day, month, year, time] = wordTimeMatch;
        const shortMonth = SHORT_MONTHS_ID[month.toLowerCase()] ?? month.slice(0, 3);
        return `${Number(day)} ${shortMonth} ${year} ${time}`;
    }

    return formatCompactDate(raw);
}

export function formatPeriodMonth(value: string | null | undefined): string {
    if (!value) {
        return '-';
    }

    const raw = value.trim();
    const ymMatch = raw.match(/^(\d{4})-(\d{2})$/);
    if (ymMatch) {
        const [, year, month] = ymMatch;
        return `${SHORT_MONTHS_ID[month] ?? month} ${year}`;
    }

    const monthYearMatch = raw.match(/^([A-Za-z]+)\s+(\d{4})$/);
    if (monthYearMatch) {
        const [, month, year] = monthYearMatch;
        return `${SHORT_MONTHS_ID[month.toLowerCase()] ?? month.slice(0, 3)} ${year}`;
    }

    return raw;
}

// Match UnitNormalizer aliases without converting quantities between distinct contract units.
const contractUnits = new Map<string, string>();
for (const group of [
    'kg kilo kilogram', 'gram gr g', 'pack pak px pck', 'btl botol', 'pcs pc', 'ikat ikt',
    'bks bungkus', 'liter ltr l', 'sisir', 'dus karton', 'box', 'slop', 'kaleng klg',
    'buah bh bj', 'galon', 'sak', 'renteng rtg', 'roll rol', 'kotak ktk', 'butir btr',
    'ons hg', 'mg miligram', 'ml mililiter cc', 'batang btg', 'siung', 'lembar lbr',
    'sachet sct', 'porsi', 'pax', 'biji', 'ekor', 'potong ptg', 'papan', 'tray',
]) {
    const aliases = group.split(' ');
    for (const alias of aliases) contractUnits.set(alias, aliases[0]);
}

export function normalizeContractUnit(unit: string): string {
    const clean = unit.trim().toLowerCase().replace(/\s+/g, ' ');
    return contractUnits.get(clean.replace(/ /g, '')) ?? clean;
}

export function isKnownContractUnit(unit: string): boolean {
    return contractUnits.has(normalizeContractUnit(unit));
}

/** A single dot or comma is decimal. Only 1.250,5 or repeated groups like 1.000.000 imply thousands. */
export function parseLocaleDecimal(raw: string | number | null | undefined): number {
    if (typeof raw === 'number') {
        return Number.isFinite(raw) ? raw : 0;
    }
    const clean = String(raw ?? '').trim().replace(/\s+/g, '');
    if (!clean) {
        return 0;
    }
    if (/^\d{1,3}(?:\.\d{3})+,\d+$/.test(clean) || /^\d{1,3}(?:\.\d{3}){2,}$/.test(clean)) {
        const normalized = clean.replace(/\./g, '').replace(',', '.');
        const parsed = Number(normalized);
        return Number.isFinite(parsed) ? parsed : 0;
    }
    const normalized = clean.replace(',', '.');
    const parsed = Number(normalized);
    return Number.isFinite(parsed) ? parsed : 0;
}

export interface RupiahInputOptions {
    allowDecimal?: boolean;
    allowNegative?: boolean;
    maxDecimals?: number;
}

/**
 * Format angka input Rupiah dengan pemisah ribuan titik otomatis (mis. 90000 -> 90.000, 90000,5 -> 90.000,5).
 * Menerima input ketikan langsung, nilai kanonik backend ("90000.5"), maupun tempelan ("Rp 90.000").
 */
export function formatRupiahInput(
    raw: string | number | null | undefined,
    options: RupiahInputOptions = {},
): string {
    const { allowDecimal = false, allowNegative = false, maxDecimals = 2 } = options;
    if (raw === null || raw === undefined) {
        return '';
    }
    const text = String(raw).trim();
    if (text === '') {
        return '';
    }

    const negative = allowNegative && text.startsWith('-');
    let stripped = text.replace(/rp\.?/gi, '').replace(/\s+/g, '');
    if (negative) {
        stripped = stripped.slice(1);
    }

    // Nilai desimal kanonik dari backend/paste Inggris (mis. "90000.5" atau "90000.50") -> ubah ke koma
    if (allowDecimal && !stripped.includes(',') && /^\d+\.\d{1,2}$/.test(stripped)) {
        stripped = stripped.replace('.', ',');
    }

    let intPart = '';
    let decPart = '';
    let hasComma = false;

    if (allowDecimal && stripped.includes(',')) {
        const commaIdx = stripped.indexOf(',');
        intPart = stripped.slice(0, commaIdx).replace(/\D/g, '');
        decPart = stripped.slice(commaIdx + 1).replace(/\D/g, '').slice(0, maxDecimals);
        hasComma = true;
    } else {
        intPart = stripped.replace(/\D/g, '');
    }

    if (intPart === '' && !hasComma) {
        return negative ? '-' : '';
    }

    const normalizedInt = intPart === '' ? '0' : intPart.replace(/^0+(?=\d)/, '');
    const groupedInt = normalizedInt.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const prefix = negative ? '-' : '';

    return hasComma ? `${prefix}${groupedInt},${decPart}` : `${prefix}${groupedInt}`;
}

/**
 * Konversi tampilan ber-pemisah ribuan ("90.000" / "90.000,5") ke string angka kanonik ("90000" / "90000.5").
 */
export function parseRupiahInput(
    raw: string | number | null | undefined,
    options: RupiahInputOptions = {},
): string {
    const formatted = formatRupiahInput(raw, options);
    if (formatted === '' || formatted === '-') {
        return formatted === '-' ? '' : '';
    }
    const withoutDots = formatted.replace(/\./g, '');
    if (withoutDots.endsWith(',')) {
        return withoutDots.slice(0, -1);
    }
    return withoutDots.replace(',', '.');
}

export function daysOverdue(
    dateStr: string | null | undefined,
    todayStr?: string,
): number {
    if (!dateStr) {
        return 0;
    }

    const targetMatch = dateStr.trim().match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!targetMatch) {
        return 0;
    }

    const targetUtc = Date.UTC(
        Number(targetMatch[1]),
        Number(targetMatch[2]) - 1,
        Number(targetMatch[3]),
    );

    let todayUtc: number;
    const todayMatch = todayStr?.trim().match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (todayMatch) {
        todayUtc = Date.UTC(
            Number(todayMatch[1]),
            Number(todayMatch[2]) - 1,
            Number(todayMatch[3]),
        );
    } else {
        const now = new Date();
        todayUtc = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());
    }

    const diffDays = Math.floor((todayUtc - targetUtc) / 86_400_000);
    return diffDays > 0 ? diffDays : 0;
}

const RESERVED_PURPOSE_CODES: Record<string, string> = {
    PASIEN: 'P',
    DOKTER: 'D',
    KARYAWAN: 'K',
};

const RESERVED_SHORT_SET = new Set(['P', 'D', 'K']);

/**
 * Buat kode peruntukan singkat yang konsisten (P=Pasien, D=Dokter, K=Karyawan;
 * teks bebas memakai inisial kata atau 3 huruf awal dengan penghindaran bentrok).
 */
export function formatPurposeCode(purpose: string | null | undefined): string {
    const clean = (purpose ?? '').trim().toUpperCase();
    if (!clean) {
        return '';
    }
    if (clean in RESERVED_PURPOSE_CODES) {
        return RESERVED_PURPOSE_CODES[clean];
    }
    const words = clean.match(/[A-Z0-9]+/g) ?? [];
    if (words.length === 0) {
        return '';
    }
    if (words.length > 1) {
        const initials = words
            .map((word) => word[0])
            .join('')
            .slice(0, 5);
        return RESERVED_SHORT_SET.has(initials) ? `${initials}2` : initials;
    }
    const single = words[0] ?? '';
    if (!single) {
        return '';
    }
    if (single.length === 1 && RESERVED_SHORT_SET.has(single)) {
        return `${single}2`;
    }
    return single.slice(0, 3);
}

/**
 * Parse input desimal Indonesia ("2,5", "1,035") maupun standar ("2.5", "1.035") menjadi angka.
 * Titik hanya dianggap pemisah ribuan bila disertai koma desimal ("1.250,5") atau >= 2 kelompok ribuan ("1.000.000").
 */
export function parseLocaleDecimal(raw: string | number | null | undefined): number {
    if (typeof raw === 'number') {
        return Number.isFinite(raw) ? raw : 0;
    }
    const clean = String(raw ?? '').trim().replace(/\s+/g, '');
    if (!clean) {
        return 0;
    }
    if (/^\d{1,3}(?:\.\d{3})+,\d+$/.test(clean) || /^\d{1,3}(?:\.\d{3}){2,}$/.test(clean)) {
        const normalized = clean.replace(/\./g, '').replace(',', '.');
        const parsed = Number(normalized);
        return Number.isFinite(parsed) ? parsed : 0;
    }
    const normalized = clean.replace(',', '.');
    const parsed = Number(normalized);
    return Number.isFinite(parsed) ? parsed : 0;
}

/**
 * Parse input nominal Rupiah Indonesia ("25.000", "Rp 25.000", "25000", "25000,5") menjadi angka.
 */
export function parseRupiahInput(raw: string | number | null | undefined): number {
    if (typeof raw === 'number') {
        return Number.isFinite(raw) ? raw : 0;
    }
    const clean = String(raw ?? '')
        .trim()
        .replace(/^rp\.?\s*/i, '')
        .replace(/\s+/g, '');
    if (!clean) {
        return 0;
    }
    if (/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/.test(clean)) {
        const parsed = Number(clean.replace(/\./g, '').replace(',', '.'));
        return Number.isFinite(parsed) ? parsed : 0;
    }
    if (/^\d+(?:[.,]\d{1,2})?$/.test(clean)) {
        const parsed = Number(clean.replace(',', '.'));
        return Number.isFinite(parsed) ? parsed : 0;
    }
    return 0;
}
