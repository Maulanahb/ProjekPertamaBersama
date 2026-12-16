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

export function formatRupiah(value: number): string {
    return `Rp ${Math.round(Number(value) || 0).toLocaleString('id-ID')}`;
}

const SHORT_MONTHS_ID: Record<string, string> = {
    januari: 'Jan',
    februari: 'Feb',
    maret: 'Mar',
    april: 'Apr',
    mei: 'Mei',
    juni: 'Jun',
    juli: 'Jul',
    agustus: 'Agu',
    september: 'Sep',
    oktober: 'Okt',
    november: 'Nov',
    desember: 'Des',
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

    const datePart = value.split(',')[0]?.trim() ?? '';
    const slashMatch = datePart.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (slashMatch) {
        const [, day, month, year] = slashMatch;
        return `${Number(day)} ${SHORT_MONTHS_ID[month] ?? month} ${year}`;
    }

    const wordMatch = datePart.match(/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/);
    if (wordMatch) {
        const [, day, month, year] = wordMatch;
        const shortMonth =
            SHORT_MONTHS_ID[month.toLowerCase()] ?? month.slice(0, 3);
        return `${Number(day)} ${shortMonth} ${year}`;
    }

    return datePart || '-';
}
