import { router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { DateInput, RupiahInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Icon from '@/Components/Ui/Icon';
import { getCsrfToken } from '@/lib/navigation';
import {
    formatCompactDate,
    formatDecimal,
    formatPurposeCode,
    formatRupiah,
    parseLocaleDecimal,
    parseRupiahInput,
} from '@/lib/units';
import { useFormDraft } from '@/lib/useFormDraft';

export interface PackingDraftItem {
    id: number;
    use_stock?: boolean | null;
    selected_stock_quantity?: number | null;
    bought_quantity?: number | null;
    delivered_quantity?: number | null;
    unit_buy_price?: number | null;
    remainder_action?: 'stock' | 'waste';
}

export interface PackingDraftPayload {
    purchase_date?: string | null;
    realization_date?: string | null;
    saved_by?: number;
    saved_at?: string;
    items?: PackingDraftItem[];
}

export interface ShoppingLine {
    id: number;
    sku: number | null;
    name: string;
    unit: string;
    quantity: number;
    reserved: number;
    remaining?: number;
    delivered_quantity?: number | null;
    unit_sell_price?: number;
    free: number;
    sku_pool?: number;
    incoming: string | null;
}

export interface ShoppingOrder {
    selected: boolean;
    id: number;
    version?: number;
    customer_id: number | null;
    po: string;
    number: string;
    nota_category?: string | null;
    status?: string;
    order_date?: string;
    order_url?: string;
    rs: string | null;
    date: string;
    packing_draft?: PackingDraftPayload | null;
    lines: ShoppingLine[];
    changes: { name: string; delta: number; unit: string }[];
}

interface ParsedReceiptLine {
    written?: number | null;
    ingredient_id: number;
    name: string;
    unit: string;
    quantity: number;
    unit_price: number;
}

interface SessionReceipt {
    uid: string;
    label: string;
    shop: string;
    purchase_date: string;
    total?: number | null;
    fingerprint: string;
    evidence?: File | null;
    items: ParsedReceiptLine[];
}

interface RowState {
    useStock: boolean;
    stockUsed: string;
    bought: string;
    boughtEdited: boolean;
    delivered: string;
    deliveredEdited: boolean;
    buyPrice: string;
    remainderAction: 'stock' | 'waste';
}

interface LineAllocationSource {
    receipt: string;
    quantity: number;
    unit: string;
}

interface Props {
    order: ShoppingOrder;
    orderDetailHref?: string;
    lineAllocationsById?: Record<number, LineAllocationSource[]>;
    today: string;
    admin: boolean;
    canInputMarketPrice?: boolean;
    onClose?: () => void;
    onStockChange?: (values: Map<number, number>) => void;
    onEstimateChange?: (estimate: {
        totalSell: number;
        totalBuy: number;
        diff: number;
        complete: boolean;
    } | null) => void;
}

const toMilli = (n: number): number => Math.round((Number.isFinite(n) ? n : 0) * 1000);
const fromMilli = (m: number): number => m / 1000;

function formatInitialNum(val: number | null | undefined): string {
    if (val === null || val === undefined || !Number.isFinite(Number(val))) {
        return '';
    }
    return String(val).replace('.', ',');
}

function generateSubmissionId(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.getRandomValues === 'function') {
        return Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) =>
            b.toString(16).padStart(2, '0'),
        ).join('');
    }
    return `sub-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

async function computeFileFingerprint(file: File): Promise<string> {
    if (typeof crypto !== 'undefined' && crypto.subtle && typeof file.arrayBuffer === 'function') {
        try {
            const buf = await file.arrayBuffer();
            const digest = await crypto.subtle.digest('SHA-256', buf);
            return Array.from(new Uint8Array(digest), (b) => b.toString(16).padStart(2, '0')).join('');
        } catch {
            // fallback below
        }
    }
    return `${file.name}:${file.size}:${file.lastModified}`;
}

function buildOrderPoolBySku(lines: ShoppingLine[]): Map<number, number> {
    const poolBySku = new Map<number, number>();
    const reservedSumBySku = new Map<number, number>();
    const freeBySku = new Map<number, number>();

    for (const line of lines) {
        if (!line.sku) {
            continue;
        }
        if (typeof line.sku_pool === 'number' && Number.isFinite(line.sku_pool)) {
            poolBySku.set(line.sku, Math.max(0, fromMilli(toMilli(line.sku_pool))));
            continue;
        }
        reservedSumBySku.set(line.sku, toMilli(fromMilli(reservedSumBySku.get(line.sku) ?? 0) + line.reserved));
        freeBySku.set(line.sku, Math.max(freeBySku.get(line.sku) ?? 0, toMilli(line.free)));
    }

    for (const [sku, resMilli] of reservedSumBySku.entries()) {
        if (!poolBySku.has(sku)) {
            poolBySku.set(sku, Math.max(0, fromMilli(resMilli + (freeBySku.get(sku) ?? 0))));
        }
    }

    return poolBySku;
}

/**
 * Alokasi stok default deterministik per SKU tanpa hitung ganda antar baris dalam satu PO.
 * Memprioritaskan cadangan/alokasi yang sudah ada sebelum mengisi sisa kebutuhan dari stok bebas.
 */
function allocateDefaultStockByLine(
    lines: ShoppingLine[],
    poolBySku: Map<number, number>,
): Map<number, number> {
    const remainingPoolMilli = new Map<number, number>();
    for (const [sku, pool] of poolBySku.entries()) {
        remainingPoolMilli.set(sku, Math.max(0, toMilli(pool)));
    }

    const assignedMilli = new Map<number, number>();

    // Pass 1: pertahankan alokasi/cadangan yang sudah dimiliki baris
    for (const line of lines) {
        if (!line.sku || !remainingPoolMilli.has(line.sku) || line.reserved <= 0) {
            continue;
        }
        const avail = remainingPoolMilli.get(line.sku) ?? 0;
        const keep = Math.min(toMilli(line.quantity), toMilli(line.reserved), avail);
        if (keep > 0) {
            assignedMilli.set(line.id, keep);
            remainingPoolMilli.set(line.sku, avail - keep);
        }
    }

    // Pass 2: isi sisa kebutuhan baris dari sisa pool SKU
    for (const line of lines) {
        if (!line.sku || !remainingPoolMilli.has(line.sku)) {
            continue;
        }
        const avail = remainingPoolMilli.get(line.sku) ?? 0;
        const current = assignedMilli.get(line.id) ?? 0;
        const needLeft = Math.max(0, toMilli(line.quantity) - current);
        const add = Math.min(needLeft, avail);
        if (add > 0) {
            assignedMilli.set(line.id, current + add);
            remainingPoolMilli.set(line.sku, avail - add);
        }
    }

    const result = new Map<number, number>();
    for (const line of lines) {
        result.set(line.id, fromMilli(assignedMilli.get(line.id) ?? 0));
    }
    return result;
}

export function packingStock(order: ShoppingOrder): Map<number, number> {
    const stock = allocateDefaultStockByLine(order.lines, buildOrderPoolBySku(order.lines));
    for (const item of order.packing_draft?.items ?? []) {
        if (item.use_stock != null) stock.set(Number(item.id), item.use_stock ? Number(item.selected_stock_quantity ?? 0) : 0);
    }
    return stock;
}

export function computeSuggestedPurchase(need: number, selectedStock: number): number {
    return Math.max(0, fromMilli(toMilli(need) - toMilli(selectedStock)));
}

function isValidDecimalInput(raw: string, maxDecimals: number): boolean {
    const trimmed = raw.trim();
    if (!trimmed) {
        return true;
    }
    if (trimmed.startsWith('-')) {
        return false;
    }
    const normalized = trimmed.replace(',', '.');
    const match = /^\d+(?:\.(\d+))?$/.exec(normalized);
    if (!match) {
        return false;
    }
    return (match[1] ?? '').replace(/0+$/, '').length <= maxDecimals;
}

export default function BelanjaPackingWorkspace({
    order,
    orderDetailHref,
    lineAllocationsById = {},
    today,
    admin,
    canInputMarketPrice,
    onClose,
    onStockChange,
    onEstimateChange,
}: Props) {
    const allowMarketPrice = admin || Boolean(canInputMarketPrice);
    const [submissionId] = useState(generateSubmissionId);
    const [purchaseDate, setPurchaseDate] = useState(order.packing_draft?.purchase_date || today);
    const [realizationDate, setRealizationDate] = useState(order.packing_draft?.realization_date || today);
    const [receipts, setReceipts] = useState<SessionReceipt[]>([]);
    const [manualEvidence, setManualEvidence] = useState<File | null>(null);
    const [receiptDiffChecked, setReceiptDiffChecked] = useState(false);
    const [readingReceipt, setReadingReceipt] = useState(false);
    const [textInputOpen, setTextInputOpen] = useState(false);
    const [rawReceiptText, setRawReceiptText] = useState('');
    const [receiptNotice, setReceiptNotice] = useState('');
    const [errorMessage, setErrorMessage] = useState('');
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);
    const submittingRef = useRef(false);
    const fileInputRef = useRef<HTMLInputElement>(null);
    const manualEvidenceInputRef = useRef<HTMLInputElement>(null);
    const receiptDiffRef = useRef<HTMLInputElement>(null);
    const masterCheckboxRef = useRef<HTMLInputElement>(null);
    const deliveredInputRefs = useRef<Record<number, HTMLInputElement | null>>({});
    const priceInputRefs = useRef<Record<number, HTMLInputElement | null>>({});
    const stockInputRefs = useRef<Record<number, HTMLInputElement | null>>({});

    const orderPoolBySku = useMemo(() => buildOrderPoolBySku(order.lines), [order.lines]);

    const buildInitialRows = (): Record<number, RowState> => {
        const defaultAlloc = allocateDefaultStockByLine(order.lines, orderPoolBySku);
        const draftByLine = new Map<number, PackingDraftItem>();
        for (const d of order.packing_draft?.items ?? []) {
            draftByLine.set(Number(d.id), d);
        }

        const init: Record<number, RowState> = {};
        for (const line of order.lines) {
            const saved = draftByLine.get(line.id);
            const defaultUsed = defaultAlloc.get(line.id) ?? 0;
            const hasSavedDelivered =
                line.delivered_quantity !== null && line.delivered_quantity !== undefined;

            if (saved) {
                const hasSavedStockChoice =
                    saved.use_stock !== undefined && saved.use_stock !== null;
                const useStock = hasSavedStockChoice ? Boolean(saved.use_stock) : defaultUsed > 0;
                const savedStockVal = hasSavedStockChoice
                    ? useStock
                        ? Math.max(0, Number(saved.selected_stock_quantity ?? 0))
                        : 0
                    : defaultUsed;
                const hasSavedBought =
                    saved.bought_quantity !== null && saved.bought_quantity !== undefined;
                const suggestedBuy = computeSuggestedPurchase(line.quantity, savedStockVal);

                init[line.id] = {
                    useStock,
                    stockUsed: formatInitialNum(savedStockVal),
                    bought: hasSavedBought
                        ? formatInitialNum(saved.bought_quantity)
                        : formatInitialNum(suggestedBuy),
                    boughtEdited: hasSavedBought,
                    delivered:
                        saved.delivered_quantity !== null && saved.delivered_quantity !== undefined
                            ? formatInitialNum(saved.delivered_quantity)
                            : formatInitialNum(line.delivered_quantity),
                    deliveredEdited:
                        (saved.delivered_quantity !== null && saved.delivered_quantity !== undefined) ||
                        hasSavedDelivered,
                    buyPrice: formatInitialNum(saved.unit_buy_price),
                    remainderAction: saved.remainder_action === 'waste' ? 'waste' : 'stock',
                };
            } else {
                const suggestedBuy = computeSuggestedPurchase(line.quantity, defaultUsed);
                init[line.id] = {
                    useStock: defaultUsed > 0,
                    stockUsed: formatInitialNum(defaultUsed),
                    bought: formatInitialNum(suggestedBuy),
                    boughtEdited: false,
                    delivered: hasSavedDelivered ? formatInitialNum(line.delivered_quantity) : '',
                    deliveredEdited: hasSavedDelivered,
                    buyPrice: '',
                    remainderAction: 'stock',
                };
            }
        }
        return init;
    };

    const [rowStates, setRowStates] = useState<Record<number, RowState>>(buildInitialRows);
    const [initialRowSnapshot] = useState<string>(() => JSON.stringify(buildInitialRows()));

    const packingDraftDirty = useMemo(
        () =>
            JSON.stringify(rowStates) !== initialRowSnapshot ||
            purchaseDate !== (order.packing_draft?.purchase_date || today) ||
            realizationDate !== (order.packing_draft?.realization_date || today),
        [rowStates, initialRowSnapshot, purchaseDate, realizationDate, order.packing_draft, today],
    );

    const packingDraftData = useMemo(
        () => ({ rowStates, purchaseDate, realizationDate }),
        [rowStates, purchaseDate, realizationDate],
    );

    const { clearDraft: clearPackingDraft, notice: packingDraftNotice } = useFormDraft<typeof packingDraftData>({
        key: `shopping-list:packing:${order.id}`,
        data: packingDraftData,
        dirty: packingDraftDirty,
        version: order.version ?? 1,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            if (typeof saved.purchaseDate === 'string' && saved.purchaseDate) {
                setPurchaseDate(saved.purchaseDate);
            }
            if (typeof saved.realizationDate === 'string' && saved.realizationDate) {
                setRealizationDate(saved.realizationDate);
            }
            if (saved.rowStates && typeof saved.rowStates === 'object') {
                const validIds = new Set(order.lines.map((l) => l.id));
                setRowStates((prev) => {
                    const next = { ...prev };
                    for (const [key, val] of Object.entries(saved.rowStates)) {
                        const lineId = Number(key);
                        if (validIds.has(lineId) && val && typeof val === 'object') {
                            const entry = val as Partial<RowState>;
                            const fallback = prev[lineId];
                            if (!fallback) {
                                continue;
                            }
                            next[lineId] = {
                                useStock:
                                    typeof entry.useStock === 'boolean'
                                        ? entry.useStock
                                        : fallback.useStock,
                                stockUsed:
                                    typeof entry.stockUsed === 'string'
                                        ? entry.stockUsed
                                        : fallback.stockUsed,
                                bought:
                                    typeof entry.bought === 'string' ? entry.bought : fallback.bought,
                                boughtEdited:
                                    typeof entry.boughtEdited === 'boolean'
                                        ? entry.boughtEdited
                                        : typeof entry.bought === 'string'
                                          ? true
                                          : fallback.boughtEdited,
                                delivered:
                                    typeof entry.delivered === 'string'
                                        ? entry.delivered
                                        : fallback.delivered,
                                deliveredEdited: Boolean(
                                    entry.deliveredEdited ?? fallback.deliveredEdited,
                                ),
                                buyPrice:
                                    typeof entry.buyPrice === 'string'
                                        ? entry.buyPrice
                                        : fallback.buyPrice,
                                remainderAction:
                                    entry.remainderAction === 'waste' ? 'waste' : 'stock',
                            };
                        }
                    }
                    return next;
                });
            }
        },
        onDiscard: () => {
            setRowStates(buildInitialRows());
            setPurchaseDate(order.packing_draft?.purchase_date || today);
            setRealizationDate(order.packing_draft?.realization_date || today);
        },
    });

    // Kumpulkan sumber harga & total aktual per ingredient dari multi-nota (tanpa rata-rata otomatis).
    const receiptAggregates = useMemo(() => {
        const map = new Map<
            number,
            {
                totalQty: number;
                totalCost: number;
                entries: Array<{ label: string; quantity: number; unit_price: number }>;
                distinctPrices: number[];
            }
        >();

        for (const receipt of receipts) {
            for (const item of receipt.items) {
                const current = map.get(item.ingredient_id) ?? {
                    totalQty: 0,
                    totalCost: 0,
                    entries: [],
                    distinctPrices: [],
                };
                current.totalQty = fromMilli(toMilli(current.totalQty) + toMilli(item.quantity));
                current.totalCost = Math.round((current.totalCost + item.quantity * item.unit_price) * 100) / 100;
                current.entries.push({
                    label: receipt.label,
                    quantity: item.quantity,
                    unit_price: item.unit_price,
                });
                if (!current.distinctPrices.some((p) => Math.abs(p - item.unit_price) < 0.01)) {
                    current.distinctPrices.push(item.unit_price);
                }
                map.set(item.ingredient_id, current);
            }
        }

        return map;
    }, [receipts]);

    // Hitung batas maksimum stok tersedia untuk tiap baris (memperhitungkan pemakaian baris lain ber-SKU sama di PO ini).
    const lineStockMeta = useMemo(() => {
        const usedBySkuMilli = new Map<number, number>();
        for (const line of order.lines) {
            if (!line.sku) {
                continue;
            }
            const st = rowStates[line.id];
            if (!st?.useStock) {
                continue;
            }
            const val = parseLocaleDecimal(st.stockUsed);
            if (Number.isFinite(val) && val > 0) {
                usedBySkuMilli.set(line.sku, (usedBySkuMilli.get(line.sku) ?? 0) + toMilli(val));
            }
        }

        const meta = new Map<
            number,
            {
                orderPool: number;
                availableForLine: number;
                maxUsableForLine: number;
                selectedStock: number;
                remainingAfterUse: number;
                hasStock: boolean;
            }
        >();

        for (const line of order.lines) {
            const st = rowStates[line.id];
            const orderPool = line.sku ? (orderPoolBySku.get(line.sku) ?? 0) : 0;
            const hasStock = orderPool > 0.0001;
            const rawUsed = hasStock && st?.useStock ? Math.max(0, parseLocaleDecimal(st.stockUsed)) : 0;
            const usedMilli = toMilli(rawUsed);
            const totalSkuUsedMilli = line.sku ? (usedBySkuMilli.get(line.sku) ?? 0) : 0;
            const otherLinesUsedMilli = Math.max(0, totalSkuUsedMilli - usedMilli);
            const availableForLineMilli = Math.max(0, toMilli(orderPool) - otherLinesUsedMilli);
            const maxUsableForLineMilli = Math.min(availableForLineMilli, toMilli(line.quantity));
            const remainingAfterUseMilli = availableForLineMilli - usedMilli;

            meta.set(line.id, {
                orderPool,
                availableForLine: fromMilli(availableForLineMilli),
                maxUsableForLine: fromMilli(maxUsableForLineMilli),
                selectedStock: fromMilli(usedMilli),
                remainingAfterUse: fromMilli(remainingAfterUseMilli),
                hasStock,
            });
        }

        return meta;
    }, [order.lines, rowStates, orderPoolBySku]);

    useEffect(() => {
        onStockChange?.(new Map(Array.from(lineStockMeta, ([id, meta]) => [id, meta.selectedStock])));
        return () => onStockChange?.(new Map());
    }, [lineStockMeta, onStockChange]);

    const eligibleStockLines = useMemo(
        () => order.lines.filter((line) => (lineStockMeta.get(line.id)?.orderPool ?? 0) > 0.0001),
        [order.lines, lineStockMeta],
    );
    const checkedEligibleCount = useMemo(
        () => eligibleStockLines.filter((line) => Boolean(rowStates[line.id]?.useStock)).length,
        [eligibleStockLines, rowStates],
    );
    const allEligibleChecked =
        eligibleStockLines.length > 0 && checkedEligibleCount === eligibleStockLines.length;
    const someEligibleChecked =
        checkedEligibleCount > 0 && checkedEligibleCount < eligibleStockLines.length;

    const poStockShortages = useMemo(() => {
        const grouped = new Map<
            string,
            { name: string; unit: string; neededMilli: number; availableMilli: number }
        >();
        for (const line of order.lines) {
            const key = line.sku ? `sku:${line.sku}` : `line:${line.id}`;
            const current = grouped.get(key) ?? {
                name: line.name,
                unit: line.unit,
                neededMilli: 0,
                availableMilli: line.sku ? toMilli(orderPoolBySku.get(line.sku) ?? 0) : 0,
            };
            current.neededMilli += toMilli(line.quantity);
            grouped.set(key, current);
        }
        return Array.from(grouped.values())
            .filter((entry) => entry.neededMilli > entry.availableMilli + 1)
            .map((entry) => ({
                name: entry.name,
                unit: entry.unit,
                shortfall: fromMilli(entry.neededMilli - entry.availableMilli),
            }));
    }, [order.lines, orderPoolBySku]);

    useEffect(() => {
        if (masterCheckboxRef.current) {
            masterCheckboxRef.current.indeterminate = someEligibleChecked;
        }
    }, [someEligibleChecked]);

    const priceConflicts = useMemo(() => {
        const list: Array<{
            lineId: number;
            sku: number;
            name: string;
            unit: string;
            entries: Array<{ label: string; quantity: number; unit_price: number }>;
            distinctPrices: number[];
            totalQty: number;
            totalCost: number;
        }> = [];

        for (const line of order.lines) {
            if (!line.sku) continue;
            const agg = receiptAggregates.get(line.sku);
            if (agg && agg.distinctPrices.length > 1) {
                list.push({
                    lineId: line.id,
                    sku: line.sku,
                    name: line.name,
                    unit: line.unit,
                    entries: agg.entries,
                    distinctPrices: agg.distinctPrices,
                    totalQty: agg.totalQty,
                    totalCost: agg.totalCost,
                });
            }
        }
        return list;
    }, [order.lines, receiptAggregates]);

    const totals = useMemo(() => {
        let totalSell = 0;
        let totalBuy = 0;
        let complete = order.lines.length > 0;

        for (const line of order.lines) {
            const state = rowStates[line.id];
            if (!state) continue;
            const bought = parseLocaleDecimal(state.bought);
            const delivered = parseLocaleDecimal(state.delivered);
            const agg = line.sku ? receiptAggregates.get(line.sku) : undefined;
            const sellPrice = line.unit_sell_price ?? 0;

            const lineSell = Math.round(delivered * sellPrice * 100) / 100;
            totalSell = Math.round((totalSell + lineSell) * 100) / 100;

            if (allowMarketPrice) {
                const buyPrice = parseRupiahInput(state.buyPrice);
                const lineBuy =
                    agg && agg.totalQty > 0
                        ? agg.totalCost
                        : Math.round(bought * buyPrice * 100) / 100;
                totalBuy = Math.round((totalBuy + lineBuy) * 100) / 100;

                if (bought > 0.0001 && !agg && buyPrice <= 0) {
                    complete = false;
                }
                if (admin && (sellPrice <= 0 || state.delivered.trim() === '')) {
                    complete = false;
                }
            }
        }

        const diff = Math.round((totalSell - totalBuy) * 100) / 100;
        return { totalSell, totalBuy, diff, complete };
    }, [order.lines, rowStates, receiptAggregates, admin, allowMarketPrice]);

    const handleEstimateChangeRef = useRef(onEstimateChange);
    handleEstimateChangeRef.current = onEstimateChange;

    const totalSellNum = totals.totalSell;
    const totalBuyNum = totals.totalBuy;
    const totalDiffNum = totals.diff;
    const totalCompleteBool = totals.complete;

    useEffect(() => {
        if (!admin || !handleEstimateChangeRef.current) {
            return;
        }
        handleEstimateChangeRef.current({
            totalSell: totalSellNum,
            totalBuy: totalBuyNum,
            diff: totalDiffNum,
            complete: totalCompleteBool,
        });
        return () => handleEstimateChangeRef.current?.(null);
    }, [admin, totalSellNum, totalBuyNum, totalDiffNum, totalCompleteBool]);

    const syncFromReceipts = (nextReceipts: SessionReceipt[]) => {
        const totalsBySku = new Map<number, { qty: number; prices: number[] }>();
        for (const r of nextReceipts) {
            for (const item of r.items) {
                const cur = totalsBySku.get(item.ingredient_id) ?? { qty: 0, prices: [] };
                cur.qty = fromMilli(toMilli(cur.qty) + toMilli(item.quantity));
                if (!cur.prices.some((p) => Math.abs(p - item.unit_price) < 0.01)) {
                    cur.prices.push(item.unit_price);
                }
                totalsBySku.set(item.ingredient_id, cur);
            }
        }

        setRowStates((prev) => {
            const next = { ...prev };
            for (const [sku, agg] of totalsBySku.entries()) {
                const matchingLines = order.lines.filter((line) => line.sku === sku);
                let remainingMilli = toMilli(agg.qty);
                matchingLines.forEach((line, idx) => {
                    const cur = next[line.id];
                    if (!cur) return;
                    const stockUsed = cur.useStock ? Math.max(0, parseLocaleDecimal(cur.stockUsed)) : 0;
                    const lineNeedLeftMilli = Math.max(0, toMilli(line.quantity) - toMilli(stockUsed));
                    const isLast = idx === matchingLines.length - 1;
                    const assignedMilli = isLast
                        ? Math.max(0, remainingMilli)
                        : Math.min(remainingMilli, lineNeedLeftMilli);
                    remainingMilli = Math.max(0, remainingMilli - assignedMilli);
                    next[line.id] = {
                        ...cur,
                        bought: formatInitialNum(fromMilli(assignedMilli)),
                        boughtEdited: true,
                        // Jika hanya 1 harga, isi harga referensi otomatis; jika >1 harga, JANGAN rata-rata otomatis!
                        buyPrice: agg.prices.length === 1 ? String(agg.prices[0]) : cur.buyPrice,
                    };
                });
            }
            return next;
        });
    };

    const matchParsedItemsToOrder = (
        parsedItems: Array<{ name: string; unit?: string | null; bought?: number | null; price?: number | null; written?: number | null }>,
    ): ParsedReceiptLine[] => {
        const matched: ParsedReceiptLine[] = [];
        for (const parsed of parsedItems) {
            const pName = (parsed.name ?? '').trim().toLowerCase();
            const pUnit = (parsed.unit ?? '').trim().toLowerCase();
            const qty = Number(parsed.bought ?? 0);
            const price = Number(parsed.price ?? 0);
            if (!pName || qty <= 0 || price <= 0) continue;

            const targetLine = order.lines.find((line) => {
                if (!line.sku) return false;
                const lName = line.name.trim().toLowerCase();
                const lUnit = line.unit.trim().toLowerCase();
                const nameMatch = lName === pName || lName.includes(pName) || pName.includes(lName);
                const unitMatch = !pUnit || lUnit === pUnit;
                return nameMatch && unitMatch;
            });

            if (targetLine && targetLine.sku) {
                matched.push({
                    ingredient_id: targetLine.sku,
                    name: targetLine.name,
                    unit: targetLine.unit,
                    quantity: fromMilli(toMilli(qty)),
                    unit_price: Math.round(price * 100) / 100,
                    written: parsed.written,
                });
            }
        }
        return matched;
    };

    const interpretReceipt = async (payload: { file?: File; rawText?: string }) => {
        setErrorMessage('');
        setReceiptNotice('');
        setReadingReceipt(true);
        try {
            let fingerprint = '';
            const body = new FormData();
            if (payload.file) {
                fingerprint = await computeFileFingerprint(payload.file);
                if (receipts.some((r) => r.fingerprint === fingerprint)) {
                    setReceiptNotice('Berkas nota ini sudah pernah ditambahkan. Duplikasi nota dicegah.');
                    return;
                }
                body.append('document', payload.file);
            } else if (payload.rawText) {
                fingerprint = `text:${payload.rawText.trim().toLowerCase()}`;
                if (receipts.some((r) => r.fingerprint === fingerprint)) {
                    setReceiptNotice('Teks nota yang sama sudah ditambahkan.');
                    return;
                }
                body.append('raw_text', payload.rawText.trim());
            }

            const response = await fetch('/material-receipts/interpret', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body,
            });
            const data = await response.json();
            if (!response.ok || !Array.isArray(data.items) || data.items.length === 0) {
                setReceiptNotice(
                    data.message ||
                        'Nota belum terbaca otomatis. Anda tetap dapat mengisi jumlah dan harga secara manual di tabel.',
                );
                return;
            }

            const matched = matchParsedItemsToOrder(data.items);
            if (matched.length === 0) {
                setReceiptNotice(
                    'Nota terbaca, namun tidak ada nama barang yang cocok dengan PO ini. Periksa nama barang atau isi manual.',
                );
                return;
            }

            const nextReceipt: SessionReceipt = {
                uid: generateSubmissionId(),
                label: `Nota ${receipts.length + 1}`,
                shop: typeof data.shop === 'string' ? data.shop : '',
                purchase_date: typeof data.date === 'string' && data.date ? data.date : purchaseDate,
                total: typeof data.total === 'number' && Number.isFinite(data.total) ? data.total : null,
                fingerprint,
                evidence: payload.file ?? null,
                items: matched,
            };

            const nextReceipts = [...receipts, nextReceipt];
            setReceipts(nextReceipts);
            setManualEvidence(null);
            setReceiptDiffChecked(false);
            syncFromReceipts(nextReceipts);
            setRawReceiptText('');
            setTextInputOpen(false);
            setReceiptNotice(
                `${nextReceipt.label} berhasil ditambahkan (${matched.length} barang). Periksa hasil sebelum konfirmasi.`,
            );
        } catch {
            setReceiptNotice('Gagal membaca nota otomatis. Lanjutkan dengan isi manual di tabel.');
        } finally {
            setReadingReceipt(false);
        }
    };

    const removeReceipt = (uid: string) => {
        const nextReceipts = receipts
            .filter((r) => r.uid !== uid)
            .map((r, i) => ({ ...r, label: `Nota ${i + 1}` }));
        setReceipts(nextReceipts);
        setReceiptDiffChecked(false);
        syncFromReceipts(nextReceipts);
    };

    const hasReceiptDiscrepancy = useMemo(() => {
        return receipts.some((receipt) => {
            const receiptTotal = receipt.items.reduce(
                (sum, it) => sum + Math.round(it.quantity * it.unit_price * 100) / 100,
                0,
            );
            const totalMismatch =
                receipt.total != null && Math.round(receipt.total * 100) !== Math.round(receiptTotal * 100);
            if (totalMismatch) {
                return true;
            }
            return receipt.items.some((item) => {
                if (item.written == null) {
                    return false;
                }
                const calculated = Math.round(item.quantity * item.unit_price * 100) / 100;
                return Math.round(item.written * 100) !== Math.round(calculated * 100);
            });
        });
    }, [receipts]);

    const clearFieldError = (keys: string[]) => {
        setFieldErrors((prev) => {
            let changed = false;
            const next = { ...prev };
            for (const k of keys) {
                if (k in next) {
                    delete next[k];
                    changed = true;
                }
            }
            if (changed && Object.keys(next).length === 0) {
                setErrorMessage('');
            }
            return changed ? next : prev;
        });
    };

    const updateRow = (lineId: number, patch: Partial<RowState>) => {
        const keysToClear: string[] = [];
        if ('delivered' in patch || 'bought' in patch || 'useStock' in patch || 'stockUsed' in patch) {
            keysToClear.push(`delivered-${lineId}`);
        }
        if ('buyPrice' in patch || 'bought' in patch || 'useStock' in patch || 'stockUsed' in patch) {
            keysToClear.push(`price-${lineId}`);
        }
        if ('useStock' in patch || 'stockUsed' in patch) {
            keysToClear.push(`stock-${lineId}`);
        }
        if (keysToClear.length > 0) {
            clearFieldError(keysToClear);
        }

        setRowStates((prev) => {
            const current = prev[lineId];
            if (!current) return prev;
            return { ...prev, [lineId]: { ...current, ...patch } };
        });
    };

    const handleToggleRowStock = (line: ShoppingLine, checked: boolean) => {
        const hasReceiptMatch = Boolean(line.sku && receiptAggregates.has(line.sku));
        clearFieldError([`stock-${line.id}`, `delivered-${line.id}`, `price-${line.id}`]);

        setRowStates((prev) => {
            const current = prev[line.id];
            if (!current) return prev;

            let nextUsed = 0;
            if (checked) {
                const maxAvailable = lineStockMeta.get(line.id)?.maxUsableForLine ?? 0;
                const previousVal = parseLocaleDecimal(current.stockUsed);
                nextUsed =
                    previousVal > 0.0001
                        ? Math.min(previousVal, maxAvailable)
                        : maxAvailable;
            }

            const suggested = computeSuggestedPurchase(line.quantity, nextUsed);
            const shouldPrefillBought = !current.boughtEdited && !hasReceiptMatch;

            return {
                ...prev,
                [line.id]: {
                    ...current,
                    useStock: checked,
                    stockUsed: formatInitialNum(nextUsed),
                    bought: shouldPrefillBought ? formatInitialNum(suggested) : current.bought,
                },
            };
        });
    };

    const handleChangeRowStockUsed = (line: ShoppingLine, rawValue: string) => {
        const hasReceiptMatch = Boolean(line.sku && receiptAggregates.has(line.sku));
        clearFieldError([`stock-${line.id}`, `delivered-${line.id}`, `price-${line.id}`]);

        const nextUsed =
            rawValue.trim() === '' || !isValidDecimalInput(rawValue, 3)
                ? 0
                : Math.max(0, parseLocaleDecimal(rawValue));
        const suggested = computeSuggestedPurchase(line.quantity, nextUsed);

        setRowStates((prev) => {
            const current = prev[line.id];
            if (!current) return prev;
            const shouldPrefillBought = !current.boughtEdited && !hasReceiptMatch;

            return {
                ...prev,
                [line.id]: {
                    ...current,
                    stockUsed: rawValue,
                    bought: shouldPrefillBought ? formatInitialNum(suggested) : current.bought,
                },
            };
        });
    };

    const handleToggleAllStock = (checked: boolean) => {
        const allErrorKeys = eligibleStockLines.flatMap((line) => [
            `stock-${line.id}`,
            `delivered-${line.id}`,
            `price-${line.id}`,
        ]);
        clearFieldError(allErrorKeys);

        const defaultAlloc = checked
            ? allocateDefaultStockByLine(order.lines, orderPoolBySku)
            : new Map<number, number>();

        setRowStates((prev) => {
            const next = { ...prev };
            for (const line of eligibleStockLines) {
                const current = next[line.id];
                if (!current) continue;
                const hasReceiptMatch = Boolean(line.sku && receiptAggregates.has(line.sku));
                const nextUsed = checked ? (defaultAlloc.get(line.id) ?? 0) : 0;
                const suggested = computeSuggestedPurchase(line.quantity, nextUsed);
                const shouldPrefillBought = !current.boughtEdited && !hasReceiptMatch;

                next[line.id] = {
                    ...current,
                    useStock: checked,
                    stockUsed: formatInitialNum(nextUsed),
                    bought: shouldPrefillBought ? formatInitialNum(suggested) : current.bought,
                };
            }
            return next;
        });
    };

    const readiness = useMemo(() => {
        if (order.lines.length === 0) {
            return { ready: false, reason: 'PO belum memiliki baris barang.' };
        }
        for (const line of order.lines) {
            const st = rowStates[line.id];
            const meta = lineStockMeta.get(line.id);

            if (st?.useStock && meta?.hasStock) {
                const rawStock = st.stockUsed.trim();
                if (!isValidDecimalInput(rawStock, 3)) {
                    return { ready: false, reason: `Periksa jumlah stok dipakai untuk ${line.name}.` };
                }
                const selectedStock = rawStock === '' ? 0 : parseLocaleDecimal(rawStock);
                if (selectedStock > line.quantity + 0.0001) {
                    return {
                        ready: false,
                        reason: `Stok dipakai ${line.name} melebihi kebutuhan (${formatDecimal(line.quantity, 3)} ${line.unit}).`,
                    };
                }
                if (selectedStock > (meta?.availableForLine ?? 0) + 0.0001) {
                    return {
                        ready: false,
                        reason: `Stok dipakai ${line.name} melebihi stok tersedia (${formatDecimal(meta?.availableForLine ?? 0, 3)} ${line.unit}).`,
                    };
                }
            }

            const rawDelivered = (st?.delivered ?? '').trim();
            if (rawDelivered === '') {
                return { ready: false, reason: `Isi kirim aktual untuk ${line.name}.` };
            }
            const delivered = parseLocaleDecimal(rawDelivered);
            if (!Number.isFinite(delivered) || delivered < 0 || rawDelivered.startsWith('-')) {
                return { ready: false, reason: `Periksa jumlah kirim aktual untuk ${line.name}.` };
            }
            if (!isValidDecimalInput(rawDelivered, 2)) {
                return {
                    ready: false,
                    reason: `Kirim aktual untuk ${line.name} harus desimal valid maksimal 2 angka desimal.`,
                };
            }

            const rawBought = (st?.bought ?? '').trim();
            if (rawBought !== '' && !isValidDecimalInput(rawBought, 3)) {
                return {
                    ready: false,
                    reason: `Jumlah dibeli untuk ${line.name} harus desimal valid maksimal 3 angka desimal.`,
                };
            }
            const bought = rawBought === '' ? 0 : parseLocaleDecimal(rawBought);

            if (allowMarketPrice && bought > 0.0001) {
                const agg = line.sku ? receiptAggregates.get(line.sku) : undefined;
                const price = parseRupiahInput(st?.buyPrice ?? '');
                if (!agg && price <= 0) {
                    return {
                        ready: false,
                        reason: `Isi harga pasar per ${line.unit} untuk ${line.name}.`,
                    };
                }
            }

            const selectedStock = meta?.selectedStock ?? 0;
            const maxAvailable = fromMilli(toMilli(selectedStock) + toMilli(bought));
            if (delivered > maxAvailable + 0.0001) {
                return {
                    ready: false,
                    reason: `Stok dipakai + dibeli ${line.name} tidak cukup (maks ${formatDecimal(maxAvailable, 3)} ${line.unit}).`,
                };
            }
        }
        if (allowMarketPrice && hasReceiptDiscrepancy && !receiptDiffChecked) {
            return {
                ready: false,
                reason: 'Periksa dan konfirmasi selisih subtotal nota pembelian sebelum menyelesaikan packing.',
            };
        }
        return { ready: true, reason: 'Siap diselesaikan. Nota dan surat jalan akan terbit otomatis.' };
    }, [order.lines, rowStates, lineStockMeta, allowMarketPrice, receiptAggregates, hasReceiptDiscrepancy, receiptDiffChecked]);

    const submitAction = (
        mode: 'draft' | 'finalize',
        postAction: 'save' | 'whatsapp' | 'print' = 'save',
    ) => {
        if (submittingRef.current || submitting) return;
        setErrorMessage('');
        setFieldErrors({});

        if (mode === 'finalize') {
            if (allowMarketPrice && hasReceiptDiscrepancy && !receiptDiffChecked) {
                const msg = 'Periksa dan konfirmasi selisih subtotal nota pembelian sebelum menyelesaikan packing.';
                setFieldErrors({ 'receipt-diff': msg });
                setErrorMessage(msg);
                window.requestAnimationFrame(() => receiptDiffRef.current?.focus());
                return;
            }
            for (const line of order.lines) {
                const st = rowStates[line.id];
                const meta = lineStockMeta.get(line.id);

                if (st?.useStock && meta?.hasStock) {
                    const rawStock = st.stockUsed.trim();
                    const selectedStock = rawStock === '' ? 0 : parseLocaleDecimal(rawStock);
                    if (!isValidDecimalInput(rawStock, 3) || selectedStock > (meta?.maxUsableForLine ?? 0) + 0.0001) {
                        const msg = `Jumlah stok dipakai untuk ${line.name} maksimal ${formatDecimal(meta?.maxUsableForLine ?? 0, 3)} ${line.unit}.`;
                        setFieldErrors({ [`stock-${line.id}`]: msg });
                        setErrorMessage(msg);
                        window.requestAnimationFrame(() => stockInputRefs.current[line.id]?.focus());
                        return;
                    }
                }

                const rawDelivered = (st?.delivered ?? '').trim();
                if (rawDelivered === '') {
                    const msg = `Isi jumlah dikirim untuk ${line.name} sebelum finalisasi.`;
                    setFieldErrors({ [`delivered-${line.id}`]: msg });
                    setErrorMessage(msg);
                    window.requestAnimationFrame(() => deliveredInputRefs.current[line.id]?.focus());
                    return;
                }
                const delivered = parseLocaleDecimal(rawDelivered);
                if (!Number.isFinite(delivered) || delivered < 0 || !isValidDecimalInput(rawDelivered, 2)) {
                    const msg = `Jumlah dikirim untuk ${line.name} harus angka desimal valid (maksimal 2 desimal).`;
                    setFieldErrors({ [`delivered-${line.id}`]: msg });
                    setErrorMessage(msg);
                    window.requestAnimationFrame(() => deliveredInputRefs.current[line.id]?.focus());
                    return;
                }
                const rawBought = (st?.bought ?? '').trim();
                const bought = rawBought === '' ? 0 : parseLocaleDecimal(rawBought);
                if (allowMarketPrice && bought > 0.0001) {
                    const agg = line.sku ? receiptAggregates.get(line.sku) : undefined;
                    const price = parseRupiahInput(st?.buyPrice ?? '');
                    if (!agg && price <= 0) {
                        const msg = `Isi harga pasar per ${line.unit} untuk ${line.name}.`;
                        setFieldErrors({ [`price-${line.id}`]: msg });
                        setErrorMessage(msg);
                        window.requestAnimationFrame(() => priceInputRefs.current[line.id]?.focus());
                        return;
                    }
                }
                const selectedStock = meta?.selectedStock ?? 0;
                const maxAvailable = fromMilli(toMilli(selectedStock) + toMilli(bought));
                if (delivered > maxAvailable + 0.0001) {
                    const msg = `Jumlah kirim ${line.name} (${formatDecimal(delivered, 2)} ${line.unit}) melebihi stok dipakai + pembelian (${formatDecimal(maxAvailable, 3)} ${line.unit}).`;
                    setFieldErrors({ [`delivered-${line.id}`]: msg });
                    setErrorMessage(msg);
                    window.requestAnimationFrame(() => deliveredInputRefs.current[line.id]?.focus());
                    return;
                }
            }
        }

        submittingRef.current = true;
        setSubmitting(true);

        if (!allowMarketPrice) {
            router.post(
                `/supply-orders/${order.id}/fulfill`,
                {
                    version: order.version ?? 1,
                    status: mode === 'finalize' ? 'delivered' : 'preparing',
                    weight_confirmed: mode === 'finalize',
                    realization_date: mode === 'finalize' ? realizationDate : null,
                    items: order.lines.map((line) => {
                        const raw = (rowStates[line.id]?.delivered ?? '').trim();
                        return {
                            id: line.id,
                            delivered_quantity: raw === '' ? null : parseLocaleDecimal(raw),
                        };
                    }),
                },
                {
                    preserveScroll: true,
                    onSuccess: (page) => {
                        const flash = (page.props as { flash?: { error?: string } }).flash;
                        if (!flash?.error) {
                            clearPackingDraft();
                        }
                    },
                    onError: (errs) => setErrorMessage(Object.values(errs).flat().join(' ')),
                    onFinish: () => {
                        submittingRef.current = false;
                        setSubmitting(false);
                    },
                },
            );
            return;
        }

        const hasFiles =
            receipts.some((r) => r.evidence instanceof File) ||
            (receipts.length === 0 && manualEvidence instanceof File);

        const payload: Record<string, unknown> = {
            mode,
            post_action: postAction,
            version: order.version ?? 1,
            submission_id: submissionId,
            purchase_date: purchaseDate,
            realization_date: realizationDate,
            weight_confirmed: mode === 'finalize',
            items: order.lines.map((line) => {
                const st = rowStates[line.id];
                const meta = lineStockMeta.get(line.id);
                const useStock = Boolean(st?.useStock && meta?.hasStock);
                const rawStock = (st?.stockUsed ?? '').trim();
                const rawBought = (st?.bought ?? '').trim();
                const rawDelivered = (st?.delivered ?? '').trim();
                const rawPrice = (st?.buyPrice ?? '').trim();
                return {
                    id: line.id,
                    use_stock: useStock,
                    selected_stock_quantity:
                        useStock && rawStock !== '' ? parseLocaleDecimal(rawStock) : 0,
                    bought_quantity:
                        rawBought === ''
                            ? mode === 'draft'
                                ? null
                                : 0
                            : parseLocaleDecimal(rawBought),
                    delivered_quantity:
                        rawDelivered === '' ? null : parseLocaleDecimal(rawDelivered),
                    unit_buy_price:
                        rawPrice === ''
                            ? mode === 'draft'
                                ? null
                                : 0
                            : parseRupiahInput(rawPrice),
                    remainder_action: st?.remainderAction ?? 'stock',
                };
            }),
            receipts: receipts.map((r) => {
                const receiptData: Record<string, unknown> = {
                    label: r.label,
                    shop: r.shop || null,
                    purchase_date: r.purchase_date || purchaseDate,
                    invoice_total: r.total ?? null,
                    checked_difference: receiptDiffChecked,
                    items: r.items.map((it) => ({
                        ingredient_id: it.ingredient_id,
                        unit: it.unit,
                        quantity: it.quantity,
                        unit_price: it.unit_price,
                        written: it.written ?? null,
                    })),
                };
                if (r.evidence instanceof File) {
                    receiptData.evidence = r.evidence;
                }
                return receiptData;
            }),
        };

        if (receipts.length === 0 && manualEvidence instanceof File) {
            payload.evidence = manualEvidence;
        }

        router.post(
            `/shopping-list/${order.id}/complete-packing`,
            payload as never,
            {
                forceFormData: hasFiles,
                preserveScroll: true,
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string } }).flash;
                    if (!flash?.error) {
                        clearPackingDraft();
                        setManualEvidence(null);
                    }
                },
                onError: (errs) => setErrorMessage(Object.values(errs).flat().join(' ')),
                onFinish: () => {
                    submittingRef.current = false;
                    setSubmitting(false);
                },
            },
        );
    };

    const purposeCode = formatPurposeCode(order.nota_category);
    const detailHref = orderDetailHref ?? order.order_url ?? `/supply-orders/${order.id}`;

    return (
        <section
            aria-labelledby="workspace-packing-heading"
            className="rounded-2xl border border-line bg-white p-5 sm:p-6 print:hidden"
        >
            {/* Header PO minimalis */}
            <div className="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-4">
                <div className="min-w-0 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2
                            id="workspace-packing-heading"
                            className="font-mono text-lg font-bold tracking-tight text-ink"
                        >
                            {order.po}
                        </h2>
                        {order.number && order.number !== order.po && (
                            <span className="font-mono text-xs text-muted">{order.number}</span>
                        )}
                        {order.nota_category && (
                            <Badge variant="neutral">
                                {purposeCode ? `${order.nota_category} (${purposeCode})` : order.nota_category}
                            </Badge>
                        )}
                        {order.date < today && <Badge variant="danger">Terlambat</Badge>}
                    </div>
                    <p className="text-xs text-muted tabular-nums">
                        {`${order.rs ?? 'Rumah Sakit'} · Kirim ${formatCompactDate(order.date)} · ${order.lines.length} bahan`}
                    </p>
                </div>

                <div className="flex flex-wrap items-end gap-3">
                    {allowMarketPrice && (
                        <div>
                            <label htmlFor="packing-purchase-date" className="mb-1 block text-[11px] font-medium text-muted">
                                Tanggal beli
                            </label>
                            <DateInput
                                id="packing-purchase-date"
                                max={today}
                                value={purchaseDate}
                                onChange={setPurchaseDate}
                                className="w-36 text-xs"
                            />
                        </div>
                    )}
                    <div>
                        <label htmlFor="packing-realization-date" className="mb-1 block text-[11px] font-medium text-muted">
                            Tanggal kirim aktual
                        </label>
                        <DateInput
                            id="packing-realization-date"
                            max={today}
                            value={realizationDate}
                            onChange={setRealizationDate}
                            className="w-36 text-xs"
                        />
                    </div>
                    <AppLink
                        href={detailHref}
                        routeName="supply-orders.show"
                        className="inline-flex min-h-9 items-center rounded-lg border border-outline bg-white px-3 text-xs font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        Detail PO
                    </AppLink>
                    {onClose && (
                        <button
                            type="button"
                            onClick={onClose}
                            className="inline-flex min-h-9 items-center rounded-lg border border-outline bg-white px-3 text-xs font-medium text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            Tutup
                        </button>
                    )}
                </div>
            </div>

            {order.changes.length > 0 && (
                <p className="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2 text-xs text-amber-950">
                    Revisi terakhir:{' '}
                    {order.changes
                        .map(
                            (c) =>
                                `${c.name} ${c.delta > 0 ? '+' : ''}${formatDecimal(c.delta, 3)} ${c.unit}`,
                        )
                        .join(', ')}
                </p>
            )}

            {/* Baris Aksi Multi-Nota (tanpa label teknis AI) */}
            {allowMarketPrice && (
                <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <input
                            ref={fileInputRef}
                            type="file"
                            accept="image/jpeg,image/png,image/webp,application/pdf"
                            className="sr-only"
                            onChange={(e) => {
                                const file = e.target.files?.[0];
                                if (file) {
                                    void interpretReceipt({ file });
                                }
                                e.target.value = '';
                            }}
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={readingReceipt || submitting}
                            onClick={() => fileInputRef.current?.click()}
                        >
                            <Icon name="plus" className="h-3.5 w-3.5" />
                            <span>{readingReceipt ? 'Diproses…' : 'Tambah Nota'}</span>
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={readingReceipt || submitting}
                            onClick={() => setTextInputOpen((prev) => !prev)}
                        >
                            <span>{textInputOpen ? 'Tutup Teks Nota' : 'Tambah Nota Teks'}</span>
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={submitting}
                            onClick={() => {
                                const firstId = order.lines[0]?.id;
                                if (firstId) {
                                    priceInputRefs.current[firstId]?.focus();
                                }
                            }}
                        >
                            Isi Sendiri
                        </Button>
                        {receipts.length === 0 && (
                            <>
                                <input
                                    ref={manualEvidenceInputRef}
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,application/pdf"
                                    className="sr-only"
                                    onChange={(e) => {
                                        const file = e.target.files?.[0] ?? null;
                                        setManualEvidence(file);
                                        e.target.value = '';
                                    }}
                                />
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={submitting}
                                    onClick={() => manualEvidenceInputRef.current?.click()}
                                >
                                    <Icon name="paperclip" className="h-3.5 w-3.5" />
                                    <span>{manualEvidence ? 'Ganti Lampiran Nota' : 'Lampirkan Foto/PDF'}</span>
                                </Button>
                                {manualEvidence && (
                                    <span className="inline-flex items-center gap-1.5 rounded-full border border-line bg-surface-low px-2.5 py-1 text-[11px] text-ink">
                                        <span className="max-w-[160px] truncate">{manualEvidence.name}</span>
                                        <button
                                            type="button"
                                            aria-label="Hapus lampiran nota"
                                            onClick={() => setManualEvidence(null)}
                                            className="text-muted hover:text-danger-text"
                                        >
                                            <Icon name="close" className="h-3 w-3" />
                                        </button>
                                    </span>
                                )}
                            </>
                        )}
                    </div>
                    <span className="text-[11px] text-muted">
                        {admin
                            ? 'Input jumlah dikirim otomatis memperbarui pratinjau nota di bawah.'
                            : 'Input jumlah dikirim otomatis memperbarui pratinjau surat jalan di bawah.'}
                    </span>
                </div>
            )}

            {/* Form Tempel Teks Nota (opsional) */}
            {allowMarketPrice && textInputOpen && (
                <div className="mt-3 rounded-xl border border-line bg-canvas p-3.5 text-xs">
                    <label htmlFor="packing-receipt-text" className="block font-semibold text-ink">
                        Tempel teks nota belanja (satu bahan per baris, mis. Daging sapi 10 kg @Rp35.000/kg)
                    </label>
                    <textarea
                        id="packing-receipt-text"
                        rows={3}
                        value={rawReceiptText}
                        onChange={(e) => setRawReceiptText(e.target.value)}
                        placeholder={'Daging sapi 10 kg @Rp35.000/kg\nKentang 5 kg @Rp15.000/kg'}
                        className="mt-1.5 w-full rounded-lg border border-outline bg-white px-3 py-2 text-xs text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    />
                    <div className="mt-2 flex flex-wrap gap-2">
                        <Button
                            type="button"
                            size="sm"
                            disabled={readingReceipt || !rawReceiptText.trim()}
                            onClick={() => void interpretReceipt({ rawText: rawReceiptText })}
                        >
                            {readingReceipt ? 'Diproses…' : 'Unggah Nota'}
                        </Button>
                        <Button type="button" size="sm" variant="outline" onClick={() => setTextInputOpen(false)}>
                            Batal
                        </Button>
                    </div>
                </div>
            )}

            {receiptNotice && (
                <p role="status" className="mt-3 rounded-lg border border-info-border bg-info-bg px-3.5 py-2 text-xs text-info-text">
                    {receiptNotice}
                </p>
            )}

            {/* Daftar Ringkasan Multi-Nota */}
            {allowMarketPrice && receipts.length > 0 && (
                <div className="mt-3 space-y-2">
                    <p className="text-xs font-semibold text-ink">
                        {`Ringkasan Nota Pembelian (${receipts.length} nota — rincian biaya asli dipertahankan)`}
                    </p>
                    <div className="grid gap-2 sm:grid-cols-2">
                        {receipts.map((receipt) => {
                            const receiptTotal = receipt.items.reduce(
                                (sum, it) => sum + Math.round(it.quantity * it.unit_price * 100) / 100,
                                0,
                            );
                            return (
                                <div
                                    key={receipt.uid}
                                    className="flex items-start justify-between gap-2 rounded-xl border border-line bg-[#F7FAF8] p-3 text-xs"
                                >
                                    <div className="min-w-0 space-y-0.5">
                                        <p className="font-semibold text-ink">
                                            {`${receipt.label}${receipt.shop ? ` · ${receipt.shop}` : ''} (${formatCompactDate(receipt.purchase_date)})`}
                                        </p>
                                        {receipt.evidence && (
                                            <p className="text-[11px] text-success-text">
                                                {`Bukti terlampir: ${receipt.evidence.name}`}
                                            </p>
                                        )}
                                        <p className="text-muted">
                                            {receipt.items
                                                .map(
                                                    (it) =>
                                                        `${it.name} ${formatDecimal(it.quantity, 3)} ${it.unit} @${formatRupiah(it.unit_price)}/${it.unit}`,
                                                )
                                                .join(', ')}
                                        </p>
                                        <p className="font-mono font-semibold text-ink tabular-nums">
                                            {`Subtotal hitung: ${formatRupiah(receiptTotal)}`}
                                        </p>
                                        {receipt.total != null &&
                                            Math.round(receipt.total * 100) !== Math.round(receiptTotal * 100) && (
                                                <p role="alert" className="font-semibold text-amber-900">
                                                    {`Total nota tertulis ${formatRupiah(receipt.total)}, hasil hitung ${formatRupiah(receiptTotal)}. Selisih ${formatRupiah(Math.abs(receipt.total - receiptTotal))}. Periksa sebelum menyimpan.`}
                                                </p>
                                            )}
                                        {receipt.items.map((item, index) => {
                                            const calculated = Math.round(item.quantity * item.unit_price * 100) / 100;
                                            if (item.written == null || Math.round(item.written * 100) === Math.round(calculated * 100)) return null;
                                            return (
                                                <p key={index} role="alert" className="font-semibold text-amber-900">
                                                    {`${item.name}: nota ${formatRupiah(item.written)}, hasil hitung ${formatRupiah(calculated)}. Selisih ${formatRupiah(Math.abs(item.written - calculated))}. Periksa sebelum menyimpan.`}
                                                </p>
                                            );
                                        })}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => removeReceipt(receipt.uid)}
                                        className="shrink-0 rounded-md border border-danger-text/60 bg-white px-2 py-1 text-xs font-semibold text-danger-text hover:bg-danger-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            );
                        })}
                    </div>
                    {hasReceiptDiscrepancy && (
                        <div className="rounded-xl border border-warning-border bg-warning-bg p-3 text-xs text-warning-text">
                            <div className="flex items-start gap-2.5">
                                <input
                                    ref={receiptDiffRef}
                                    id="packing-receipt-diff-confirm"
                                    type="checkbox"
                                    checked={receiptDiffChecked}
                                    aria-invalid={Boolean(fieldErrors['receipt-diff'])}
                                    aria-describedby={fieldErrors['receipt-diff'] ? 'packing-receipt-diff-error' : undefined}
                                    onChange={(e) => {
                                        setReceiptDiffChecked(e.target.checked);
                                        if (e.target.checked) {
                                            clearFieldError(['receipt-diff']);
                                        }
                                    }}
                                    className="mt-0.5 h-4 w-4 shrink-0 rounded border-amber-500 text-primary focus:ring-2 focus:ring-primary"
                                />
                                <label htmlFor="packing-receipt-diff-confirm" className="cursor-pointer font-semibold text-ink">
                                    Saya sudah memeriksa selisih subtotal nota pembelian dan menyetujui nilai hitung sebelum menyelesaikan packing.
                                </label>
                            </div>
                            {fieldErrors['receipt-diff'] && (
                                <p id="packing-receipt-diff-error" role="alert" className="mt-1.5 pl-6 font-semibold text-danger-text">
                                    {fieldErrors['receipt-diff']}
                                </p>
                            )}
                        </div>
                    )}
                </div>
            )}

            {/* Peringatan Konflik Harga Multi-Nota (TANPA rata-rata otomatis) */}
            {allowMarketPrice && priceConflicts.length > 0 && (
                <div className="mt-3 space-y-2">
                    {priceConflicts.map((conflict) => (
                        <div
                            key={conflict.sku}
                            role="alert"
                            className="rounded-xl border border-warning-border bg-warning-bg p-3.5 text-xs text-warning-text"
                        >
                            <p className="font-bold text-ink">
                                {`Ditemukan ${conflict.distinctPrices.length} harga pasar berbeda untuk ${conflict.name}`}
                            </p>
                            <p className="mt-0.5 text-ink">
                                {conflict.entries
                                    .map(
                                        (e) =>
                                            `${e.label}: ${formatDecimal(e.quantity, 3)} ${conflict.unit} @${formatRupiah(e.unit_price)}/${conflict.unit}`,
                                    )
                                    .join(' · ')}
                                {` — Total beli aktual tetap ${formatDecimal(conflict.totalQty, 3)} ${conflict.unit} (${formatRupiah(conflict.totalCost)}).`}
                            </p>
                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                <span className="font-semibold text-ink">Harga referensi tampilan:</span>
                                {conflict.distinctPrices.map((price) => (
                                    <button
                                        key={price}
                                        type="button"
                                        onClick={() => updateRow(conflict.lineId, { buyPrice: String(price) })}
                                        className="rounded-btn border border-warning-border bg-white px-3 py-1 text-xs font-medium text-warning-text transition-colors hover:bg-warning-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/40"
                                    >
                                        {`${formatRupiah(price)}/${conflict.unit}`}
                                    </button>
                                ))}
                                <button
                                    type="button"
                                    onClick={() => {
                                        updateRow(conflict.lineId, { buyPrice: '' });
                                        priceInputRefs.current[conflict.lineId]?.focus();
                                    }}
                                    className="rounded-full border border-primary bg-white px-3 py-1 text-xs font-semibold text-primary hover:bg-primary-soft focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                >
                                    Isi harga sendiri
                                </button>
                            </div>
                        </div>
                    ))}
                </div>
            )}

            {packingDraftNotice && <div className="mt-3">{packingDraftNotice}</div>}

            {errorMessage && (
                <p role="alert" className="mt-3 rounded-lg border border-danger-border bg-danger-bg px-3.5 py-2.5 text-xs font-semibold text-danger-text">
                    {errorMessage}
                </p>
            )}

            {poStockShortages.length > 0 && (
                <div
                    role="status"
                    className="mt-3 flex items-start gap-2.5 rounded-xl border border-warning-border bg-warning-bg px-3.5 py-2.5 text-xs text-warning-text"
                >
                    <Icon name="alert" className="mt-0.5 h-4 w-4 shrink-0" />
                    <div className="min-w-0">
                        <p className="font-semibold text-ink">
                            {`${poStockShortages.length} bahan stok kurang untuk PO ini — perlu dibeli sebelum kirim`}
                        </p>
                        <p className="mt-0.5 text-[11px] text-ink/80 tabular-nums">
                            {poStockShortages
                                .slice(0, 5)
                                .map((s) => `${s.name} (kurang ${formatDecimal(s.shortfall, 3)} ${s.unit})`)
                                .join(' · ')}
                            {poStockShortages.length > 5 ? ` · +${poStockShortages.length - 5} bahan lainnya` : ''}
                        </p>
                    </div>
                </div>
            )}

            {/* Satu Tabel Terpadu Belanja & Packing */}
            <div
                tabIndex={0}
                role="region"
                aria-label="Tabel realisasi belanja dan packing"
                className={`table-region mt-4 overflow-x-auto border border-line/80 ${
                    order.lines.length > 0 ? 'rounded-t-xl' : 'rounded-xl'
                }`}
            >
                <table className="w-full min-w-[720px] text-left text-xs">
                    <caption className="sr-only">
                        {`Daftar belanja dan packing untuk ${order.po}`}
                    </caption>
                    <thead className="border-b border-line bg-canvas/70 text-[11px] font-medium text-muted">
                        <tr>
                            <th scope="col" className="min-w-[170px] px-3.5 py-2.5">Bahan</th>
                            <th scope="col" className="w-24 px-3 py-2.5 text-right">Kebutuhan</th>
                            {allowMarketPrice && <th scope="col" className="min-w-[185px] px-3 py-2.5 text-right">Dibeli</th>}
                            <th scope="col" className="w-28 px-3 py-2.5 text-right">Kirim Aktual</th>
                            {allowMarketPrice && <th scope="col" className="w-32 px-3 py-2.5 text-right">Harga Pasar</th>}
                            {allowMarketPrice && <th scope="col" className="w-28 px-3 py-2.5 text-right">Biaya</th>}
                            {admin && <th scope="col" className="w-28 px-3 py-2.5 text-right">Kontrak</th>}
                            {admin && <th scope="col" className="w-28 px-3 py-2.5 text-right">Tagihan</th>}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line/70 bg-white">
                        {order.lines.map((line) => {
                            const st = rowStates[line.id] ?? {
                                useStock: false,
                                stockUsed: '0',
                                bought: formatInitialNum(line.quantity),
                                boughtEdited: false,
                                delivered: '',
                                deliveredEdited: false,
                                buyPrice: '',
                                remainderAction: 'stock' as const,
                            };
                            const meta = lineStockMeta.get(line.id) ?? {
                                orderPool: 0,
                                availableForLine: 0,
                                maxUsableForLine: 0,
                                selectedStock: 0,
                                remainingAfterUse: 0,
                                hasStock: false,
                            };
                            const hasBoughtInput = st.bought.trim() !== '';
                            const hasDeliveredInput = st.delivered.trim() !== '';
                            const bought = hasBoughtInput ? parseLocaleDecimal(st.bought) : 0;
                            const delivered = hasDeliveredInput ? parseLocaleDecimal(st.delivered) : 0;
                            const suggestedBuy = computeSuggestedPurchase(line.quantity, meta.selectedStock);
                            const remainingQty = hasDeliveredInput
                                ? fromMilli(toMilli(meta.selectedStock) + toMilli(bought) - toMilli(delivered))
                                : 0;
                            const agg = line.sku ? receiptAggregates.get(line.sku) : undefined;
                            const buyPrice = parseRupiahInput(st.buyPrice);
                            const sellPrice = line.unit_sell_price ?? 0;
                            const subtotalBuy =
                                agg && agg.totalQty > 0
                                    ? agg.totalCost
                                    : Math.round(bought * buyPrice * 100) / 100;
                            const subtotalSell = Math.round(delivered * sellPrice * 100) / 100;
                            const maxStockWithPurchase = fromMilli(toMilli(meta.selectedStock) + toMilli(bought));
                            const stockShort = hasDeliveredInput && delivered > maxStockWithPurchase + 0.0001;
                            const stockUseInvalid =
                                st.useStock &&
                                (!isValidDecimalInput(st.stockUsed, 3) ||
                                    meta.selectedStock > meta.maxUsableForLine + 0.0001);
                            const lineAllocations = lineAllocationsById[line.id] ?? [];
                            const stockError = fieldErrors[`stock-${line.id}`];
                            const deliveredError = fieldErrors[`delivered-${line.id}`];
                            const priceError = fieldErrors[`price-${line.id}`];
                            const stockControl = meta.hasStock ? (
                                <div className="mt-1.5 space-y-1 border-t border-line/60 pt-1.5 text-left">
                                    <label
                                        htmlFor={`use-stock-${line.id}`}
                                        className="inline-flex min-h-[32px] cursor-pointer items-center gap-1.5 text-[11px] font-medium text-ink"
                                    >
                                        <input
                                            id={`use-stock-${line.id}`}
                                            type="checkbox"
                                            aria-label={`Gunakan stok ${line.name}`}
                                            checked={st.useStock}
                                            onChange={(e) =>
                                                handleToggleRowStock(line, e.target.checked)
                                            }
                                            className="h-4 w-4 shrink-0 rounded border-outline text-primary accent-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                                        />
                                        <span className="leading-tight">
                                            Gunakan stok{' '}
                                            <span className="font-normal text-muted tabular-nums">
                                                {`(${formatDecimal(meta.availableForLine, 3)} ${line.unit})`}
                                            </span>
                                        </span>
                                    </label>

                                    {st.useStock ? (
                                        <div className="flex items-center justify-end gap-1.5">
                                            <span className="text-[10px] text-muted">Pakai</span>
                                            <input
                                                ref={(el) => {
                                                    stockInputRefs.current[line.id] = el;
                                                }}
                                                type="text"
                                                inputMode="decimal"
                                                aria-label={`Jumlah stok dipakai ${line.name}`}
                                                aria-invalid={Boolean(stockError || stockUseInvalid)}
                                                aria-describedby={stockError ? `packing-stock-${line.id}-error` : undefined}
                                                value={st.stockUsed}
                                                onChange={(e) =>
                                                    handleChangeRowStockUsed(line, e.target.value)
                                                }
                                                className={`w-20 rounded-lg border px-2 py-1 text-right font-mono text-xs tabular-nums focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                    stockError || stockUseInvalid
                                                        ? 'border-danger-text bg-danger-bg/30'
                                                        : 'border-outline bg-white'
                                                }`}
                                            />
                                            <span className="text-[11px] text-muted">{line.unit}</span>
                                        </div>
                                    ) : (
                                        <p className="text-right text-[10px] text-muted tabular-nums">
                                            {`Dipakai 0 ${line.unit}`}
                                        </p>
                                    )}

                                    {st.useStock && meta.remainingAfterUse > 0.0001 && !stockUseInvalid && (
                                        <p className="text-right text-[10px] text-muted tabular-nums">
                                            {`Sisa stok ${formatDecimal(meta.remainingAfterUse, 3)} ${line.unit}`}
                                        </p>
                                    )}

                                    {(stockError || stockUseInvalid) && (
                                        <p
                                            id={`packing-stock-${line.id}-error`}
                                            role="alert"
                                            className="text-right text-[10px] font-medium text-danger-text"
                                        >
                                            {stockError ||
                                                `Maks ${formatDecimal(meta.maxUsableForLine, 3)} ${line.unit}`}
                                        </p>
                                    )}
                                </div>
                            ) : (
                                <p className="mt-1 text-right text-[10px] text-muted tabular-nums">
                                    {`Stok kosong (0 ${line.unit})`}
                                    {st.useStock && parseLocaleDecimal(st.stockUsed) > 0.0001 && (
                                        <span className="mt-0.5 block text-[10px] text-warning-text">
                                            Pilihan stok sebelumnya tidak lagi tersedia
                                        </span>
                                    )}
                                </p>
                            );

                            return (
                                <tr key={line.id} className={stockShort || stockUseInvalid ? 'bg-danger-bg/40' : 'hover:bg-canvas/40'}>
                                    <th scope="row" className="px-3.5 py-3 align-top font-normal">
                                        <p className="text-[13px] font-semibold text-ink">{line.name}</p>
                                        {lineAllocations.length > 0 && (
                                            <p className="mt-0.5 text-[11px] text-muted tabular-nums">
                                                {lineAllocations
                                                    .map(
                                                        (a) =>
                                                            `Alokasi ${a.receipt}: ${formatDecimal(a.quantity, 3)} ${a.unit}`,
                                                    )
                                                    .join(' · ')}
                                            </p>
                                        )}
                                        {line.reserved > 0 && lineAllocations.length === 0 && (
                                            <p className="mt-0.5 text-[11px] text-muted tabular-nums">
                                                {`Cadangan saat ini ${formatDecimal(line.reserved, 3)} ${line.unit}`}
                                            </p>
                                        )}
                                        {!allowMarketPrice && stockControl}
                                        {remainingQty > 0.0001 && (
                                            <div className="mt-1.5 flex flex-wrap items-center gap-2.5">
                                                <span className="font-semibold text-success-text tabular-nums">
                                                    {`Sisa ${formatDecimal(remainingQty, 3)} ${line.unit}`}
                                                </span>
                                                <label className="inline-flex min-h-[28px] cursor-pointer items-center gap-1.5 text-[11px] font-medium text-ink">
                                                    <input
                                                        type="checkbox"
                                                        checked={st.remainderAction !== 'waste'}
                                                        onChange={(e) =>
                                                            updateRow(line.id, {
                                                                remainderAction: e.target.checked
                                                                    ? 'stock'
                                                                    : 'waste',
                                                            })
                                                        }
                                                        className="h-3.5 w-3.5 rounded border-outline text-primary accent-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                                                    />
                                                    <span>Simpan sisa ke inventori</span>
                                                </label>
                                            </div>
                                        )}
                                        {stockShort && (
                                            <p className="mt-1 text-[11px] font-semibold text-danger-text">
                                                {`Stok dipakai + dibeli tidak cukup (maks ${formatDecimal(maxStockWithPurchase, 3)} ${line.unit})`}
                                            </p>
                                        )}
                                    </th>

                                    <td className="px-3 py-3 text-right align-top font-mono font-medium text-ink tabular-nums whitespace-nowrap">
                                        {`${formatDecimal(line.quantity, 3)} ${line.unit}`}
                                    </td>

                                    {allowMarketPrice && (
                                        <td className="px-3 py-3 align-top">
                                            <input
                                                type="text"
                                                inputMode="decimal"
                                                placeholder="0"
                                                aria-label={`Dibeli ${line.name}`}
                                                value={st.bought}
                                                onChange={(e) =>
                                                    updateRow(line.id, {
                                                        bought: e.target.value,
                                                        boughtEdited: true,
                                                    })
                                                }
                                                className="w-full rounded-lg border border-outline bg-white px-2.5 py-1.5 text-right font-mono text-xs tabular-nums focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                            />
                                            <p className="mt-0.5 text-right text-[10px] text-muted tabular-nums">
                                                {`Saran ${formatDecimal(suggestedBuy, 3)} ${line.unit}`}
                                            </p>
                                            {stockControl}
                                        </td>
                                    )}

                                    <td className="px-3 py-3 align-top">
                                        <input
                                            ref={(el) => {
                                                deliveredInputRefs.current[line.id] = el;
                                            }}
                                            type="text"
                                            inputMode="decimal"
                                            placeholder="Isi"
                                            aria-label={`Dikirim ${line.name}`}
                                            aria-invalid={Boolean(deliveredError || stockShort)}
                                            aria-describedby={deliveredError ? `packing-delivered-${line.id}-error` : undefined}
                                            value={st.delivered}
                                            onChange={(e) =>
                                                updateRow(line.id, {
                                                    delivered: e.target.value,
                                                    deliveredEdited: true,
                                                })
                                            }
                                            className={`w-full rounded-lg border px-2.5 py-1.5 text-right font-mono text-xs tabular-nums focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                deliveredError || stockShort
                                                    ? 'border-danger-text bg-danger-bg/30'
                                                    : 'border-outline bg-white'
                                            }`}
                                        />
                                        {deliveredError && (
                                            <p
                                                id={`packing-delivered-${line.id}-error`}
                                                role="alert"
                                                className="mt-1 text-right text-[10px] font-medium text-danger-text"
                                            >
                                                {deliveredError}
                                            </p>
                                        )}
                                    </td>

                                    {allowMarketPrice && (
                                        <td className="px-3 py-3 align-top">
                                            <RupiahInput
                                                ref={(el) => {
                                                    priceInputRefs.current[line.id] = el;
                                                }}
                                                aria-label={`Harga pasar ${line.name}`}
                                                aria-invalid={Boolean(priceError)}
                                                aria-describedby={priceError ? `packing-price-${line.id}-error` : undefined}
                                                placeholder={
                                                    bought <= 0.0001
                                                        ? 'Tidak perlu'
                                                        : agg && agg.distinctPrices.length > 1
                                                          ? 'Pilih / isi'
                                                          : 'Isi harga'
                                                }
                                                value={st.buyPrice}
                                                onValueChange={(nextRaw) => updateRow(line.id, { buyPrice: nextRaw })}
                                                className={`rounded-lg px-2.5 py-1.5 text-right font-mono text-xs tabular-nums ${
                                                    priceError
                                                        ? 'border-danger-text bg-danger-bg/30 focus:border-danger-text focus:ring-danger-text/20'
                                                        : 'border-line bg-white focus:border-sage-teal focus:ring-sage-teal/20'
                                                }`}
                                            />
                                            {priceError && (
                                                <p
                                                    id={`packing-price-${line.id}-error`}
                                                    role="alert"
                                                    className="mt-1 text-right text-[10px] font-medium text-danger-text"
                                                >
                                                    {priceError}
                                                </p>
                                            )}
                                            {agg && agg.distinctPrices.length > 1 && (
                                                <span className="mt-0.5 block text-right text-[10px] text-warning-text">
                                                    Rincian nota dipakai
                                                </span>
                                            )}
                                        </td>
                                    )}

                                    {allowMarketPrice && (
                                        <td className="px-3 py-3 text-right align-top font-mono font-medium tabular-nums text-ink">
                                            {subtotalBuy > 0 ? formatRupiah(subtotalBuy) : '—'}
                                        </td>
                                    )}

                                    {admin && (
                                        <td className="px-3 py-3 text-right align-top font-mono tabular-nums text-muted">
                                            {formatRupiah(sellPrice)}
                                        </td>
                                    )}

                                    {admin && (
                                        <td className="px-3 py-3 text-right align-top font-mono font-semibold tabular-nums text-ink">
                                            {formatRupiah(subtotalSell)}
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>

            {/* Master checkbox Gunakan stok tersedia untuk semua bahan di bawah tabel (dengan status parsial/indeterminate) */}
            {order.lines.length > 0 && (
                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-full border border-lime-soft/70 bg-lime-tint px-4 py-1 text-xs">
                    <label
                        htmlFor={`use-all-stock-${order.id}`}
                        className={`inline-flex min-h-[44px] items-center gap-2.5 font-semibold ${
                            eligibleStockLines.length > 0
                                ? 'cursor-pointer text-ink'
                                : 'cursor-not-allowed text-muted'
                        }`}
                    >
                        <input
                            ref={masterCheckboxRef}
                            id={`use-all-stock-${order.id}`}
                            type="checkbox"
                            disabled={eligibleStockLines.length === 0}
                            checked={allEligibleChecked}
                            onChange={(e) => handleToggleAllStock(e.target.checked)}
                            className="h-4 w-4 rounded-full border-outline text-pine-dark accent-pine-dark focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sage-teal disabled:cursor-not-allowed disabled:opacity-50"
                        />
                        <span>Gunakan stok tersedia untuk semua bahan</span>
                    </label>
                    <span className="text-xs font-medium text-muted tabular-nums">
                        {eligibleStockLines.length > 0
                            ? `${checkedEligibleCount}/${eligibleStockLines.length} bahan memakai stok`
                            : 'Tidak ada stok tersedia'}
                    </span>
                </div>
            )}

            {/* Pratinjau Nota RS (Admin) atau Pratinjau Surat Jalan Bebas Harga (Gudang) — tampil saat input siap */}
            {readiness.ready && (admin ? (
                <div className="mt-5 rounded-xl border border-line bg-[#F8FAFC] p-4 sm:p-5">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                        <div>
                            <p className="text-[11px] font-bold uppercase tracking-wider text-muted">
                                Pratinjau Nota RS
                            </p>
                            <p className="mt-0.5 text-sm font-bold text-ink">
                                {order.rs ?? 'Rumah Sakit'}
                                {order.nota_category ? ` · Peruntukan ${order.nota_category}` : ''}
                            </p>
                        </div>
                        <span className="font-mono text-xs text-muted tabular-nums">
                            {`${order.po} · Kirim ${formatCompactDate(realizationDate)}`}
                        </span>
                    </div>

                    <div className="mt-3 divide-y divide-line/60 text-xs">
                        {order.lines.map((line) => {
                            const delivered = parseLocaleDecimal(rowStates[line.id]?.delivered ?? '');
                            const sellPrice = line.unit_sell_price ?? 0;
                            const lineTotal = Math.round(delivered * sellPrice * 100) / 100;
                            return (
                                <div key={line.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span className="font-medium text-ink">{line.name}</span>
                                    <div className="flex items-center gap-4 font-mono tabular-nums">
                                        <span className="text-muted">
                                            {`${formatDecimal(delivered, 3)} ${line.unit} × ${formatRupiah(sellPrice)}`}
                                        </span>
                                        <span className="min-w-[96px] text-right font-semibold text-ink">
                                            {formatRupiah(lineTotal)}
                                        </span>
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
                        <span className="text-xs font-semibold text-muted">
                            {`Total Tagihan Nota · Biaya beli tercatat ${formatRupiah(totals.totalBuy)}`}
                        </span>
                        <span className="font-mono text-lg font-bold text-primary tabular-nums">
                            {formatRupiah(totals.totalSell)}
                        </span>
                    </div>
                </div>
            ) : (
                <div className="mt-5 rounded-xl border border-line bg-[#F8FAFC] p-4 sm:p-5">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                        <div>
                            <p className="text-[11px] font-bold uppercase tracking-wider text-muted">
                                Pratinjau Surat Jalan (Bebas Harga Jual)
                            </p>
                            <p className="mt-0.5 text-sm font-bold text-ink">
                                {order.rs ?? 'Rumah Sakit'}
                                {order.nota_category ? ` · Peruntukan ${order.nota_category}` : ''}
                            </p>
                        </div>
                        <span className="font-mono text-xs text-muted tabular-nums">
                            {`${order.po} · Kirim ${formatCompactDate(realizationDate)}`}
                        </span>
                    </div>

                    <div className="mt-3 divide-y divide-line/60 text-xs">
                        {order.lines.map((line) => {
                            const delivered = parseLocaleDecimal(rowStates[line.id]?.delivered ?? '');
                            return (
                                <div key={line.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <span className="font-medium text-ink">{line.name}</span>
                                    <span className="font-mono font-semibold text-ink tabular-nums">
                                        {`${formatDecimal(delivered, 3)} ${line.unit}`}
                                    </span>
                                </div>
                            );
                        })}
                    </div>

                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3 text-xs text-muted">
                        <span>{`Total ${order.lines.length} bahan pada surat jalan`}</span>
                        {allowMarketPrice && totals.totalBuy > 0 && (
                            <span className="font-mono font-semibold text-ink tabular-nums">
                                {`Total belanja pasar tercatat: ${formatRupiah(totals.totalBuy)}`}
                            </span>
                        )}
                    </div>
                </div>
            ))}

            <div className="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                <p id="packing-readiness-hint" role="status" className="text-xs text-muted">
                    {readiness.reason}
                </p>
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={submitting}
                        onClick={() => submitAction('draft')}
                        className="min-h-[44px] rounded-full border-line bg-white px-5 text-ink hover:bg-surface-low"
                    >
                        {submitting ? 'Menyimpan...' : 'Simpan Draf'}
                    </Button>
                    <Button
                        type="button"
                        disabled={submitting || !readiness.ready}
                        aria-describedby="packing-readiness-hint"
                        onClick={() => submitAction('finalize', 'save')}
                        className="min-h-[44px] rounded-full bg-sage-teal px-5 text-white hover:bg-pine-dark disabled:opacity-60"
                    >
                        <Icon name="check" className="h-4 w-4" />
                        <span>{submitting ? 'Menyimpan...' : 'Selesaikan Packing'}</span>
                    </Button>
                </div>
            </div>
        </section>
    );
}
