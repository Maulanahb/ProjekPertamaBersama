import { useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import { getCsrfToken } from '@/lib/navigation';
import { useFormDraft } from '@/lib/useFormDraft';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import {
    DateInput,
    FORM_INPUT_CLASS,
    FormField,
    parseDate,
    RequiredFieldsLegend,
    RupiahInput,
    TextareaInput,
    TextInput,
} from '@/Components/Forms/FormInputs';
import ProcurementTabs from '@/Components/Navigation/ProcurementTabs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { convertUnitFactor, formatDecimal } from '@/lib/units';
import type { ReceiptCreateProps, ReceiptEditProps, ReceiptItem } from '@/types/inventory';

export interface FocusOrderContext {
    order_id: number;
    order_number: string;
    external_po_number?: string | null;
    customer_name?: string | null;
    delivery_date: string;
    lines_count: number;
    skipped_names: string[];
    remaining_by_ingredient: Record<string, { need: number; reserved: number; remaining: number; unit: string }>;
}

type ReceiptFormProps = (
    | (ReceiptCreateProps & { initialItems?: ReceiptItem[]; focusOrderContext?: FocusOrderContext | null })
    | ReceiptEditProps
) & {
    embedded?: boolean;
};

const DETAIL_FIELD_KEYS = new Set([
    'purchase_order_id',
    'supplier_id',
    'purchase_date',
    'receipt_date',
    'shop',
    'invoice_total',
    'notes',
    'checked_difference',
    'separate_purchase',
]);

function validateDecimalField(
    rawValue: unknown,
    inputEl: HTMLInputElement | null,
    options: { label: string; required?: boolean; requiredMsg?: string; positive?: boolean; maxDecimals: number },
): { status: 'empty' | 'ok' | 'error'; value: number | null; message?: string } {
    if (inputEl?.validity?.badInput) {
        return { status: 'error', value: null, message: `${options.label} harus berupa angka yang valid.` };
    }
    const raw = String(rawValue ?? '').trim();
    if (raw === '') {
        if (options.required) {
            return {
                status: 'error',
                value: null,
                message: options.requiredMsg ?? `${options.label} wajib diisi.`,
            };
        }
        return { status: 'empty', value: null };
    }
    if (raw.startsWith('-')) {
        return { status: 'error', value: null, message: `${options.label} tidak boleh negatif.` };
    }
    const match = /^(\d+)(?:\.(\d+))?$/.exec(raw);
    if (!match) {
        return { status: 'error', value: null, message: `${options.label} harus berupa angka desimal tanpa notasi ilmiah.` };
    }
    const num = Number(raw);
    if (!Number.isFinite(num)) {
        return { status: 'error', value: null, message: `${options.label} harus berupa angka yang valid.` };
    }
    if (options.positive && num <= 0) {
        const minStr = options.maxDecimals === 3 ? '0,001' : '0,01';
        return { status: 'error', value: null, message: `${options.label} harus lebih besar dari 0 (minimal ${minStr}).` };
    }
    const fraction = (match[2] ?? '').replace(/0+$/, '');
    if (fraction.length > options.maxDecimals) {
        return { status: 'error', value: null, message: `${options.label} maksimal ${options.maxDecimals} angka desimal.` };
    }
    return { status: 'ok', value: num };
}

function focusElementById(id: string) {
    window.requestAnimationFrame(() => {
        const target = document.getElementById(id);
        if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            target.focus();
        }
    });
}

