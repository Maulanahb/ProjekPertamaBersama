import { router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { DateInput } from '@/Components/Forms/FormInputs';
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
    fingerprint: string;
    items: ParsedReceiptLine[];
}

interface RowState {
    bought: string;
    delivered: string;
    deliveredEdited: boolean;
    buyPrice: string;
    remainderAction: 'stock' | 'waste';
}

interface Props {
    order: ShoppingOrder;
    today: string;
    admin: boolean;
    canInputMarketPrice?: boolean;
    onClose: () => void;
    onEstimateChange?: (estimate: {
        totalSell: number;
        totalBuy: number;
        diff: number;
        complete: boolean;
    } | null) => void;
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

export default function BelanjaPackingWorkspace({
    order,
    today,
    admin,
    canInputMarketPrice,
    onClose,
    onEstimateChange,
}: Props) {
    const allowMarketPrice = admin || Boolean(canInputMarketPrice);
    const [submissionId] = useState(generateSubmissionId);
    const [purchaseDate, setPurchaseDate] = useState(order.packing_draft?.purchase_date || today);
    const [realizationDate, setRealizationDate] = useState(order.packing_draft?.realization_date || today);
    const [receipts, setReceipts] = useState<SessionReceipt[]>([]);
    const [readingAi, setReadingAi] = useState(false);
    const [textInputOpen, setTextInputOpen] = useState(false);
    const [rawReceiptText, setRawReceiptText] = useState('');
    const [aiNotice, setAiNotice] = useState('');
    const [errorMessage, setErrorMessage] = useState('');
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);
    const submittingRef = useRef(false);
    const fileInputRef = useRef<HTMLInputElement>(null);
    const deliveredInputRefs = useRef<Record<number, HTMLInputElement | null>>({});
    const priceInputRefs = useRef<Record<number, HTMLInputElement | null>>({});

    const formatInitialNum = (val: number | null | undefined): string => {
        if (val === null || val === undefined || !Number.isFinite(Number(val))) {
            return '';
        }
        return String(val).replace('.', ',');
    };