export default function ReceiptForm(props: ReceiptFormProps) {
    const owner = usePage().props.auth.user?.role === 'super_admin';
    const vendorDialog = useRef<HTMLDialogElement>(null);
    const confirmImmediatelyRef = useRef(false);
    const [savingVendor, setSavingVendor] = useState(false);
    const [vendorError, setVendorError] = useState('');
    const [vendors, setVendors] = useState(props.suppliers);

    async function addVendor(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const target = event.currentTarget;
        setSavingVendor(true);
        setVendorError('');
        try {
            const response = await fetch('/material-receipts/vendors', {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': getCsrfToken() },
                body: new FormData(target),
            });
            const result = await response.json();
            if (!response.ok) {
                setVendorError(result.errors?.name?.[0] ?? 'Vendor gagal disimpan. Coba lagi.');
                return;
            }
            setVendors(previous => [...previous, result]);
            setData('supplier_id', String(result.id));
            clearFieldError('supplier_id');
            target.reset();
            vendorDialog.current?.close();
        } catch {
            setVendorError('Gagal menghubungi server. Periksa koneksi Anda.');
        } finally {
            setSavingVendor(false);
        }
    }

    const { purchaseOrders, activeIngredients, conditions, flowContext = {}, backUrl, embedded = false } = props;
    const receipt = 'receipt' in props ? props.receipt : null;
    const focusOrderContext = !receipt && 'focusOrderContext' in props ? (props.focusOrderContext ?? null) : null;
    const poId = 'selectedPoId' in props ? props.selectedPoId : props.receipt.purchase_order_id;
    const selectedPo = purchaseOrders.find((po) => po.id === poId);
    const title = receipt ? `Ubah Draf ${receipt.receipt_number}` : 'Catat Pembelian';
    const blankRow = (): ReceiptItem => ({
        ingredient_id: '',
        good_quantity: 1,
        damaged_quantity: 0,
        damaged_condition: conditions[0]?.value ?? 'rusak',
        unit: '',
        unit_price: '',
        notes: '',
    });
    const shopping = 'shoppingItems' in props ? props.shoppingItems : [];
    const needs = new Map(shopping.map((item) => [item.ingredient_id, item.bought]));
    const [simple, setSimple] = useState(shopping.length > 0 && !selectedPo);
    const initialItems = receipt
        ? props.initialItems
        : selectedPo?.items.length
          ? selectedPo.items
          : 'initialItems' in props && props.initialItems?.length
            ? props.initialItems
            : shopping.length > 0
              ? shopping.map((item) => ({ ...blankRow(), ...item, good_quantity: item.bought ?? '' }))
              : undefined;
    const [submissionId] = useState(() =>
        Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join(''),
    );
    const form = useForm({
        submission_id: submissionId,
        separate_purchase: false,
        purchase_order_id: String((receipt ? poId : selectedPo?.id) ?? ''),
        supplier_id: String((receipt ? receipt.supplier_id : selectedPo?.vendor_id) ?? ''),
        shop: receipt?.shop ?? '',
        source: receipt?.purchase_review?.source ?? 'manual',
        checked_difference: false,
        evidence: null as File | null,
        invoice_total: String(receipt?.purchase_review?.total ?? ''),
        purchase_date: 'today' in props ? (selectedPo?.order_date ?? props.today) : (props.receipt.purchase_date ?? ''),
        receipt_date: 'today' in props ? props.today : (props.receipt.receipt_date ?? ''),
        notes: receipt?.notes ?? '',
        items: initialItems?.length ? initialItems : [blankRow()],
    });
    const { data, setData, errors, processing } = form;
    const formRef = useRef<HTMLFormElement>(null);
    const [clientErrors, setClientErrors] = useState<Record<string, string>>({});
    const [checkedDifference, setCheckedDifference] = useState(false);
    const [separatePurchase, setSeparatePurchase] = useState(false);
    const [reading, setReading] = useState(false);
    const [notice, setNotice] = useState('');
    const subtotal = (row: ReceiptItem) => {
        const boughtRaw = String(row.bought ?? '').trim();
        const qty =
            boughtRaw !== ''
                ? Number(boughtRaw)
                : Number(row.good_quantity || 0) + Number(row.damaged_quantity || 0);
        const priceRaw = String(row.unit_price ?? '').trim();
        const price = priceRaw !== '' ? Number(priceRaw) : 0;
        if (!Number.isFinite(qty) || !Number.isFinite(price) || qty < 0 || price < 0) return 0;
        return Math.round(qty * price * 100) / 100;
    };
    const calculated = data.items.reduce((sum, item) => sum + subtotal(item), 0);
    const invoiceTotalRaw = String(data.invoice_total ?? '').trim();
    const invoiceTotalNum = invoiceTotalRaw !== '' ? Number(invoiceTotalRaw) : Number.NaN;
    const discrepancy =
        data.items.some((item) => {
            const writtenRaw = String(item.written ?? '').trim();
            if (writtenRaw === '') return false;
            const writtenNum = Number(writtenRaw);
            return Number.isFinite(writtenNum) && writtenNum >= 0 && Math.abs(writtenNum - subtotal(item)) >= 0.005;
        }) ||
        (invoiceTotalRaw !== '' &&
            Number.isFinite(invoiceTotalNum) &&
            invoiceTotalNum >= 0 &&
            Math.abs(invoiceTotalNum - calculated) >= 0.005);
    const discrepancySignature = `${calculated}:${data.invoice_total}:${data.items.map((i) => i.written ?? '').join(',')}`;
    const duplicateSignature = JSON.stringify([data.items, data.shop, data.supplier_id, data.purchase_date, data.receipt_date]);
    const pendingRead = useRef<AbortController | null>(null);
    const [suggestion, setSuggestion] = useState<Pick<typeof data, 'items' | 'shop' | 'invoice_total' | 'purchase_date'> | null>(null);
    const [detailOpen, setDetailOpen] = useState(Boolean(selectedPo));

    const initialPoId = 'selectedPoId' in props ? props.selectedPoId : null;
    const draftKey = receipt
        ? `material-receipt:edit:${receipt.id}`
        : initialPoId
          ? `material-receipt:create:po:${initialPoId}`
          : focusOrderContext
            ? `material-receipt:create:order:${focusOrderContext.order_id}`
            : shopping.length > 0
              ? 'material-receipt:create:shopping'
              : 'material-receipt:create';

    const draftData = useMemo(
        () => ({
            purchase_order_id: data.purchase_order_id,
            supplier_id: data.supplier_id,
            shop: data.shop,
            source: data.source,
            invoice_total: data.invoice_total,
            purchase_date: data.purchase_date,
            receipt_date: data.receipt_date,
            notes: data.notes,
            items: data.items,
        }),
        [
            data.purchase_order_id,
            data.supplier_id,
            data.shop,
            data.source,
            data.invoice_total,
            data.purchase_date,
            data.receipt_date,
            data.notes,
            data.items,
        ],
    );

    const { clearDraft, notice: draftNotice } = useFormDraft({
        key: draftKey,
        data: draftData,
        dirty: Boolean(form.isDirty || checkedDifference || separatePurchase),
        hasFiles: !receipt,
        restore: (saved) => {
            setData((prev) => ({
                ...prev,
                purchase_order_id: typeof saved.purchase_order_id === 'string' ? saved.purchase_order_id : prev.purchase_order_id,
                supplier_id: typeof saved.supplier_id === 'string' ? saved.supplier_id : prev.supplier_id,
                shop: typeof saved.shop === 'string' ? saved.shop : prev.shop,
                source: typeof saved.source === 'string' ? saved.source : prev.source,
                invoice_total: typeof saved.invoice_total === 'string' ? saved.invoice_total : prev.invoice_total,
                purchase_date: typeof saved.purchase_date === 'string' ? saved.purchase_date : prev.purchase_date,
                receipt_date: typeof saved.receipt_date === 'string' ? saved.receipt_date : prev.receipt_date,
                notes: typeof saved.notes === 'string' ? saved.notes : prev.notes,
                items: Array.isArray(saved.items) && saved.items.length > 0 ? saved.items : [blankRow()],
                evidence: null,
                checked_difference: false,
                separate_purchase: false,
                submission_id: prev.submission_id,
            }));
            setCheckedDifference(false);
            setSeparatePurchase(false);
            const needsDetailedMode =
                Boolean(saved.purchase_order_id) ||
                (Array.isArray(saved.items) &&
                    saved.items.some(
                        (row) =>
                            !row.ingredient_id ||
                            Number(row.damaged_quantity || 0) > 0 ||
                            String(row.bought ?? '') !== String(row.good_quantity ?? ''),
                    ));
            if (needsDetailedMode) {
                setSimple(false);
            }
            if (saved.purchase_order_id || saved.shop || saved.invoice_total || saved.notes) {
                setDetailOpen(true);
            }
        },
    });

    const combinedErrors = useMemo(() => {
        const merged: Record<string, string> = {};
        for (const [k, v] of Object.entries(errors)) {
            if (typeof v === 'string' && v.length > 0) {
                merged[k] = v;
            }
        }
        for (const [k, v] of Object.entries(clientErrors)) {
            if (v) {
                merged[k] = v;
            }
        }
        return merged;
    }, [errors, clientErrors]);

    const detailNeedsAttention = Boolean(
        discrepancy ||
            !data.receipt_date ||
            Object.keys(combinedErrors).some((key) => DETAIL_FIELD_KEYS.has(key) && !(simple && key === 'purchase_date')),
    );

    const activeFocusOrder = !receipt && !data.purchase_order_id ? focusOrderContext : null;

    useEffect(() => {
        setCheckedDifference(false);
    }, [discrepancySignature]);

    useEffect(() => {
        setSeparatePurchase(false);
    }, [duplicateSignature]);

    function clearFieldError(key: string) {
        setClientErrors((prev) => {
            if (!(key in prev)) return prev;
            const next = { ...prev };
            delete next[key];
            return next;
        });
        if (key in errors) {
            form.clearErrors(key as keyof typeof errors);
        }
    }

    const purchaseDateField = (
        <FormField
            htmlFor="purchase_date"
            label={simple ? 'Tanggal pembelian' : 'Tanggal Pembelian (Opsional)'}
            required={simple}
        >
            <DateInput
                id="purchase_date"
                required={simple}
                aria-invalid={Boolean(combinedErrors.purchase_date)}
                aria-describedby={combinedErrors.purchase_date ? 'purchase_date-error' : undefined}
                value={data.purchase_date}
                onChange={(iso) => {
                    setData('purchase_date', iso);
                    clearFieldError('purchase_date');
                }}
            />
            {combinedErrors.purchase_date && (
                <p id="purchase_date-error" className="mt-1 text-small text-danger-text">
                    {combinedErrors.purchase_date}
                </p>
            )}
        </FormField>
    );

    function keepManual() {
        pendingRead.current?.abort();
        setReading(false);
        setSuggestion(null);
        setNotice('Isian manual dipertahankan. Periksa lampiran sebelum menyimpan.');
    }

    async function readReceipt(file: File) {
        const body = new FormData();
        body.append('document', file);
        const controller = new AbortController();
        pendingRead.current = controller;
        setSuggestion(null);
        setData('evidence', file);
        setReading(true);
        setNotice('');
        try {
            const response = await fetch('/material-receipts/interpret', {
                signal: controller.signal,
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': getCsrfToken() },
                body,
            });
            const result = await response.json();
            if (controller.signal.aborted) return;
            if (!response.ok || !result.items?.length) throw new Error();
            const items = result.items.map((r: { name: string; unit: string | null; bought: number | null; price: number | null; written: number | null }) => {
                const matches = activeIngredients.filter(
                    (i) =>
                        i.name.trim().toLowerCase() === r.name.trim().toLowerCase() &&
                        i.unit.trim().toLowerCase() === r.unit?.trim().toLowerCase(),
                );
                return {
                    ...blankRow(),
                    original: r.name + ' · ' + (r.unit ?? 'satuan belum jelas'),
                    ingredient_id: matches.length === 1 ? String(matches[0].id) : '',
                    unit: r.unit ?? '',
                    bought: r.bought ?? '',
                    good_quantity: '',
                    written: r.written ?? '',
                    unit_price: String(r.price ?? ''),
                };
            });
            setSuggestion({
                items,
                shop: result.shop ?? '',
                invoice_total: String(result.total ?? ''),
                purchase_date: result.date ?? '',
            });
            setNotice('Hasil baca siap diperiksa. Isian Anda belum berubah.');
        } catch {
            if (controller.signal.aborted) return;
            setNotice('Nota tidak terbaca. Isi manual atau coba lagi dengan foto yang lebih jelas.');
        } finally {
            if (!controller.signal.aborted) setReading(false);
        }
    }

    const ingredientOptions = activeIngredients.map((ingredient) => ({
        value: String(ingredient.id),
        label: `${ingredient.name} (${ingredient.unit})`,
    }));

    function applyReceiptPrices() {
        if (!suggestion) return;
        let filled = 0;
        const items = data.items.map((item) => {
            if (item.unit_price !== '' || !item.ingredient_id) return item;
            const matches = suggestion.items.filter(
                (row) =>
                    row.ingredient_id === item.ingredient_id &&
                    row.unit.trim().toLowerCase() === item.unit.trim().toLowerCase(),
            );
            if (matches.length !== 1 || !(Number(matches[0].unit_price) > 0)) return item;
            filled++;
            return { ...item, unit_price: matches[0].unit_price };
        });
        if (filled) {
            setData({ ...data, items, source: 'document', checked_difference: false });
            setClientErrors({});
            setSuggestion(null);
        }
        setNotice(
            filled
                ? `${filled} harga terisi. Periksa harga dan jumlah. ${
                      suggestion.purchase_date && suggestion.purchase_date !== data.purchase_date
                          ? 'Tanggal nota berbeda. Periksa tanggal pembelian.'
                          : 'Tanggal dan jumlah belanja tetap.'
                  }`
                : 'Tidak ada harga kosong yang cocok persis. Periksa nama, satuan, atau baris ganda pada nota.',
        );
    }

    function selectOrder(value: string) {
        if (value === data.purchase_order_id) {
            return;
        }
        pendingRead.current?.abort();
        setReading(false);
        setSuggestion(null);
        setSimple(false);
        const po = purchaseOrders.find((order) => String(order.id) === value);
        setData({
            ...data,
            purchase_order_id: value,
            supplier_id: String(po?.vendor_id ?? ''),
            purchase_date: po?.order_date ?? data.purchase_date,
            items: po?.items.length ? po.items : [blankRow()],
        });
        setClientErrors({});
        form.clearErrors();
    }

    function updateItem(index: number, changes: Partial<ReceiptItem>) {
        setData(
            'items',
            data.items.map((row, i) => (i === index ? { ...row, ...changes } : row)),
        );
        for (const key of Object.keys(changes)) {
            clearFieldError(`items.${index}.${key}`);
        }
    }

    function focusFirstErrorKey(errorMap: Record<string, string | undefined>) {
        const orderedKeys = Object.keys(errorMap).filter((k) => Boolean(errorMap[k]));
        if (orderedKeys.length === 0) return;

        const needsDetails = orderedKeys.some((key) => DETAIL_FIELD_KEYS.has(key) && !(simple && key === 'purchase_date'));
        if (needsDetails) {
            setDetailOpen(true);
        }

        const domOrder: string[] = [
            'purchase_date',
            'shop',
            'invoice_total',
            'separate_purchase',
            'checked_difference',
            'purchase_order_id',
            'supplier_id',
            'receipt_date',
            'notes',
        ];
        data.items.forEach((_, idx) => {
            domOrder.push(
                `items.${idx}.bought`,
                `items.${idx}.written`,
                `items.${idx}.ingredient_id`,
                `items.${idx}.good_quantity`,
                `items.${idx}.damaged_quantity`,
                `items.${idx}.damaged_condition`,
                `items.${idx}.unit`,
                `items.${idx}.unit_price`,
                `items.${idx}.notes`,
            );
        });

        const firstKey = domOrder.find((k) => Boolean(errorMap[k])) ?? orderedKeys[0];
        focusElementById(firstKey);
    }

    function validateClient(): Record<string, string> {
        const nextErrors: Record<string, string> = {};
        const formEl = formRef.current;

        if (!data.purchase_order_id) {
            if (data.shop.length > 150) {
                nextErrors.shop = 'Nama toko maksimal 150 karakter.';
            }
            const totalInput = formEl?.querySelector<HTMLInputElement>('#invoice_total') ?? null;
            const totalCheck = validateDecimalField(data.invoice_total, totalInput, {
                label: 'Total tertulis di nota',
                maxDecimals: 2,
            });
            if (totalCheck.status === 'error' && totalCheck.message) {
                nextErrors.invoice_total = totalCheck.message;
            }
        }

        if (discrepancy && !checkedDifference) {
            nextErrors.checked_difference = 'Centang konfirmasi pemeriksaan selisih nota sebelum menyimpan.';
        }

        const purchaseDateInput = formEl?.querySelector<HTMLInputElement>('#purchase_date') ?? null;
        if (purchaseDateInput) {
            const rawPurchaseDate = purchaseDateInput.value.trim();
            if (simple && rawPurchaseDate === '') {
                nextErrors.purchase_date = 'Tanggal pembelian wajib diisi.';
            } else if (rawPurchaseDate !== '' && parseDate(rawPurchaseDate).error) {
                nextErrors.purchase_date = 'Format tanggal pembelian tidak valid. Gunakan format hh/bb/tttt.';
            }
        } else if (simple && !data.purchase_date) {
            nextErrors.purchase_date = 'Tanggal pembelian wajib diisi.';
        }

        const receiptDateInput = formEl?.querySelector<HTMLInputElement>('#receipt_date') ?? null;
        if (receiptDateInput) {
            const rawReceiptDate = receiptDateInput.value.trim();
            if (rawReceiptDate === '') {
                nextErrors.receipt_date = 'Tanggal penerimaan wajib diisi.';
            } else if (parseDate(rawReceiptDate).error) {
                nextErrors.receipt_date = 'Format tanggal penerimaan tidak valid. Gunakan format hh/bb/tttt.';
            }
        } else if (!data.receipt_date) {
            nextErrors.receipt_date = 'Tanggal penerimaan wajib diisi.';
        }

        if (data.notes.length > 1000) {
            nextErrors.notes = 'Catatan umum maksimal 1.000 karakter.';
        }

        data.items.forEach((item, index) => {
            const prefix = `items.${index}`;
            const rowNum = index + 1;
            const isDirect = !data.purchase_order_id;
            const isSimpleRow =
                simple &&
                isDirect &&
                activeIngredients.some((entry) => String(entry.id) === item.ingredient_id);

            let boughtVal: number | null = null;
            if (isDirect) {
                const boughtInput = formEl?.querySelector<HTMLInputElement>(`[id="${prefix}.bought"]`) ?? null;
                const boughtCheck = validateDecimalField(item.bought, boughtInput, {
                    label: `Pada baris #${rowNum}, jumlah dibeli`,
                    required: true,
                    requiredMsg: `Pada baris #${rowNum}, jumlah dibeli wajib diisi.`,
                    positive: true,
                    maxDecimals: 3,
                });
                if (boughtCheck.status === 'error' && boughtCheck.message) {
                    nextErrors[`${prefix}.bought`] = boughtCheck.message;
                } else if (boughtCheck.status === 'ok') {
                    boughtVal = boughtCheck.value;
                }

                if (!isSimpleRow) {
                    const writtenInput = formEl?.querySelector<HTMLInputElement>(`[id="${prefix}.written"]`) ?? null;
                    const writtenCheck = validateDecimalField(item.written, writtenInput, {
                        label: `Pada baris #${rowNum}, subtotal tertulis`,
                        maxDecimals: 2,
                    });
                    if (writtenCheck.status === 'error' && writtenCheck.message) {
                        nextErrors[`${prefix}.written`] = writtenCheck.message;
                    }
                }
            }

            if (!item.ingredient_id) {
                nextErrors[`${prefix}.ingredient_id`] = `Pada baris #${rowNum}, bahan baku wajib dipilih.`;
            }

            if (!isSimpleRow) {
                const goodInput = formEl?.querySelector<HTMLInputElement>(`[id="${prefix}.good_quantity"]`) ?? null;
                const goodCheck = validateDecimalField(item.good_quantity, goodInput, {
                    label: `Pada baris #${rowNum}, Jumlah Baik`,
                    maxDecimals: 3,
                });
                if (goodCheck.status === 'error' && goodCheck.message) {
                    nextErrors[`${prefix}.good_quantity`] = goodCheck.message;
                }

                const damagedInput = formEl?.querySelector<HTMLInputElement>(`[id="${prefix}.damaged_quantity"]`) ?? null;
                const damagedCheck = validateDecimalField(item.damaged_quantity, damagedInput, {
                    label: `Pada baris #${rowNum}, Jumlah Rusak`,
                    maxDecimals: 3,
                });
                if (damagedCheck.status === 'error' && damagedCheck.message) {
                    nextErrors[`${prefix}.damaged_quantity`] = damagedCheck.message;
                }

                if (goodCheck.status !== 'error' && damagedCheck.status !== 'error') {
                    const goodNum = goodCheck.value ?? 0;
                    const damagedNum = damagedCheck.value ?? 0;
                    if (goodCheck.status === 'empty' && damagedCheck.status === 'empty') {
                        nextErrors[`${prefix}.good_quantity`] = `Pada baris #${rowNum}, isi Jumlah Baik (boleh 0 bila seluruh barang rusak) atau Jumlah Rusak.`;
                    } else if (goodNum + damagedNum <= 0) {
                        nextErrors[`${prefix}.good_quantity`] = `Pada baris #${rowNum}, total Jumlah Baik dan Jumlah Rusak harus lebih besar dari 0.`;
                    } else if (isDirect && boughtVal !== null && boughtVal + 0.0001 < goodNum + damagedNum) {
                        nextErrors[`${prefix}.bought`] = `Pada baris #${rowNum}, jumlah dibeli tidak boleh kurang dari total Jumlah Baik dan Jumlah Rusak.`;
                    }
                }
            }

            if (item.unit.length > 50) {
                nextErrors[`${prefix}.unit`] = `Pada baris #${rowNum}, satuan maksimal 50 karakter.`;
            }

            const priceInput = formEl?.querySelector<HTMLInputElement>(`[id="${prefix}.unit_price"]`) ?? null;
            const priceCheck = validateDecimalField(item.unit_price, priceInput, {
                label: `Pada baris #${rowNum}, harga beli`,
                required: isDirect,
                requiredMsg: `Pada baris #${rowNum}, harga beli aktual wajib diisi (isi 0 jika tanpa biaya).`,
                maxDecimals: 2,
            });
            if (priceCheck.status === 'error' && priceCheck.message) {
                nextErrors[`${prefix}.unit_price`] = priceCheck.message;
            }

            if (item.notes.length > 500) {
                nextErrors[`${prefix}.notes`] = `Pada baris #${rowNum}, catatan baris maksimal 500 karakter.`;
            }
        });

        return nextErrors;
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (reading || processing || suggestion || !data.items.length) return;

        const confirmNow = !receipt && confirmImmediatelyRef.current;
        confirmImmediatelyRef.current = false;

        const nextErrors = validateClient();
        setClientErrors(nextErrors);
        if (Object.keys(nextErrors).length > 0) {
            focusFirstErrorKey(nextErrors);
            return;
        }

        form.transform((values) => ({
            ...values,
            checked_difference: checkedDifference,
            separate_purchase: separatePurchase,
            ...(confirmNow ? { confirm_immediately: true } : {}),
        }));
        const options = {
            onSuccess: () => {
                clearDraft();
            },
            onError: (serverErrors: Record<string, string>) => {
                focusFirstErrorKey(serverErrors);
            },
        };
        if (receipt) {
            form.put(route('material-receipts.update', { materialReceipt: receipt.id, ...flowContext }), options);
        } else {
            form.post(route('material-receipts.store', flowContext), { ...options, preserveState: 'errors' });
        }
    }

    const cancelHref =
        backUrl || (receipt ? route('material-receipts.show', receipt.id) : route('material-receipts.index'));
    const cancelRouteName = cancelHref.includes('/shopping-list')
        ? 'shopping-list.index'
        : cancelHref.includes('/purchase-orders/')
          ? 'purchase-orders.show'
          : receipt
            ? 'material-receipts.show'
            : 'material-receipts.index';

    const formBody = (
        <>
            <dialog ref={vendorDialog} aria-labelledby="new-vendor" className="w-[min(92vw,26rem)] rounded-xl p-5 text-ink backdrop:bg-black/50"
                onCancel={event => { if (savingVendor) event.preventDefault(); }}>
                <form onSubmit={addVendor} className="space-y-4">
                    <h2 id="new-vendor" className="text-lg font-semibold">Tambah Vendor</h2>
                    <label className="block">Nama vendor
                        <input name="name" required maxLength={255} className={FORM_INPUT_CLASS} />
                    </label>
                    {vendorError && <p role="alert" className="text-danger-text">{vendorError}</p>}
                    <div className="flex justify-end gap-3">
                        <Button type="button" disabled={savingVendor} onClick={() => vendorDialog.current?.close()}>Batal</Button>
                        <Button type="submit" disabled={savingVendor}>{savingVendor ? 'Menyimpan...' : 'Simpan Vendor'}</Button>
                    </div>
                </form>
            </dialog>
            <form ref={formRef} onSubmit={submit} noValidate className="space-y-5">
                <ErrorSummary errors={combinedErrors} />
                {draftNotice}
                <RequiredFieldsLegend />
                <details
                    open={Boolean(data.supplier_id || data.purchase_order_id || combinedErrors.supplier_id)}
                    className="rounded-xl border border-line bg-white px-4 py-3"
                >
                    <summary className="cursor-pointer text-sm font-semibold text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                        Vendor (opsional)
                    </summary>
                    <div className="mt-3 space-y-3 border-t border-line pt-3">
                        <FormField
                            htmlFor="supplier_id"
                            label="Pilih Vendor"
                        >
                            <Combobox
                                id="supplier_id" disabled={Boolean(data.purchase_order_id)}
                                aria-invalid={Boolean(combinedErrors.supplier_id)}
                                aria-describedby={combinedErrors.supplier_id ? 'supplier_id-error' : undefined}
                                value={data.supplier_id}
                                onValueChange={(value) => {
                                    setData('supplier_id', value);
                                    clearFieldError('supplier_id');
                                }}
                                searchPlaceholder="Cari vendor..."
                                options={[
                                    { value: '', label: 'Tanpa Vendor / Pembelian Langsung' },
                                    ...vendors.map((supplier) => ({
                                        value: String(supplier.id),
                                        label: supplier.name,
                                    })),
                                ]}
                            />
                            {data.purchase_order_id && (
                                <p className="mt-1 text-xs text-muted">
                                    Vendor diisi otomatis dari Pembelian Vendor terpilih.
                                </p>
                            )}
                            {combinedErrors.supplier_id && (
                                <p id="supplier_id-error" className="mt-1 text-small text-danger-text">
                                    {combinedErrors.supplier_id}
                                </p>
                            )}
                        </FormField>
                        <div className="flex flex-wrap items-center gap-3">
                            {!data.purchase_order_id && (
                                <Button type="button" size="sm" variant="outline" onClick={() => {
                                    setVendorError('');
                                    vendorDialog.current?.showModal();
                                }}>
                                    Tambah Vendor
                                </Button>
                            )}
                            {owner && data.supplier_id && (
                                <a className="inline-flex min-h-9 items-center text-xs font-semibold text-primary underline"
                                    href={route('suppliers.show', data.supplier_id)} target="_blank" rel="noopener noreferrer">
                                    Lihat harga dan riwayat vendor (tab baru)
                                </a>
                            )}
                        </div>
                    </div>
                </details>

                {activeFocusOrder && (
                    <div
                        role="status"
                        className="space-y-1.5 rounded-input border border-info-border bg-info-bg px-4 py-3.5 text-xs text-info-text"
                    >
                        <p className="text-sm font-semibold text-ink">
                            {`Acuan dari Daftar Belanja: ${activeFocusOrder.order_number}${activeFocusOrder.customer_name ? ` · ${activeFocusOrder.customer_name}` : ''}${activeFocusOrder.external_po_number ? ` (PO ${activeFocusOrder.external_po_number})` : ''}`}
                        </p>
                        <p>
                            {activeFocusOrder.lines_count > 0
                                ? `${activeFocusOrder.lines_count} baris bahan yang masih perlu dibeli dimuat tanpa mengisi angka aktual otomatis.`
                                : 'Seluruh bahan pada pesanan ini sudah tercukupi atau tercakup cadangan. Tidak ada baris yang diisi otomatis.'}
                        </p>
                        <ul className="list-inside list-disc space-y-0.5 text-ink/90">
                            <li>
                                <strong>Jumlah dibeli</strong>: total yang dibeli sesuai nota pasar/vendor (wajib diisi aktual, tidak diasumsikan).
                            </li>
                            <li>
                                <strong>Jumlah Baik</strong>: fisik layak yang masuk stok setelah dikonfirmasi Gudang (boleh 0 jika seluruh barang rusak).
                            </li>
                            <li>
                                <strong>Sisa kebutuhan</strong>: selisih pesanan RS yang belum dicadangkan; hanya acuan belanja, bukan jumlah wajib beli.
                            </li>
                        </ul>
                        {activeFocusOrder.skipped_names.length > 0 && (
                            <p className="font-medium text-warning-text">
                                {`Baris dilewati karena bahan tidak aktif/belum cocok atau satuan berbeda: ${activeFocusOrder.skipped_names.join(', ')}.`}
                            </p>
                        )}
                    </div>
                )}

                {simple && <div className="max-w-xs">{purchaseDateField}</div>}

                {/* Langkah 1: Foto / Unggah Nota atau Isi Manual */}
                {!data.purchase_order_id && (
                    <Card className="space-y-3 text-sm">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="font-display text-h3 text-ink">1. Foto / Unggah Nota atau Isi Manual</h2>
                                <p className="text-xs text-muted">
                                    Unggah foto atau PDF nota belanja untuk dibaca otomatis, atau langsung isi baris bahan di bawah.
                                </p>
                            </div>
                            <span className="text-xs font-semibold text-ink tabular-nums">
                                {`Total hitung: Rp ${calculated.toLocaleString('id-ID')}`}
                            </span>
                        </div>
                        {!receipt && (
                            <label className="block">
                                Unggah Nota (foto atau PDF, maks. 8 MB) untuk mengisi harga otomatis. Hasil baca hanya diterapkan setelah Anda menyetujuinya.
                                <input
                                    className="mt-2 block max-w-full rounded-lg border border-outline bg-white px-2.5 py-1.5 text-xs text-ink"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,application/pdf"
                                    disabled={reading || processing}
                                    onChange={(e) => {
                                        const file = e.target.files?.[0];
                                        if (file) void readReceipt(file);
                                        e.target.value = '';
                                    }}
                                />
                            </label>
                        )}
                        {!receipt && (
                            <label className="block text-xs text-muted">
                                Lampirkan bukti saja (opsional)
                                <input
                                    className="mt-1 block max-w-full rounded-lg border border-outline bg-white px-2.5 py-1.5 text-xs text-ink"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,application/pdf"
                                    disabled={reading || !!suggestion || processing}
                                    onChange={(e) => setData('evidence', e.target.files?.[0] ?? null)}
                                />
                            </label>
                        )}
                        {data.evidence && (
                            <p className="text-xs">
                                Bukti yang akan disimpan · {data.evidence.name}{' '}
                                <button
                                    type="button"
                                    className="font-semibold text-primary hover:underline"
                                    onClick={() => {
                                        keepManual();
                                        setData('evidence', null);
                                    }}
                                >
                                    Lepas
                                </button>
                            </p>
                        )}
                        {reading && (
                            <Button type="button" variant="outline" onClick={keepManual}>
                                Hentikan proses dan lanjut manual
                            </Button>
                        )}
                        {suggestion && (
                            <div className="space-y-2 rounded-lg border border-outline p-3">
                                <p>
                                    {suggestion.items.length} baris dari nota. Tanggal {suggestion.purchase_date || 'belum terbaca'}. Pilih isi harga kosong untuk mempertahankan jumlah dan harga yang sudah Anda ketik. Ganti seluruh daftar hanya jika semua barang ada di nota.
                                </p>
                                <ul className="max-h-40 overflow-auto">
                                    {suggestion.items.map((row, index) => (
                                        <li key={index}>
                                            {row.original} → {row.bought} · Rp {row.unit_price}
                                        </li>
                                    ))}
                                </ul>
                                <div className="flex flex-wrap gap-2">
                                    {data.items.some((item) => item.ingredient_id && item.unit_price === '') && (
                                        <Button type="button" onClick={applyReceiptPrices}>
                                            Isi harga kosong dari nota
                                        </Button>
                                    )}
                                    <Button type="button" variant="outline" onClick={keepManual}>
                                        Pertahankan isian manual
                                    </Button>
                                    <Button
                                        type="button"
                                        onClick={() => {
                                            setSimple(false);
                                            setData({
                                                ...data,
                                                ...suggestion,
                                                purchase_date: suggestion.purchase_date || data.purchase_date,
                                                source: 'document',
                                                checked_difference: false,
                                            });
                                            setClientErrors({});
                                            setSuggestion(null);
                                            setNotice('Periksa hasil baca dan isi jumlah fisik sebelum mengirim ke Gudang.');
                                        }}
                                    >
                                        Ganti seluruh daftar dari nota
                                    </Button>
                                </div>
                            </div>
                        )}
                        {(reading || notice) && (
                            <p role="status" className="text-xs text-muted">
                                {reading ? 'Diproses…' : notice}
                            </p>
                        )}
                    </Card>
                )}

                {/* Detail Tambahan (Dilipat, Buka Otomatis Jika Ada Isian Wajib/Error) */}
                <details
                    open={detailOpen || detailNeedsAttention}
                    onToggle={(e) => setDetailOpen(e.currentTarget.open)}
                    className="rounded-[20px] border border-line bg-white p-5"
                >
                    <summary className="cursor-pointer font-display text-h3 text-ink">
                        Detail tambahan (Referensi Pembelian Vendor, tanggal, toko &amp; catatan)
                    </summary>
                    <div className="mt-4 space-y-4 border-t border-line pt-4">
                        {!data.purchase_order_id && (
                            <div className="grid gap-3 text-sm sm:grid-cols-2">
                                {!data.supplier_id && (
                                    <div>
                                        <label htmlFor="shop" className="block text-xs font-semibold text-ink">
                                            Nama toko (opsional)
                                        </label>
                                        <input
                                            id="shop"
                                            className={`${FORM_INPUT_CLASS} mt-1`}
                                            value={data.shop}
                                            maxLength={150}
                                            aria-invalid={Boolean(combinedErrors.shop)}
                                            aria-describedby={combinedErrors.shop ? 'shop-error' : undefined}
                                            onChange={(e) => {
                                                setData('shop', e.target.value);
                                                clearFieldError('shop');
                                            }}
                                        />
                                        {combinedErrors.shop && (
                                            <p id="shop-error" className="mt-1 text-small text-danger-text">
                                                {combinedErrors.shop}
                                            </p>
                                        )}
                                    </div>
                                )}
                                <div>
                                    <label htmlFor="invoice_total" className="block text-xs font-semibold text-ink">
                                        Total tertulis di nota (opsional)
                                    </label>
                                    <RupiahInput
                                        id="invoice_total"
                                        allowDecimal
                                        placeholder="Contoh: 250.000"
                                        className="mt-1 text-right tabular-nums"
                                        value={data.invoice_total}
                                        aria-invalid={Boolean(combinedErrors.invoice_total)}
                                        aria-describedby={combinedErrors.invoice_total ? 'invoice_total-error' : undefined}
                                        onValueChange={(raw) => {
                                            setData('invoice_total', raw);
                                            clearFieldError('invoice_total');
                                        }}
                                    />
                                    {combinedErrors.invoice_total && (
                                        <p id="invoice_total-error" className="mt-1 text-small text-danger-text">
                                            {combinedErrors.invoice_total}
                                        </p>
                                    )}
                                </div>
                            </div>
                        )}
                        {errors.separate_purchase && (
                            <label htmlFor="separate_purchase" className="block text-xs font-medium text-red-700">
                                <input
                                    id="separate_purchase"
                                    type="checkbox"
                                    name="separate_purchase"
                                    checked={separatePurchase}
                                    onChange={(e) => {
                                        setSeparatePurchase(e.target.checked);
                                        clearFieldError('separate_purchase');
                                    }}
                                    className="mr-2 rounded border-outline text-primary focus:ring-primary"
                                />
                                Saya sudah memeriksa nota dan ini pembelian berbeda.
                            </label>
                        )}
                        {discrepancy && (
                            <div>
                                <label htmlFor="checked_difference" className="block text-xs font-medium text-amber-900">
                                    <input
                                        id="checked_difference"
                                        name="checked_difference"
                                        required
                                        type="checkbox"
                                        checked={checkedDifference}
                                        aria-invalid={Boolean(combinedErrors.checked_difference)}
                                        aria-describedby={combinedErrors.checked_difference ? 'checked_difference-error' : undefined}
                                        onChange={(e) => {
                                            setCheckedDifference(e.target.checked);
                                            clearFieldError('checked_difference');
                                        }}
                                        className="mr-2 rounded border-outline text-primary focus:ring-primary"
                                    />
                                    Saya sudah memeriksa selisih nota. Selisih tidak dibagikan ke harga barang.
                                </label>
                                {combinedErrors.checked_difference && (
                                    <p id="checked_difference-error" className="mt-1 text-small text-danger-text">
                                        {combinedErrors.checked_difference}
                                    </p>
                                )}
                            </div>
                        )}
                        <div className="grid gap-5 lg:grid-cols-2">
                            <FormField
                                htmlFor="purchase_order_id"
                                label="Referensi Pembelian Vendor (Opsional)"
                            >
                                <Combobox
                                    id="purchase_order_id"
                                    aria-invalid={Boolean(combinedErrors.purchase_order_id)}
                                    aria-describedby={combinedErrors.purchase_order_id ? 'purchase_order_id-error' : undefined}
                                    value={data.purchase_order_id}
                                    onValueChange={selectOrder}
                                    placeholder="Pilih Pembelian Vendor"
                                    searchPlaceholder="Cari nomor Pembelian Vendor atau vendor..."
                                    options={[
                                        { value: '', label: 'Pembelian Langsung (Tanpa Pembelian Vendor)' },
                                        ...purchaseOrders.map((po) => ({
                                            value: String(po.id),
                                            label: `${po.order_number} — ${po.vendor_name ?? 'Vendor'}`,
                                            description: po.status_label,
                                        })),
                                    ]}
                                />
                                {combinedErrors.purchase_order_id && (
                                    <p id="purchase_order_id-error" className="mt-1 text-small text-danger-text">
                                        {combinedErrors.purchase_order_id}
                                    </p>
                                )}
                            </FormField>
                            {!simple && purchaseDateField}
                            <FormField
                                htmlFor="receipt_date"
                                label="Tanggal Penerimaan"
                                required
                            >
                                <DateInput
                                    id="receipt_date"
                                    aria-invalid={Boolean(combinedErrors.receipt_date)}
                                    required
                                    value={data.receipt_date}
                                    aria-describedby={combinedErrors.receipt_date ? 'receipt_date-error' : undefined}
                                    onChange={(iso) => {
                                        setData('receipt_date', iso);
                                        clearFieldError('receipt_date');
                                    }}
                                />
                                {combinedErrors.receipt_date && (
                                    <p id="receipt_date-error" className="mt-1 text-small text-danger-text">
                                        {combinedErrors.receipt_date}
                                    </p>
                                )}
                            </FormField>
                            <div className="lg:col-span-2">
                                <FormField
                                    htmlFor="notes"
                                    label="Catatan Umum / Surat Jalan / Alasan Kelebihan Pembelian Vendor (Opsional)"
                                >
                                    <TextareaInput
                                        id="notes"
                                        rows={2}
                                        value={data.notes}
                                        maxLength={1000}
                                        aria-invalid={Boolean(combinedErrors.notes)}
                                        aria-describedby={combinedErrors.notes ? 'notes-error' : undefined}
                                        onChange={(event) => {
                                            setData('notes', event.target.value);
                                            clearFieldError('notes');
                                        }}
                                    />
                                    {combinedErrors.notes && (
                                        <p id="notes-error" className="mt-1 text-small text-danger-text">
                                            {combinedErrors.notes}
                                        </p>
                                    )}
                                </FormField>
                            </div>
                        </div>
                    </div>
                </details>

                {/* Langkah 2: Periksa Baris Bahan */}
                <Card className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="font-display text-h3 text-ink">2. Periksa Baris Bahan</h2>
                            <p className="text-small text-muted">
                                Periksa barang, jumlah, satuan, dan harga beli sebelum dikirim ke Gudang.
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            type="button"
                            onClick={() => {
                                setSimple(false);
                                setData('items', [...data.items, blankRow()]);
                            }}
                        >
                            <Icon name="plus" className="h-4 w-4" /> Tambah Baris Bahan
                        </Button>
                    </div>
                    {shopping.length > 0 && !data.purchase_order_id && simple && (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span>Semua barang dianggap baik. Periksa jumlah sebelum menyimpan.</span>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setSimple(false);
                                    setClientErrors({});
                                }}
                            >
                                Ubah bahan atau catat kerusakan
                            </Button>
                        </div>
                    )}
                    {data.items.map((item, index) => {
                        const ingredient = activeIngredients.find(
                            (entry) => String(entry.id) === item.ingredient_id,
                        );
                        const prefix = `items.${index}` as const;
                        if (simple && ingredient && !data.purchase_order_id) {
                            const boughtErr = combinedErrors[`${prefix}.bought`];
                            const priceErr = combinedErrors[`${prefix}.unit_price`];
                            return (
                                <fieldset
                                    key={index}
                                    className="grid min-w-0 grid-cols-2 items-start gap-3 border-b border-line pb-3 md:grid-cols-[2fr_1fr_1.3fr_1fr_auto]"
                                >
                                    <legend className="sr-only">{ingredient.name}</legend>
                                    <div className="col-span-2 self-center font-semibold text-ink md:col-span-1">
                                        {ingredient.name}
                                        <p className="text-xs font-normal text-muted">
                                            Kebutuhan {needs.get(item.ingredient_id)} {item.unit}
                                        </p>
                                    </div>
                                    <FormField htmlFor={`${prefix}.bought`} label={`Dibeli (${item.unit})`} required>
                                        <TextInput
                                            id={`${prefix}.bought`}
                                            required
                                            type="number"
                                            min="0.001"
                                            step="0.001"
                                            value={item.bought ?? ''}
                                            aria-invalid={Boolean(boughtErr)}
                                            aria-describedby={boughtErr ? `${prefix}.bought-error` : undefined}
                                            onChange={(e) => {
                                                updateItem(index, { bought: e.target.value, good_quantity: e.target.value });
                                                clearFieldError(`${prefix}.good_quantity`);
                                            }}
                                        />
                                        {boughtErr && (
                                            <p id={`${prefix}.bought-error`} className="mt-1 text-small text-danger-text">
                                                {boughtErr}
                                            </p>
                                        )}
                                    </FormField>
                                    <FormField htmlFor={`${prefix}.unit_price`} label={`Harga beli (Rp/${item.unit})`} required>
                                        <RupiahInput
                                            id={`${prefix}.unit_price`}
                                            required
                                            placeholder="0"
                                            value={String(item.unit_price ?? '')}
                                            aria-invalid={Boolean(priceErr)}
                                            aria-describedby={priceErr ? `${prefix}.unit_price-error` : undefined}
                                            onValueChange={(nextRaw) => updateItem(index, { unit_price: nextRaw })}
                                            className="text-right tabular-nums"
                                        />
                                        {priceErr && (
                                            <p id={`${prefix}.unit_price-error`} className="mt-1 text-small text-danger-text">
                                                {priceErr}
                                            </p>
                                        )}
                                    </FormField>
                                    <span className="self-center text-right text-sm font-semibold tabular-nums">
                                        Rp {subtotal(item).toLocaleString('id-ID')}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="self-center"
                                        aria-label={`Hapus ${ingredient.name}`}
                                        onClick={() => {
                                            setData(
                                                'items',
                                                data.items.filter((_, i) => i !== index),
                                            );
                                            setClientErrors({});
                                        }}
                                    >
                                        Hapus
                                    </Button>
                                </fieldset>
                            );
                        }
                        const factor = convertUnitFactor(item.unit, ingredient?.unit ?? '');
                        const remainingInfo = activeFocusOrder?.remaining_by_ingredient[item.ingredient_id];
                        const hasMatchingRemaining = Boolean(
                            remainingInfo &&
                                item.unit.trim().toLowerCase() === remainingInfo.unit.trim().toLowerCase(),
                        );
                        const boughtRaw = String(item.bought ?? '').trim();
                        const goodRaw = String(item.good_quantity ?? '').trim();
                        const damagedRaw = String(item.damaged_quantity ?? '').trim();
                        const boughtNum = boughtRaw !== '' ? Number(boughtRaw) : Number.NaN;
                        const goodNum = goodRaw !== '' ? Number(goodRaw) : 0;
                        const damagedNum = damagedRaw !== '' ? Number(damagedRaw) : 0;
                        const shortDelta =
                            boughtRaw !== '' &&
                            Number.isFinite(boughtNum) &&
                            Number.isFinite(goodNum) &&
                            Number.isFinite(damagedNum) &&
                            (goodRaw !== '' || damagedRaw !== '')
                                ? Number((boughtNum - goodNum - damagedNum).toFixed(3))
                                : null;
                        const writtenRaw = String(item.written ?? '').trim();
                        const writtenNum = writtenRaw !== '' ? Number(writtenRaw) : Number.NaN;
                        const priceHintId = data.purchase_order_id && item.unit_price === '' ? `${prefix}.unit_price-hint` : '';
                        const priceErrId = combinedErrors[`${prefix}.unit_price`] ? `${prefix}.unit_price-error` : '';
                        const priceDescribedBy = [priceHintId, priceErrId].filter(Boolean).join(' ') || undefined;

                        return (
                            <fieldset
                                key={index}
                                className="min-w-0 rounded-input border border-line bg-slate-50/70 p-4"
                            >
                                <legend className="px-1 text-small font-semibold text-muted">
                                    Bahan {index + 1}
                                </legend>
                                {hasMatchingRemaining && remainingInfo && (
                                    <p className="mb-3 rounded-lg border border-info-border bg-info-bg/70 px-3 py-2 text-xs text-ink tabular-nums">
                                        {`Sisa kebutuhan pesanan: ${formatDecimal(remainingInfo.remaining, 3)} ${remainingInfo.unit} (Kebutuhan ${formatDecimal(remainingInfo.need, 3)} · Tercadangkan ${formatDecimal(remainingInfo.reserved, 3)}). Isi Jumlah dibeli, Jumlah Baik, dan harga beli aktual.`}
                                    </p>
                                )}
                                {!data.purchase_order_id && (
                                    <div className="mb-4 grid gap-3 text-sm sm:grid-cols-3">
                                        {item.original && <p className="sm:col-span-3">Teks nota · {item.original}</p>}
                                        <FormField htmlFor={`${prefix}.bought`} label="Jumlah dibeli" required>
                                            <TextInput
                                                id={`${prefix}.bought`}
                                                required
                                                type="number"
                                                step="0.001"
                                                min="0.001"
                                                value={item.bought ?? ''}
                                                aria-invalid={Boolean(combinedErrors[`${prefix}.bought`])}
                                                aria-describedby={combinedErrors[`${prefix}.bought`] ? `${prefix}.bought-error` : undefined}
                                                onChange={(e) => {
                                                    updateItem(index, { bought: e.target.value });
                                                    clearFieldError(`${prefix}.good_quantity`);
                                                }}
                                            />
                                            {combinedErrors[`${prefix}.bought`] && (
                                                <p id={`${prefix}.bought-error`} className="mt-1 text-small text-danger-text">
                                                    {combinedErrors[`${prefix}.bought`]}
                                                </p>
                                            )}
                                        </FormField>
                                        <FormField htmlFor={`${prefix}.written`} label="Subtotal tertulis (opsional)">
                                            <TextInput
                                                id={`${prefix}.written`}
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                value={item.written ?? ''}
                                                aria-invalid={Boolean(combinedErrors[`${prefix}.written`])}
                                                aria-describedby={combinedErrors[`${prefix}.written`] ? `${prefix}.written-error` : undefined}
                                                onChange={(e) => updateItem(index, { written: e.target.value })}
                                            />
                                            {combinedErrors[`${prefix}.written`] && (
                                                <p id={`${prefix}.written-error`} className="mt-1 text-small text-danger-text">
                                                    {combinedErrors[`${prefix}.written`]}
                                                </p>
                                            )}
                                        </FormField>
                                        <div className="text-xs text-ink tabular-nums">
                                            <p>
                                                {shortDelta === null
                                                    ? boughtRaw === ''
                                                        ? 'Selisih kurang: isi Jumlah dibeli & Jumlah Baik.'
                                                        : 'Selisih kurang: isi Jumlah Baik (boleh 0).'
                                                    : shortDelta < 0
                                                      ? `Melebihi Jumlah dibeli ${formatDecimal(Math.abs(shortDelta), 3)} ${item.unit}`
                                                      : `Kurang ${formatDecimal(shortDelta, 3)} ${item.unit}`}
                                            </p>
                                            <p>Hitung Rp {subtotal(item).toLocaleString('id-ID')}</p>
                                            {writtenRaw !== '' && Number.isFinite(writtenNum) && Math.abs(writtenNum - subtotal(item)) >= 0.005 && (
                                                <strong className="text-amber-800">Periksa selisih subtotal</strong>
                                            )}
                                        </div>
                                    </div>
                                )}
                                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-6">
                                    <div className="sm:col-span-2">
                                        <FormField
                                            htmlFor={`${prefix}.ingredient_id`}
                                            label="Bahan Baku"
                                            required
                                        >
                                            <Combobox
                                                id={`${prefix}.ingredient_id`}
                                                aria-required
                                                aria-invalid={Boolean(combinedErrors[`${prefix}.ingredient_id`])}
                                                aria-describedby={combinedErrors[`${prefix}.ingredient_id`] ? `${prefix}.ingredient_id-error` : undefined}
                                                value={item.ingredient_id}
                                                options={ingredientOptions}
                                                placeholder="-- Pilih Bahan Baku --"
                                                searchPlaceholder="Cari bahan baku..."
                                                onValueChange={(id) => {
                                                    const next = activeIngredients.find(
                                                        (entry) => String(entry.id) === id,
                                                    );
                                                    const activePo = purchaseOrders.find(
                                                        (order) => String(order.id) === data.purchase_order_id,
                                                    );
                                                    const poItem = activePo?.items.find(
                                                        (entry) => entry.ingredient_id === id,
                                                    );
                                                    updateItem(
                                                        index,
                                                        data.purchase_order_id
                                                            ? {
                                                                  ingredient_id: id,
                                                                  unit: poItem?.unit || next?.unit || '',
                                                                  unit_price: poItem?.unit_price ?? '',
                                                              }
                                                            : {
                                                                  ingredient_id: id,
                                                                  unit: next?.unit ?? '',
                                                                  unit_price: item.original ? item.unit_price : '',
                                                              },
                                                    );
                                                }}
                                            />
                                            {combinedErrors[`${prefix}.ingredient_id`] && (
                                                <p id={`${prefix}.ingredient_id-error`} className="mt-1 text-small text-danger-text">
                                                    {combinedErrors[`${prefix}.ingredient_id`]}
                                                </p>
                                            )}
                                        </FormField>
                                    </div>
                                    {(['good_quantity', 'damaged_quantity'] as const).map((field) => {
                                        const fieldKey = `${prefix}.${field}`;
                                        const fieldErr = combinedErrors[fieldKey];
                                        return (
                                            <FormField
                                                key={field}
                                                htmlFor={fieldKey}
                                                label={field === 'good_quantity' ? 'Jumlah Baik' : 'Jumlah Rusak'}
                                            >
                                                <TextInput
                                                    id={fieldKey}
                                                    type="number"
                                                    min="0"
                                                    step="0.001"
                                                    value={item[field]}
                                                    aria-invalid={Boolean(fieldErr)}
                                                    aria-describedby={fieldErr ? `${fieldKey}-error` : undefined}
                                                    onChange={(event) => {
                                                        updateItem(index, { [field]: event.target.value });
                                                        clearFieldError(`${prefix}.bought`);
                                                        clearFieldError(`${prefix}.good_quantity`);
                                                    }}
                                                />
                                                {fieldErr && (
                                                    <p id={`${fieldKey}-error`} className="mt-1 text-small text-danger-text">
                                                        {fieldErr}
                                                    </p>
                                                )}
                                            </FormField>
                                        );
                                    })}
                                    <FormField
                                        htmlFor={`${prefix}.damaged_condition`}
                                        label="Jenis Kendala"
                                    >
                                        <select
                                            id={`${prefix}.damaged_condition`}
                                            className={FORM_INPUT_CLASS}
                                            value={item.damaged_condition}
                                            aria-invalid={Boolean(combinedErrors[`${prefix}.damaged_condition`])}
                                            aria-describedby={combinedErrors[`${prefix}.damaged_condition`] ? `${prefix}.damaged_condition-error` : undefined}
                                            onChange={(event) =>
                                                updateItem(index, { damaged_condition: event.target.value })
                                            }
                                        >
                                            {conditions.map((condition) => (
                                                <option key={condition.value} value={condition.value}>
                                                    {condition.label}
                                                </option>
                                            ))}
                                        </select>
                                        {combinedErrors[`${prefix}.damaged_condition`] && (
                                            <p id={`${prefix}.damaged_condition-error`} className="mt-1 text-small text-danger-text">
                                                {combinedErrors[`${prefix}.damaged_condition`]}
                                            </p>
                                        )}
                                    </FormField>
                                    <FormField
                                        htmlFor={`${prefix}.unit`}
                                        label="Satuan"
                                    >
                                        <TextInput
                                            id={`${prefix}.unit`}
                                            value={item.unit}
                                            placeholder="kg / L / pcs"
                                            maxLength={50}
                                            aria-invalid={Boolean(combinedErrors[`${prefix}.unit`])}
                                            aria-describedby={combinedErrors[`${prefix}.unit`] ? `${prefix}.unit-error` : undefined}
                                            onChange={(event) => {
                                                const nextUnit = event.target.value;
                                                const unitChanged =
                                                    nextUnit.trim().toLowerCase() !== item.unit.trim().toLowerCase();
                                                updateItem(
                                                    index,
                                                    unitChanged
                                                        ? { unit: nextUnit, unit_price: '' }
                                                        : { unit: nextUnit },
                                                );
                                            }}
                                        />
                                        {combinedErrors[`${prefix}.unit`] && (
                                            <p id={`${prefix}.unit-error`} className="mt-1 text-small text-danger-text">
                                                {combinedErrors[`${prefix}.unit`]}
                                            </p>
                                        )}
                                        {factor !== 1 && (
                                            <p className="mt-1 text-xs text-warning-text">
                                                1 {item.unit} ={' '}
                                                {factor.toLocaleString('id-ID', { maximumFractionDigits: 6 })}{' '}
                                                {ingredient?.unit}. Jumlah tidak dikonversi otomatis.
                                            </p>
                                        )}
                                    </FormField>
                                    <div className="xl:col-span-2">
                                        <FormField
                                            htmlFor={`${prefix}.unit_price`}
                                            label={data.purchase_order_id ? 'Harga satuan PO (opsional)' : 'Harga beli aktual (Rp)'}
                                            required={!data.purchase_order_id}
                                        >
                                            <RupiahInput
                                                id={`${prefix}.unit_price`}
                                                allowDecimal
                                                required={!data.purchase_order_id}
                                                placeholder="Contoh: 35.000"
                                                value={String(item.unit_price ?? '')}
                                                aria-invalid={Boolean(combinedErrors[`${prefix}.unit_price`])}
                                                aria-describedby={priceDescribedBy}
                                                onValueChange={(nextRaw) =>
                                                    updateItem(index, { unit_price: nextRaw })
                                                }
                                                className="text-right tabular-nums"
                                            />
                                            {data.purchase_order_id && item.unit_price === '' && (
                                                <p id={`${prefix}.unit_price-hint`} className="mt-1 text-xs text-muted">
                                                    Kosongkan untuk memakai konversi otomatis harga PO sesuai satuan ini.
                                                </p>
                                            )}
                                            {combinedErrors[`${prefix}.unit_price`] && (
                                                <p id={`${prefix}.unit_price-error`} className="mt-1 text-small text-danger-text">
                                                    {combinedErrors[`${prefix}.unit_price`]}
                                                </p>
                                            )}
                                        </FormField>
                                    </div>
                                    <div className="xl:col-span-3">
                                        <FormField
                                            htmlFor={`${prefix}.notes`}
                                            label="Catatan Baris (Opsional)"
                                        >
                                            <TextInput
                                                id={`${prefix}.notes`}
                                                value={item.notes}
                                                maxLength={500}
                                                aria-invalid={Boolean(combinedErrors[`${prefix}.notes`])}
                                                aria-describedby={combinedErrors[`${prefix}.notes`] ? `${prefix}.notes-error` : undefined}
                                                onChange={(event) =>
                                                    updateItem(index, { notes: event.target.value })
                                                }
                                            />
                                            {combinedErrors[`${prefix}.notes`] && (
                                                <p id={`${prefix}.notes-error`} className="mt-1 text-small text-danger-text">
                                                    {combinedErrors[`${prefix}.notes`]}
                                                </p>
                                            )}
                                        </FormField>
                                    </div>
                                    {data.items.length > 1 && (
                                        <Button
                                            variant="danger"
                                            className="self-end justify-self-end"
                                            aria-label={`Hapus bahan ${index + 1}`}
                                            onClick={() => {
                                                setData(
                                                    'items',
                                                    data.items.filter((_, i) => i !== index),
                                                );
                                                setClientErrors({});
                                            }}
                                        >
                                            <Icon name="trash" className="h-4 w-4" /> Hapus
                                        </Button>
                                    )}
                                </div>
                            </fieldset>
                        );
                    })}
                    <div className="flex flex-wrap items-center justify-end gap-3 border-t border-line pt-4">
                        {!data.purchase_order_id && (
                            <strong className="mr-auto tabular-nums">
                                Total belanja Rp {calculated.toLocaleString('id-ID')}
                            </strong>
                        )}
                        {!embedded && (
                            <Button variant="outline" routeName={cancelRouteName} href={cancelHref}>
                                Batal
                            </Button>
                        )}
                        <Button
                            type="submit"
                            variant={receipt ? 'primary' : 'outline'}
                            disabled={!!suggestion || !data.items.length}
                            loading={processing || reading}
                            onClick={() => {
                                confirmImmediatelyRef.current = false;
                            }}
                        >
                            {receipt ? 'Simpan Perubahan Draf' : 'Simpan sebagai Draf'}
                        </Button>
                        {!receipt && (
                            <Button
                                type="submit"
                                variant="primary"
                                disabled={!!suggestion || !data.items.length}
                                loading={processing || reading}
                                onClick={() => {
                                    confirmImmediatelyRef.current = true;
                                }}
                            >
                                <Icon name="check" className="h-4 w-4" />
                                <span>Simpan &amp; Konfirmasi (Masuk Stok)</span>
                            </Button>
                        )}
                    </div>
                </Card>
            </form>
        </>
    );

    if (embedded) {
        return <div className="space-y-5">{formBody}</div>;
    }

    return (
        <ErpLayout title={title}>
            <nav
                aria-label="Navigasi lokasi"
                className="mb-2 flex flex-wrap items-center gap-2 text-small text-muted"
            >
                <span>{owner ? 'Operasional' : 'Persediaan'}</span>
                <Icon name="chevron-right" className="h-3 w-3" />
                {owner ? (
                    <AppLink
                        routeName="material-receipts.index"
                        href={route('material-receipts.index')}
                        className="hover:text-primary"
                    >
                        Pembelian &amp; Penerimaan
                    </AppLink>
                ) : (
                    <span>Belanja &amp; Packing</span>
                )}
                {receipt && (
                    <>
                        <Icon name="chevron-right" className="h-3 w-3" />
                        <AppLink
                            routeName="material-receipts.show"
                            href={route('material-receipts.show', receipt.id)}
                            className="hover:text-primary"
                        >
                            {receipt.receipt_number}
                        </AppLink>
                    </>
                )}
                <Icon name="chevron-right" className="h-3 w-3" />
                <span className="font-medium text-ink">
                    {receipt ? 'Ubah Draf' : 'Catat Pembelian'}
                </span>
            </nav>
            <PageHeader
                title={title}
                subtitle={
                    receipt
                        ? 'Perbarui rincian pembelian selama draf masih menunggu konfirmasi Gudang.'
                        : shopping.length
                          ? 'Jumlah mengikuti sisa kebutuhan PO terpilih. Sesuaikan dengan belanja sebenarnya, lalu isi harga atau foto nota.'
                          : '1. Foto/unggah nota atau isi manual · 2. Periksa baris bahan · 3. Kirim ke Gudang.'
                }
            />
            {!receipt && <ProcurementTabs current="material-receipts.create" />}
            {formBody}
        </ErpLayout>
    );
}