    const buildInitialRows = (): Record<number, RowState> => {
        const draftByLine = new Map<number, PackingDraftItem>();
        for (const d of order.packing_draft?.items ?? []) {
            draftByLine.set(Number(d.id), d);
        }
        const init: Record<number, RowState> = {};
        for (const line of order.lines) {
            const saved = draftByLine.get(line.id);
            if (saved) {
                init[line.id] = {
                    bought: formatInitialNum(saved.bought_quantity),
                    delivered:
                        saved.delivered_quantity !== null && saved.delivered_quantity !== undefined
                            ? formatInitialNum(saved.delivered_quantity)
                            : formatInitialNum(line.delivered_quantity),
                    deliveredEdited:
                        (saved.delivered_quantity !== null && saved.delivered_quantity !== undefined) ||
                        (line.delivered_quantity !== null && line.delivered_quantity !== undefined),
                    buyPrice: formatInitialNum(saved.unit_buy_price),
                    remainderAction: saved.remainder_action === 'waste' ? 'waste' : 'stock',
                };
            } else {
                const hasSavedDelivered =
                    line.delivered_quantity !== null && line.delivered_quantity !== undefined;
                init[line.id] = {
                    bought: '',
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
                            next[lineId] = {
                                bought: typeof entry.bought === 'string' ? entry.bought : prev[lineId]?.bought ?? '',
                                delivered: typeof entry.delivered === 'string' ? entry.delivered : prev[lineId]?.delivered ?? '',
                                deliveredEdited: Boolean(entry.deliveredEdited ?? prev[lineId]?.deliveredEdited),
                                buyPrice: typeof entry.buyPrice === 'string' ? entry.buyPrice : prev[lineId]?.buyPrice ?? '',
                                remainderAction: entry.remainderAction === 'waste' ? 'waste' : 'stock',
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
                current.totalQty = Math.round((current.totalQty + item.quantity) * 1000) / 1000;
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

                if (bought > 0 && !agg && buyPrice <= 0) {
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
                cur.qty = Math.round((cur.qty + item.quantity) * 1000) / 1000;
                if (!cur.prices.some((p) => Math.abs(p - item.unit_price) < 0.01)) {
                    cur.prices.push(item.unit_price);
                }
                totalsBySku.set(item.ingredient_id, cur);
            }
        }

        setRowStates((prev) => {
            const next = { ...prev };
            for (const line of order.lines) {
                if (!line.sku) continue;
                const agg = totalsBySku.get(line.sku);
                if (!agg) continue;
                const cur = next[line.id];
                if (!cur) continue;
                const nextBought = String(agg.qty);
                next[line.id] = {
                    ...cur,
                    bought: nextBought,
                    // Jika hanya 1 harga, isi harga referensi otomatis; jika >1 harga, JANGAN rata-rata otomatis!
                    buyPrice: agg.prices.length === 1 ? String(agg.prices[0]) : cur.buyPrice,
                };
            }
            return next;
        });
    };

    const matchParsedItemsToOrder = (
        parsedItems: Array<{ name: string; unit?: string | null; bought?: number | null; price?: number | null }>,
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
                    quantity: Math.round(qty * 1000) / 1000,
                    unit_price: Math.round(price * 100) / 100,
                });
            }
        }
        return matched;
    };

    const interpretReceipt = async (payload: { file?: File; rawText?: string }) => {
        setErrorMessage('');
        setAiNotice('');
        setReadingAi(true);
        try {
            let fingerprint = '';
            const body = new FormData();
            if (payload.file) {
                fingerprint = await computeFileFingerprint(payload.file);
                if (receipts.some((r) => r.fingerprint === fingerprint)) {
                    setAiNotice('Berkas nota ini sudah pernah ditambahkan. Duplikasi nota dicegah.');
                    return;
                }
                body.append('document', payload.file);
            } else if (payload.rawText) {
                fingerprint = `text:${payload.rawText.trim().toLowerCase()}`;
                if (receipts.some((r) => r.fingerprint === fingerprint)) {
                    setAiNotice('Teks nota yang sama sudah ditambahkan.');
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
                setAiNotice(
                    data.message ||
                        'Nota belum terbaca otomatis. Anda tetap dapat mengisi jumlah dan harga secara manual di tabel.',
                );
                return;
            }

            const matched = matchParsedItemsToOrder(data.items);
            if (matched.length === 0) {
                setAiNotice(
                    'Nota terbaca, namun tidak ada nama barang yang cocok dengan PO ini. Periksa nama barang atau isi manual.',
                );
                return;
            }

            const nextReceipt: SessionReceipt = {
                uid: generateSubmissionId(),
                label: `Nota ${receipts.length + 1}`,
                shop: typeof data.shop === 'string' ? data.shop : '',
                purchase_date: typeof data.date === 'string' && data.date ? data.date : purchaseDate,
                fingerprint,
                items: matched,
            };

            const nextReceipts = [...receipts, nextReceipt];
            setReceipts(nextReceipts);
            syncFromReceipts(nextReceipts);
            setRawReceiptText('');
            setTextInputOpen(false);
            setAiNotice(`${nextReceipt.label} berhasil ditambahkan (${matched.length} barang). Periksa hasil sebelum konfirmasi.`);
        } catch {
            setAiNotice('Gagal menghubungi pembaca nota AI. Lanjutkan dengan isi manual di tabel.');
        } finally {
            setReadingAi(false);
        }
    };

    const removeReceipt = (uid: string) => {
        const nextReceipts = receipts
            .filter((r) => r.uid !== uid)
            .map((r, i) => ({ ...r, label: `Nota ${i + 1}` }));
        setReceipts(nextReceipts);
        syncFromReceipts(nextReceipts);
    };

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
        if ('delivered' in patch || 'bought' in patch) {
            keysToClear.push(`delivered-${lineId}`);
        }
        if ('buyPrice' in patch || 'bought' in patch) {
            keysToClear.push(`price-${lineId}`);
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

    const readiness = useMemo(() => {
        if (order.lines.length === 0) {
            return { ready: false, reason: 'PO belum memiliki baris barang.' };
        }
        for (const line of order.lines) {
            const st = rowStates[line.id];
            const rawDelivered = (st?.delivered ?? '').trim();
            if (rawDelivered === '') {
                return { ready: false, reason: `Isi kirim aktual untuk ${line.name}.` };
            }
            const delivered = parseLocaleDecimal(rawDelivered);
            if (!Number.isFinite(delivered) || delivered < 0 || rawDelivered.startsWith('-')) {
                return { ready: false, reason: `Periksa jumlah kirim aktual untuk ${line.name}.` };
            }
            const normalizedDelivered = rawDelivered.replace(',', '.');
            const deliveredDecMatch = /^\d+(?:\.(\d+))?$/.exec(normalizedDelivered);
            if (!deliveredDecMatch) {
                return { ready: false, reason: `Format kirim aktual untuk ${line.name} harus angka desimal valid.` };
            }
            if ((deliveredDecMatch[1] ?? '').replace(/0+$/, '').length > 2) {
                return { ready: false, reason: `Kirim aktual untuk ${line.name} maksimal 2 angka desimal.` };
            }
            const rawBought = (st?.bought ?? '').trim();
            const bought = rawBought === '' ? 0 : parseLocaleDecimal(rawBought);
            if (rawBought !== '') {
                if (rawBought.startsWith('-') || !/^\d+(?:\.(\d+))?$/.test(rawBought.replace(',', '.'))) {
                    return { ready: false, reason: `Periksa jumlah dibeli untuk ${line.name}.` };
                }
                const boughtDec = (rawBought.replace(',', '.').split('.')[1] ?? '').replace(/0+$/, '');
                if (boughtDec.length > 3) {
                    return { ready: false, reason: `Jumlah dibeli untuk ${line.name} maksimal 3 angka desimal.` };
                }
            }
            if (allowMarketPrice) {
                const agg = line.sku ? receiptAggregates.get(line.sku) : undefined;
                const price = parseRupiahInput(st?.buyPrice ?? '');
                if (bought > 0 && !agg && price <= 0) {
                    return { ready: false, reason: `Isi harga pasar per ${line.unit} untuk ${line.name}.` };
                }
            }
            const usableStock = Math.round((line.free + line.reserved) * 1000) / 1000;
            const maxAvailable = Math.round((usableStock + bought) * 1000) / 1000;
            if (delivered > maxAvailable + 0.001) {
                return {
                    ready: false,
                    reason: `Stok ${line.name} tidak cukup (maks ${formatDecimal(maxAvailable, 2)} ${line.unit}).`,
                };
            }
        }
        return { ready: true, reason: 'Siap diselesaikan. Nota dan surat jalan akan terbit otomatis.' };
    }, [order.lines, rowStates, allowMarketPrice, receiptAggregates]);

    const submitAction = (mode: 'draft' | 'finalize', postAction: 'save' | 'whatsapp' | 'print' = 'save') => {
        if (submittingRef.current || submitting) return;
        setErrorMessage('');
        setFieldErrors({});

        if (mode === 'finalize') {
            for (const line of order.lines) {
                const st = rowStates[line.id];
                const rawDelivered = (st?.delivered ?? '').trim();
                if (rawDelivered === '') {
                    const msg = `Isi jumlah dikirim untuk ${line.name} sebelum finalisasi.`;
                    setFieldErrors({ [`delivered-${line.id}`]: msg });
                    setErrorMessage(msg);
                    window.requestAnimationFrame(() => deliveredInputRefs.current[line.id]?.focus());
                    return;
                }
                const delivered = parseLocaleDecimal(rawDelivered);
                if (!Number.isFinite(delivered) || delivered < 0) {
                    const msg = `Jumlah dikirim untuk ${line.name} tidak boleh negatif.`;
                    setFieldErrors({ [`delivered-${line.id}`]: msg });
                    setErrorMessage(msg);
                    window.requestAnimationFrame(() => deliveredInputRefs.current[line.id]?.focus());
                    return;
                }
                const rawBought = (st?.bought ?? '').trim();
                const bought = rawBought === '' ? 0 : parseLocaleDecimal(rawBought);
                if (allowMarketPrice) {
                    const agg = line.sku ? receiptAggregates.get(line.sku) : undefined;
                    const price = parseRupiahInput(st?.buyPrice ?? '');
                    if (bought > 0 && !agg && price <= 0) {
                        const msg = `Isi harga pasar per ${line.unit} untuk ${line.name}.`;
                        setFieldErrors({ [`price-${line.id}`]: msg });
                        setErrorMessage(msg);
                        window.requestAnimationFrame(() => priceInputRefs.current[line.id]?.focus());
                        return;
                    }
                    const maxAvailable = Math.round((line.free + line.reserved + bought) * 1000) / 1000;
                    if (delivered > maxAvailable + 0.001) {
                        const msg = `Jumlah kirim ${line.name} (${formatDecimal(delivered, 2)} ${line.unit}) melebihi stok + pembelian (${formatDecimal(maxAvailable, 2)} ${line.unit}).`;
                        setFieldErrors({ [`delivered-${line.id}`]: msg });
                        setErrorMessage(msg);
                        window.requestAnimationFrame(() => deliveredInputRefs.current[line.id]?.focus());
                        return;
                    }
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

        router.post(
            `/shopping-list/${order.id}/complete-packing`,
            {
                mode,
                post_action: postAction,
                version: order.version ?? 1,
                submission_id: submissionId,
                purchase_date: purchaseDate,
                realization_date: realizationDate,
                weight_confirmed: mode === 'finalize',
                items: order.lines.map((line) => {
                    const st = rowStates[line.id];
                    const rawBought = (st?.bought ?? '').trim();
                    const rawDelivered = (st?.delivered ?? '').trim();
                    const rawPrice = (st?.buyPrice ?? '').trim();
                    return {
                        id: line.id,
                        bought_quantity: rawBought === '' ? (mode === 'draft' ? null : 0) : parseLocaleDecimal(rawBought),
                        delivered_quantity: rawDelivered === '' ? null : parseLocaleDecimal(rawDelivered),
                        unit_buy_price: rawPrice === '' ? (mode === 'draft' ? null : 0) : parseRupiahInput(rawPrice),
                        remainder_action: st?.remainderAction ?? 'stock',
                    };
                }),
                receipts: receipts.map((r) => ({
                    label: r.label,
                    shop: r.shop || null,
                    purchase_date: r.purchase_date || purchaseDate,
                    items: r.items.map((it) => ({
                        ingredient_id: it.ingredient_id,
                        unit: it.unit,
                        quantity: it.quantity,
                        unit_price: it.unit_price,
                    })),
                })),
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
    };

    const purposeCode = formatPurposeCode(order.nota_category);

    return (
        <section
            aria-labelledby="workspace-packing-heading"
            className="mb-6 rounded-2xl border border-line bg-white p-5 sm:p-6 print:hidden"
        >
            {/* Header PO minimalis (sesuai rancangan: PO + Peruntukan di kiri, Tanggal Beli di kanan) */}
            <div className="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-4">
                <div className="min-w-0 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2
                            id="workspace-packing-heading"
                            className="font-mono text-lg font-bold tracking-tight text-ink"
                        >
                            {order.po}
                        </h2>
                        {order.nota_category && (
                            <Badge variant="neutral">
                                {purposeCode ? `${order.nota_category} (${purposeCode})` : order.nota_category}
                            </Badge>
                        )}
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
                    <button
                        type="button"
                        onClick={onClose}
                        className="inline-flex min-h-9 items-center rounded-lg border border-outline bg-white px-3 text-xs font-medium text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        Tutup
                    </button>
                </div>
            </div>

            {/* Baris Aksi Multi-Nota (di atas tabel) */}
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
                            disabled={readingAi || submitting}
                            onClick={() => fileInputRef.current?.click()}
                        >
                            <Icon name="plus" className="h-3.5 w-3.5" />
                            <span>{readingAi ? 'Membaca Nota...' : 'Tambah Nota AI (Foto/PDF)'}</span>
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={readingAi || submitting}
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
                            disabled={readingAi || !rawReceiptText.trim()}
                            onClick={() => void interpretReceipt({ rawText: rawReceiptText })}
                        >
                            {readingAi ? 'Memproses...' : 'Baca & Tambahkan Nota'}
                        </Button>
                        <Button type="button" size="sm" variant="outline" onClick={() => setTextInputOpen(false)}>
                            Batal
                        </Button>
                    </div>
                </div>
            )}

            {aiNotice && (
                <p role="status" className="mt-3 rounded-lg border border-info-border bg-info-bg px-3.5 py-2 text-xs text-info-text">
                    {aiNotice}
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
                                    className="flex items-start justify-between gap-2 rounded-xl border border-line bg-[#F8FAFC] p-3 text-xs"
                                >
                                    <div className="min-w-0 space-y-0.5">
                                        <p className="font-semibold text-ink">
                                            {`${receipt.label}${receipt.shop ? ` · ${receipt.shop}` : ''} (${formatCompactDate(receipt.purchase_date)})`}
                                        </p>
                                        <p className="text-muted">
                                            {receipt.items
                                                .map(
                                                    (it) =>
                                                        `${it.name} ${formatDecimal(it.quantity, 3)} ${it.unit} @${formatRupiah(it.unit_price)}/${it.unit}`,
                                                )
                                                .join(', ')}
                                        </p>
                                        <p className="font-mono font-semibold text-ink tabular-nums">
                                            {`Subtotal nota: ${formatRupiah(receiptTotal)}`}
                                        </p>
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
                </div>
            )}

            {/* Peringatan Konflik Harga Multi-Nota (Di atas tabel, TANPA rata-rata otomatis!) */}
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
                                        className="rounded-full border border-amber-700 bg-white px-3 py-1 text-xs font-semibold text-ink hover:bg-amber-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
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

            {/* Tabel Belanja & Packing (Minimalis) */}
            <div
                tabIndex={0}
                role="region"
                aria-label="Tabel realisasi belanja dan packing"
                className="table-region mt-4 overflow-x-auto rounded-xl border border-line/80"
            >
                <table className="w-full min-w-[680px] text-left text-xs">
                    <thead className="border-b border-line bg-canvas/70 text-[11px] font-medium text-muted">
                        <tr>
                            <th scope="col" className="px-3.5 py-2.5">Bahan / PO</th>
                            {allowMarketPrice && <th scope="col" className="w-28 px-3 py-2.5 text-right">Dibeli</th>}
                            <th scope="col" className="w-28 px-3 py-2.5 text-right">Kirim aktual</th>
                            {allowMarketPrice && <th scope="col" className="w-32 px-3 py-2.5 text-right">Pasar/satuan</th>}
                            {admin && <th scope="col" className="px-3 py-2.5 text-right">Kontrak</th>}
                            {allowMarketPrice && <th scope="col" className="px-3 py-2.5 text-right">Biaya bahan</th>}
                            {admin && <th scope="col" className="px-3 py-2.5 text-right">Tagihan</th>}
                            {!allowMarketPrice && <th scope="col" className="px-3 py-2.5 text-right">Stok Tersedia</th>}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line/70 bg-white">
                        {order.lines.map((line) => {
                            const st = rowStates[line.id] ?? {
                                bought: '',
                                delivered: '',
                                deliveredEdited: false,
                                buyPrice: '',
                                remainderAction: 'stock' as const,
                            };
                            const hasBoughtInput = st.bought.trim() !== '';
                            const hasDeliveredInput = st.delivered.trim() !== '';
                            const bought = hasBoughtInput ? parseLocaleDecimal(st.bought) : 0;
                            const delivered = hasDeliveredInput ? parseLocaleDecimal(st.delivered) : 0;
                            const usableStock = Math.round((line.free + line.reserved) * 1000) / 1000;
                            const netToBuy = Math.max(0, Math.round((line.quantity - usableStock) * 1000) / 1000);
                            const diffQty =
                                hasBoughtInput && hasDeliveredInput
                                    ? Math.round((bought - delivered) * 1000) / 1000
                                    : 0;
                            const agg = line.sku ? receiptAggregates.get(line.sku) : undefined;
                            const buyPrice = parseRupiahInput(st.buyPrice);
                            const sellPrice = line.unit_sell_price ?? 0;
                            const subtotalBuy =
                                agg && agg.totalQty > 0
                                    ? agg.totalCost
                                    : Math.round(bought * buyPrice * 100) / 100;
                            const subtotalSell = Math.round(delivered * sellPrice * 100) / 100;
                            const maxStockWithPurchase = Math.round((usableStock + bought) * 1000) / 1000;
                            const stockShort = hasDeliveredInput && delivered > maxStockWithPurchase + 0.001;
                            const deliveredError = fieldErrors[`delivered-${line.id}`];
                            const priceError = fieldErrors[`price-${line.id}`];

                            return (
                                <tr key={line.id} className={stockShort ? 'bg-danger-bg/40' : 'hover:bg-canvas/40'}>
                                    <td className="px-3.5 py-3 align-top">
                                        <p className="text-[13px] font-semibold text-ink">{line.name}</p>
                                        <p className="mt-0.5 text-[11px] text-muted tabular-nums">
                                            {`Dibutuhkan ${formatDecimal(line.quantity, 3)} ${line.unit}`}
                                            {` · Stok tersedia ${formatDecimal(usableStock, 3)} ${line.unit}`}
                                            {line.reserved > 0 ? ` (dialokasikan ${formatDecimal(line.reserved, 3)})` : ''}
                                            {` · Perlu dibeli ${formatDecimal(netToBuy, 3)} ${line.unit}`}
                                        </p>
                                        {allowMarketPrice && diffQty > 0.0001 && (
                                            <div className="mt-1.5 flex flex-wrap items-center gap-3">
                                                <span className="font-semibold text-success-text tabular-nums">
                                                    {`Sisa pembelian ${formatDecimal(diffQty, 3)} ${line.unit}`}
                                                </span>
                                                <label className="inline-flex cursor-pointer items-center gap-1.5 text-[11px] font-medium text-ink">
                                                    <input
                                                        type="checkbox"
                                                        checked={st.remainderAction !== 'waste'}
                                                        onChange={(e) =>
                                                            updateRow(line.id, {
                                                                remainderAction: e.target.checked ? 'stock' : 'waste',
                                                            })
                                                        }
                                                    />
                                                    <span>Simpan sisa ke inventori</span>
                                                </label>
                                            </div>
                                        )}
                                        {stockShort && (
                                            <p className="mt-1 font-semibold text-danger-text">
                                                {`Stok tidak cukup (maks ${formatDecimal(maxStockWithPurchase, 2)} ${line.unit})`}
                                            </p>
                                        )}
                                    </td>
                                    {allowMarketPrice && (
                                        <td className="px-3 py-3 align-top">
                                            <input
                                                type="text"
                                                inputMode="decimal"
                                                placeholder="Isi"
                                                aria-label={`Dibeli ${line.name}`}
                                                value={st.bought}
                                                onChange={(e) => updateRow(line.id, { bought: e.target.value })}
                                                className="w-full rounded-lg border border-outline bg-white px-2.5 py-1.5 text-right font-mono text-xs tabular-nums focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                            />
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
                                            <input
                                                ref={(el) => {
                                                    priceInputRefs.current[line.id] = el;
                                                }}
                                                type="text"
                                                inputMode="numeric"
                                                aria-label={`Harga pasar ${line.name}`}
                                                aria-invalid={Boolean(priceError)}
                                                aria-describedby={priceError ? `packing-price-${line.id}-error` : undefined}
                                                placeholder={agg && agg.distinctPrices.length > 1 ? 'Pilih / isi' : 'Isi harga'}
                                                value={st.buyPrice}
                                                onChange={(e) => updateRow(line.id, { buyPrice: e.target.value })}
                                                className={`w-full rounded-lg border px-2.5 py-1.5 text-right font-mono text-xs tabular-nums focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                                    priceError
                                                        ? 'border-danger-text bg-danger-bg/30'
                                                        : 'border-outline bg-white'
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
                                    {admin && (
                                        <td className="px-3 py-3 text-right font-mono tabular-nums text-muted">
                                            {formatRupiah(sellPrice)}
                                        </td>
                                    )}
                                    {allowMarketPrice && (
                                        <td className="px-3 py-3 text-right font-mono font-medium tabular-nums text-ink">
                                            {subtotalBuy > 0 ? formatRupiah(subtotalBuy) : '—'}
                                        </td>
                                    )}
                                    {admin && (
                                        <td className="px-3 py-3 text-right font-mono font-semibold tabular-nums text-ink">
                                            {formatRupiah(subtotalSell)}
                                        </td>
                                    )}
                                    {!allowMarketPrice && (
                                        <td className="px-3 py-3 text-right font-mono tabular-nums text-ink">
                                            {`${formatDecimal(line.free + line.reserved, 2)} ${line.unit}`}
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>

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
                    >
                        {submitting ? 'Menyimpan...' : 'Simpan Draf'}
                    </Button>
                    <Button
                        type="button"
                        disabled={submitting || !readiness.ready}
                        aria-describedby="packing-readiness-hint"
                        onClick={() => submitAction('finalize', 'save')}
                    >
                        <Icon name="check" className="h-4 w-4" />
                        <span>{submitting ? 'Menyimpan...' : 'Selesaikan Packing'}</span>
                    </Button>
                </div>
            </div>
        </section>
    );
}
