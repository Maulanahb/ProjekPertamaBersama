import { router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type MutableRefObject } from 'react';
import { DateInput, parseDate, RequiredFieldsLegend } from '@/Components/Forms/FormInputs';
import OrderRevision from '@/Components/Forms/OrderRevision';
import AppLink from '@/Components/Navigation/AppLink';
import NotaInvoiceTabs from '@/Components/Navigation/NotaInvoiceTabs';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatSourceType, getSupplyOrderStatus } from '@/lib/statuses';
import { formatCompactDate, formatCompactDateTime, formatDecimal, formatPeriodMonth, formatRupiah } from '@/lib/units';
import { useFormDraft, useUnsavedChanges } from '@/lib/useFormDraft';
import type { SupplyOrderItemDetail } from '@/types/ptmas';

interface CorrectionEntry {
    id: number;
    reason: string;
    actor_id: number;
    actor_name?: string | null;
    created_at: string;
    changes: string;
}

interface Props {
    corrections: CorrectionEntry[];
    backUrl?: string;
    backLabel?: string;
    originQuery?: Record<string, string | number>;
    shoppingListUrl?: string;
    revision?: {
        history?: { status: string }[];
    } | null;
    order: {
        id: number;
        customer_id?: number;
        version: number;
        order_number: string;
        nota_category?: string | null;
        nota_number: string | null;
        has_draft_nota?: boolean;
        sibling_orders?: {
            id: number;
            order_number: string;
            nota_number: string | null;
            nota_category: string | null;
            status: string;
        }[];
        customer_name: string;
        customer_phone?: string | null;
        customer_city?: string | null;
        customer_address?: string | null;
        external_po_number: string | null;
        source_type: string;
        document_order_date?: string | null;
        input_date?: string | null;
        order_date: string;
        delivery_date: string;
        today: string;
        realization_date: string | null;
        cancellation_reason: string | null;
        status: string;
        notes: string | null;
        monthly_invoice_id?: number | null;
        invoice_number?: string | null;
        nota_pdf_url: string | null;
        total_sell_amount?: number;
        total_cost_amount?: number | null;
        margin_amount?: number | null;
        is_cost_complete?: boolean;
        items: SupplyOrderItemDetail[];
    };
    canViewFinancials: boolean;
    canViewMargin?: boolean;
    fallbackLabel: string | null;
    canConfirm: boolean;
    canFulfill: boolean;
}

function parseOptionalQty(raw: string | undefined): number | null {
    const trimmed = (raw ?? '').trim();
    if (trimmed === '') {
        return null;
    }
    const parsed = Number(trimmed);
    return Number.isFinite(parsed) ? parsed : Number.NaN;
}

function hasMoreThanTwoDecimals(raw: string): boolean {
    const trimmed = raw.trim();
    const match = trimmed.match(/^\d+(?:\.(\d+))?$/);
    if (!match) {
        return false;
    }
    const fraction = (match[1] ?? '').replace(/0+$/, '');
    return fraction.length > 2;
}

function initialQtyString(item: SupplyOrderItemDetail, orderStatus: string): string {
    if (item.delivered_quantity !== null && item.delivered_quantity !== undefined) {
        return String(item.delivered_quantity);
    }
    // Koreksi lama: pesanan delivered yang belum memiliki delivered_quantity memakai jumlah PO tersimpan
    if (orderStatus === 'delivered') {
        return String(item.quantity);
    }
    // Baris baru/belum diperiksa: sengaja kosong tanpa autoisi PO
    return '';
}

function savedQtyForItem(item: SupplyOrderItemDetail, orderStatus: string): number | null {
    if (item.delivered_quantity !== null && item.delivered_quantity !== undefined) {
        return Number(item.delivered_quantity);
    }
    if (orderStatus === 'delivered') {
        return Number(item.quantity);
    }
    return null;
}

function validateWeightValue(
    rawValue: string,
    inputEl: HTMLInputElement | null,
    mode: 'draft' | 'final',
    itemName: string,
): string | null {
    if (inputEl?.validity?.badInput) {
        return `Jumlah timbang ${itemName} harus berupa angka desimal tidak negatif tanpa notasi ilmiah.`;
    }
    const raw = rawValue.trim();
    if (raw === '') {
        if (mode === 'final') {
            return `Jumlah timbang ${itemName} wajib diisi sebelum finalisasi (isi 0 jika tidak dikirim).`;
        }
        return null;
    }
    if (raw.startsWith('-')) {
        return `Jumlah timbang ${itemName} tidak boleh negatif.`;
    }
    const match = /^(\d+)(?:\.(\d+))?$/.exec(raw);
    if (!match) {
        return `Jumlah timbang ${itemName} harus berupa angka desimal tidak negatif tanpa notasi ilmiah.`;
    }
    const maxDecimals = mode === 'final' ? 2 : 3;
    const fraction = (match[2] ?? '').replace(/0+$/, '');
    if (fraction.length > maxDecimals) {
        return mode === 'final'
            ? `Jumlah kirim final ${itemName} maksimal 2 angka desimal (contoh: 1,25).`
            : `Draft timbang ${itemName} maksimal 3 angka desimal (contoh: 1,255).`;
    }
    return null;
}

export default function SupplyOrderShow(props: Props) {
    const restoreDraftFocusRef = useRef(false);
    return (
        <SupplyOrderDetail
            key={`${props.order.id}:${props.order.version}`}
            restoreDraftFocusRef={restoreDraftFocusRef}
            {...props}
        />
    );
}

function SupplyOrderDetail({
    order,
    corrections,
    revision,
    backUrl = '/supply-orders',
    backLabel = 'Kembali',
    originQuery = {},
    shoppingListUrl = '/shopping-list',
    canViewFinancials,
    canViewMargin = false,
    canConfirm,
    canFulfill,
    fallbackLabel,
    restoreDraftFocusRef,
}: Props & { restoreDraftFocusRef: MutableRefObject<boolean> }) {
    const { auth } = usePage().props;
    const canAccessWarehouse = Boolean(auth.permissions?.['warehouse.access']);
    const showMargin = Boolean(canViewMargin);
    const meta = getSupplyOrderStatus(order.status);
    const isCorrection = order.status === 'delivered';
    const isDraftNota = Boolean(
        order.has_draft_nota ??
            (Boolean(order.nota_number) && (order.status === 'confirmed' || order.status === 'preparing')),
    );
    const hasPendingRevision = Boolean(revision?.history?.some((entry) => entry.status === 'pending'));

    const siblingQueryString = (() => {
        const params = new URLSearchParams();
        for (const [k, v] of Object.entries(originQuery)) {
            if (v !== '' && v !== null && v !== undefined) {
                params.set(k, String(v));
            }
        }
        const qs = params.toString();
        return qs ? `?${qs}` : '';
    })();

    const realizationPeriod = (order.realization_date || order.delivery_date || '').slice(0, 7);
    const hasValidRealizationPeriod = /^\d{4}-(0[1-9]|1[0-2])$/.test(realizationPeriod);
    const invoiceNextHref = order.monthly_invoice_id
        ? `/monthly-invoices/${order.monthly_invoice_id}?from=supply-order&order_id=${order.id}`
        : (() => {
              const params = new URLSearchParams();
              if (hasValidRealizationPeriod) {
                  params.set('billing_period', realizationPeriod);
              }
              if (order.customer_id) {
                  params.set('customer_id', String(order.customer_id));
              }
              const qs = params.toString();
              return qs ? `/monthly-invoices?${qs}` : '/monthly-invoices';
          })();
    const invoiceNextLabel = order.monthly_invoice_id
        ? `Buka Invoice ${order.invoice_number || ''}`.trim()
        : hasValidRealizationPeriod
          ? `Lanjut ke Invoice (${formatPeriodMonth(realizationPeriod)})`
          : 'Lanjut ke Invoice';

    const backRouteName = backUrl.includes('/shopping-list')
        ? 'shopping-list.index'
        : backUrl.includes('/gudang/dashboard')
          ? 'gudang.dashboard'
          : backUrl.includes('/order-intakes/')
            ? 'order-intakes.review'
            : backUrl.includes('/order-intakes')
              ? 'order-intakes.index'
              : backUrl.includes('/material-receipts/')
                ? 'material-receipts.show'
                : backUrl.includes('/monthly-invoices/')
                  ? 'monthly-invoices.show'
                  : backUrl.includes('/monthly-invoices')
                    ? 'monthly-invoices.index'
                    : 'supply-orders.index';

    const pageTitle = `${order.status === 'delivered' ? (canViewFinancials ? 'Nota Final' : 'Surat Jalan') : 'Timbang Pesanan'} ${order.order_number} · ${order.customer_name}`;

    const [qtyMap, setQtyMap] = useState<Record<number, string>>(() => {
        const init: Record<number, string> = {};
        for (const item of order.items) {
            init[item.id] = initialQtyString(item, order.status);
        }
        return init;
    });
    const [saving, setSaving] = useState(false);
    const submittingRef = useRef(false);
    const [reviewOpen, setReviewOpen] = useState(false);
    const reviewButton = useRef<HTMLButtonElement>(null);
    const saveDraftButton = useRef<HTMLButtonElement>(null);
    const shareButtonRef = useRef<HTMLButtonElement>(null);
    const reasonInput = useRef<HTMLInputElement>(null);
    const confirmCheckboxRef = useRef<HTMLInputElement>(null);
    const cancelReasonRef = useRef<HTMLInputElement>(null);
    const [weightError, setWeightError] = useState('');
    const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
    const [confirmChecked, setConfirmChecked] = useState(false);
    const [confirmError, setConfirmError] = useState('');
    const [cancelReason, setCancelReason] = useState('');
    const [cancelError, setCancelError] = useState('');
    const [reason, setReason] = useState('');
    const [realization, setRealization] = useState(order.realization_date ?? order.today);
    const [shareOpen, setShareOpen] = useState(false);
    const [sharingWa, setSharingWa] = useState(false);
    const [copiedWa, setCopiedWa] = useState(false);
    const [shareNotice, setShareNotice] = useState('');
    const postActionTriggeredRef = useRef(false);

    useEffect(() => {
        if (!saving && restoreDraftFocusRef.current) {
            restoreDraftFocusRef.current = false;
            window.requestAnimationFrame(() => {
                saveDraftButton.current?.focus();
            });
        }
    }, [saving, restoreDraftFocusRef]);

    const clearWeightFieldError = (key: string) => {
        setFieldErrors((prev) => {
            if (!(key in prev)) return prev;
            const next = { ...prev };
            delete next[key];
            if (Object.keys(next).length === 0) {
                setWeightError('');
            }
            return next;
        });
    };

    const focusFirstField = (keys: string[]) => {
        const first = keys[0];
        if (!first) return;
        window.requestAnimationFrame(() => {
            const target = document.getElementById(first);
            if (target) {
                target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                target.focus();
            }
        });
    };

    useEffect(() => {
        if (postActionTriggeredRef.current || typeof window === 'undefined' || order.status !== 'delivered') {
            return;
        }
        const params = new URLSearchParams(window.location.search);
        if (params.get('from_packing') !== '1') {
            return;
        }
        const postAction = params.get('post_action');
        if (postAction === 'whatsapp') {
            postActionTriggeredRef.current = true;
            setShareOpen(true);
        } else if (postAction === 'print' && order.nota_pdf_url) {
            postActionTriggeredRef.current = true;
            window.open(order.nota_pdf_url, '_blank', 'noopener,noreferrer');
        }
    }, [order.status, order.nota_pdf_url]);

    const resolveEffectiveQty = (item: SupplyOrderItemDetail): number | null => {
        if (!canFulfill) {
            if (item.delivered_quantity !== null && item.delivered_quantity !== undefined) {
                return Number(item.delivered_quantity);
            }
            return order.status === 'delivered' ? Number(item.quantity) : null;
        }
        return parseOptionalQty(qtyMap[item.id]);
    };

    const isRowEdited = (item: SupplyOrderItemDetail): boolean => {
        if (!canFulfill) {
            return false;
        }
        const current = parseOptionalQty(qtyMap[item.id]);
        const saved = savedQtyForItem(item, order.status);
        if (current === null && saved === null) {
            return false;
        }
        if (current === null || saved === null) {
            return true;
        }
        if (!Number.isFinite(current)) {
            return true;
        }
        return Math.abs(current - saved) > 1e-9;
    };

    const uncheckedCount = order.items.filter((item) => (qtyMap[item.id] ?? '').trim() === '').length;
    const savedDraftCount = order.items.filter((item) => item.delivered_quantity !== null && item.delivered_quantity !== undefined).length;
    const allQuantitiesPresentAndValid = order.items.every((item) => {
        const q = resolveEffectiveQty(item);
        return q !== null && Number.isFinite(q) && q >= 0;
    });

    const edited = canFulfill && order.items.some((item) => isRowEdited(item));
    const isDirty =
        canFulfill &&
        (edited ||
            reason.trim() !== '' ||
            (!isCorrection && realization !== (order.realization_date ?? order.today)));

    const fulfillDraftData = useMemo(
        () => ({
            qtyMap,
            reason,
            realization,
        }),
        [qtyMap, reason, realization],
    );

    const { clearDraft: clearFulfillDraft, notice: fulfillDraftNotice } = useFormDraft<
        typeof fulfillDraftData
    >({
        key: `supply-order:fulfill:${order.id}`,
        data: fulfillDraftData,
        dirty: isDirty,
        enabled: canFulfill,
        version: order.version,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            if (saved.qtyMap && typeof saved.qtyMap === 'object') {
                const validItemIds = new Set(order.items.map((item) => item.id));
                setQtyMap((prev) => {
                    const next = { ...prev };
                    for (const [idKey, value] of Object.entries(saved.qtyMap)) {
                        const numericId = Number(idKey);
                        if (validItemIds.has(numericId) && typeof value === 'string') {
                            next[numericId] = value;
                        }
                    }
                    return next;
                });
            }
            if (typeof saved.reason === 'string') {
                setReason(saved.reason);
            }
            if (!isCorrection && typeof saved.realization === 'string' && saved.realization !== '') {
                setRealization(saved.realization);
            }
        },
        onDiscard: () => {
            const init: Record<number, string> = {};
            for (const item of order.items) {
                init[item.id] = initialQtyString(item, order.status);
            }
            setQtyMap(init);
            setReason('');
            setRealization(order.realization_date ?? order.today);
            setWeightError('');
            setFieldErrors({});
        },
    });

    useUnsavedChanges(cancelReason.trim() !== '');

    const amountLabel = isCorrection ? (edited ? 'Pratinjau koreksi' : 'Tagihan final') : 'Estimasi timbang';
    const orderedSubtotal = (item: SupplyOrderItemDetail) =>
        Math.round(item.quantity * (item.unit_sell_price ?? 0) * 100) / 100;
    const orderedTotal = order.items.reduce((sum, item) => sum + orderedSubtotal(item), 0);

    const liveTotalSell = allQuantitiesPresentAndValid
        ? order.items.reduce((sum, item) => {
              const q = resolveEffectiveQty(item) ?? 0;
              return sum + Math.round(q * (item.unit_sell_price ?? 0) * 100) / 100;
          }, 0)
        : null;

    const liveHasCompleteCost =
        allQuantitiesPresentAndValid &&
        order.is_cost_complete !== false &&
        order.items.every((item) => {
            const q = resolveEffectiveQty(item) ?? 0;
            return q === 0 || (item.is_cost_complete !== false && item.unit_cost_price != null);
        });

    const liveTotalCost =
        allQuantitiesPresentAndValid && liveHasCompleteCost
            ? order.items.reduce((sum, item) => {
                  const q = resolveEffectiveQty(item) ?? 0;
                  return sum + Math.round(q * (item.unit_cost_price ?? 0) * 100) / 100;
              }, 0)
            : null;

    const liveMargin =
        liveTotalSell !== null && liveTotalCost !== null
            ? Math.round((liveTotalSell - liveTotalCost) * 100) / 100
            : null;

    const previewAmounts = canFulfill && (!isCorrection || edited);
    const totalCost = previewAmounts ? liveTotalCost : order.total_cost_amount;
    const margin = previewAmounts ? liveMargin : order.margin_amount;

    const pdfButtonLabel = canViewFinancials
        ? order.status === 'delivered'
            ? 'Cetak Nota Final'
            : 'Lihat Draf Nota'
        : 'Surat Jalan';

    const shareButtonLabel = canViewFinancials ? 'Bagikan Nota Final' : 'Bagikan Surat Jalan';

    const notaDownloadUrl = order.nota_pdf_url
        ? `${order.nota_pdf_url}${order.nota_pdf_url.includes('?') ? '&' : '?'}download=1`
        : null;

    const buildWhatsAppMessage = (): string => {
        const docTitle = canViewFinancials ? 'Nota Pengiriman Final' : 'Surat Jalan Pengiriman';
        const headerLines = [
            `${docTitle} — PT MAS Supply`,
            `No. Nota: ${order.nota_number || order.order_number}`,
            `Rumah Sakit: ${order.customer_name}`,
            ...(order.nota_category ? [`Peruntukan: ${order.nota_category}`] : []),
            `No. PO RS: ${order.external_po_number || '-'}`,
            `Tanggal Realisasi: ${formatCompactDate(order.realization_date || order.delivery_date)}`,
            '',
            'Rincian Barang Terkirim (Versi Tersimpan):',
            ...order.items.map((item) => {
                const delivered = item.delivered_quantity ?? item.quantity;
                return `- ${item.ingredient_name || item.raw_item_name}: ${formatDecimal(delivered, 3)} ${item.unit}`;
            }),
        ];

        if (canViewFinancials && order.total_sell_amount !== undefined) {
            headerLines.push('', `Total Nota Final: ${formatRupiah(order.total_sell_amount)}`);
        }

        headerLines.push('', `Dokumen ${canViewFinancials ? 'Nota Final PDF' : 'Surat Jalan PDF'} terlampir.`);

        return headerLines.join('\n');
    };

    const resolveWhatsAppUrl = (message: string): string => {
        const rawDigits = (order.customer_phone ?? '').replace(/\D+/g, '');
        let waPhone = '';
        if (rawDigits.startsWith('08') && rawDigits.length >= 10 && rawDigits.length <= 15) {
            waPhone = `62${rawDigits.slice(1)}`;
        } else if (rawDigits.startsWith('628') && rawDigits.length >= 11 && rawDigits.length <= 15) {
            waPhone = rawDigits;
        }
        const encoded = encodeURIComponent(message);
        return waPhone ? `https://wa.me/${waPhone}?text=${encoded}` : `https://wa.me/?text=${encoded}`;
    };

    const triggerPdfDownload = () => {
        if (!notaDownloadUrl) return;
        const link = document.createElement('a');
        link.href = notaDownloadUrl;
        link.download = `${order.nota_number || order.order_number}.pdf`;
        document.body.appendChild(link);
        link.click();
        link.remove();
    };

    const handleShareWhatsApp = async () => {
        const message = buildWhatsAppMessage();
        const filename = `${order.nota_number || order.order_number}.pdf`;
        setShareNotice('');

        if (
            notaDownloadUrl &&
            typeof navigator !== 'undefined' &&
            typeof navigator.share === 'function' &&
            typeof navigator.canShare === 'function'
        ) {
            setSharingWa(true);
            try {
                const response = await fetch(notaDownloadUrl, { credentials: 'same-origin' });
                if (response.ok) {
                    const blob = await response.blob();
                    const pdfFile = new File([blob], filename, { type: 'application/pdf' });
                    if (navigator.canShare({ files: [pdfFile] })) {
                        await navigator.share({
                            title: `${canViewFinancials ? 'Nota Final' : 'Surat Jalan'} ${order.nota_number || order.order_number}`,
                            text: message,
                            files: [pdfFile],
                        });
                        setShareNotice('Berkas PDF tersimpan siap dibagikan lewat menu berbagi perangkat.');
                        return;
                    }
                }
            } catch (err) {
                if (err instanceof DOMException && err.name === 'AbortError') {
                    return;
                }
            } finally {
                setSharingWa(false);
            }
        }

        triggerPdfDownload();
        window.open(resolveWhatsAppUrl(message), '_blank', 'noopener,noreferrer');
        setShareNotice('PDF versi tersimpan mulai diunduh dan WhatsApp dibuka. Lampirkan file PDF tersebut ke chat tujuan.');
    };

    const handleCopyWhatsAppText = async () => {
        try {
            await navigator.clipboard.writeText(buildWhatsAppMessage());
            setCopiedWa(true);
            window.setTimeout(() => setCopiedWa(false), 2000);
        } catch {
            setShareNotice('Gagal menyalin otomatis. Gunakan tombol Bagikan ke WhatsApp.');
        }
    };

    const handleConfirm = () => {
        if (submittingRef.current || saving) return;
        submittingRef.current = true;
        setSaving(true);
        router.post(
            `/supply-orders/${order.id}/confirm`,
            {},
            {
                onFinish: () => {
                    submittingRef.current = false;
                    setSaving(false);
                },
            },
        );
    };

    const handleFillEmptyMatchesPo = () => {
        setWeightError('');
        setFieldErrors((prev) => {
            const next = { ...prev };
            for (const item of order.items) {
                if ((qtyMap[item.id] ?? '').trim() === '') {
                    delete next[`weight-${item.id}`];
                }
            }
            return next;
        });
        setQtyMap((prev) => {
            const next = { ...prev };
            for (const item of order.items) {
                if ((next[item.id] ?? '').trim() === '') {
                    next[item.id] = String(item.quantity);
                }
            }
            return next;
        });
    };

    const handleSetSingleItemPo = (item: SupplyOrderItemDetail) => {
        setWeightError('');
        clearWeightFieldError(`weight-${item.id}`);
        setQtyMap((prev) => ({ ...prev, [item.id]: String(item.quantity) }));
    };

    const handleFulfill = (nextStatus: 'preparing' | 'delivered', fromSaveDraft = false) => {
        if (submittingRef.current || saving) return;
        if (nextStatus === 'delivered' && !allQuantitiesPresentAndValid) return;

        submittingRef.current = true;
        restoreDraftFocusRef.current = fromSaveDraft;
        setReviewOpen(false);
        setWeightError('');
        setFieldErrors({});
        setSaving(true);

        router.post(
            `/supply-orders/${order.id}/fulfill`,
            {
                status: nextStatus,
                reason: reason.trim(),
                version: order.version,
                weight_confirmed: nextStatus === 'delivered',
                realization_date: nextStatus === 'delivered' && !order.realization_date ? realization : null,
                items: order.items.map((it) => {
                    const raw = (qtyMap[it.id] ?? '').trim();
                    return {
                        id: it.id,
                        delivered_quantity: raw === '' ? null : raw,
                    };
                }),
            },
            {
                preserveScroll: true,
                onError: (errors) => {
                    restoreDraftFocusRef.current = false;
                    const mapped: Record<string, string> = {};
                    const focusOrder: string[] = [];
                    for (const [key, value] of Object.entries(errors)) {
                        const msg = Array.isArray(value) ? value.join(' ') : String(value ?? '');
                        if (!msg) continue;
                        if (key === 'reason') {
                            mapped.correction_reason = msg;
                            focusOrder.push('correction_reason');
                        } else if (key === 'realization_date') {
                            mapped.realization_date = msg;
                            focusOrder.push('realization_date');
                        } else {
                            const itemMatch = /^items\.(\d+)\.delivered_quantity$/.exec(key);
                            if (itemMatch) {
                                const targetItem = order.items[Number(itemMatch[1])];
                                if (targetItem) {
                                    const domId = `weight-${targetItem.id}`;
                                    mapped[domId] = msg;
                                    focusOrder.push(domId);
                                }
                            }
                        }
                    }
                    setFieldErrors(mapped);
                    setWeightError(Object.values(errors).flat().join(' '));
                    focusFirstField(focusOrder);
                },
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string } }).flash;
                    if (!flash?.error) {
                        clearFulfillDraft();
                        if (nextStatus === 'delivered') {
                            setReason('');
                            setShareNotice('');
                            setShareOpen(true);
                        }
                    }
                },
                onFinish: () => {
                    submittingRef.current = false;
                    setSaving(false);
                },
            },
        );
    };

    const handleSaveDraftClick = (formEl: HTMLFormElement | null) => {
        if (!formEl || submittingRef.current || saving) return;
        setWeightError('');
        const nextErrors: Record<string, string> = {};
        const invalidIds: string[] = [];
        let hasFilledValue = false;

        for (const item of order.items) {
            const domId = `weight-${item.id}`;
            const input = formEl.querySelector<HTMLInputElement>(`#${domId}`);
            const raw = qtyMap[item.id] ?? '';
            const itemName = item.ingredient_name || item.raw_item_name;
            if (raw.trim() !== '' || input?.validity?.badInput) {
                hasFilledValue = true;
            }
            const err = validateWeightValue(raw, input, 'draft', itemName);
            if (err) {
                nextErrors[domId] = err;
                invalidIds.push(domId);
            }
        }

        if (invalidIds.length > 0) {
            setFieldErrors(nextErrors);
            setWeightError(invalidIds.map((id) => nextErrors[id]).join(' '));
            focusFirstField(invalidIds);
            return;
        }

        if (!hasFilledValue && savedDraftCount === 0) {
            const msg =
                'Isi minimal satu jumlah timbang (termasuk 0 jika tidak dikirim) atau klik Sesuai PO sebelum menyimpan draf.';
            const firstItem = order.items[0];
            if (firstItem) {
                const firstId = `weight-${firstItem.id}`;
                setFieldErrors({ [firstId]: msg });
                setWeightError(msg);
                focusFirstField([firstId]);
            } else {
                setWeightError(msg);
            }
            return;
        }

        handleFulfill('preparing', true);
    };

    const guardDirtyNavigation = (event: { preventDefault: () => void }, message: string) => {
        if (isDirty && !window.confirm(message)) {
            event.preventDefault();
        }
    };

    return (
        <ErpLayout title={pageTitle}>
            {(order.nota_category || (order.sibling_orders && order.sibling_orders.length > 0)) && (
                <div className="mb-3 flex flex-wrap items-center gap-2 rounded-xl border border-line bg-white px-4 py-2.5 text-xs">
                    {order.nota_category && (
                        <span className="font-semibold text-ink">{`Peruntukan: ${order.nota_category}`}</span>
                    )}
                    {order.sibling_orders && order.sibling_orders.length > 0 && (
                        <>
                            <span className="text-muted">Nota lain dari PO yang sama:</span>
                            {order.sibling_orders.map((sibling) => (
                                <AppLink
                                    key={sibling.id}
                                    href={`/supply-orders/${sibling.id}${siblingQueryString}`}
                                    routeName="supply-orders.show"
                                    className="inline-flex items-center gap-1 rounded-full border border-primary bg-blue-50 px-2.5 py-0.5 font-mono text-[11px] font-semibold text-blue-800 hover:bg-blue-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                >
                                    {`${sibling.nota_number || sibling.order_number}${sibling.nota_category ? ` (${sibling.nota_category})` : ''}`}
                                </AppLink>
                            ))}
                        </>
                    )}
                </div>
            )}

            <PageHeader
                eyebrow={`Pesanan ${order.order_number} · v${order.version} · Sumber: ${formatSourceType(order.source_type)}`}
                title={`${order.customer_name}${order.customer_city ? ` (${order.customer_city})` : ''}`}
                subtitle={`Jadwal Kirim: ${formatCompactDate(order.delivery_date)} · No. PO RS: ${order.external_po_number || '-'} · Nota: ${order.nota_number || 'Belum terbit'}${isDraftNota ? ' (Draf)' : order.status === 'delivered' ? ' (Final)' : ''}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {canConfirm && fallbackLabel && (
                            <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                                {`Konfirmasi pesanan sekaligus menyetujui ${fallbackLabel}.`}
                            </p>
                        )}
                        {canConfirm && (
                            <button
                                type="button"
                                disabled={saving}
                                onClick={handleConfirm}
                                className="inline-flex min-h-8 min-w-8 items-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 disabled:opacity-50"
                            >
                                <Icon name="check" className="h-4 w-4" />
                                Konfirmasi &amp; Buat Draf Nota
                            </button>
                        )}
                        {order.nota_pdf_url && order.status === 'delivered' && (
                            <button
                                ref={shareButtonRef}
                                type="button"
                                onClick={() => {
                                    setShareNotice('');
                                    setShareOpen(true);
                                }}
                                className="inline-flex min-h-8 min-w-8 items-center gap-1.5 rounded-[20px] border border-primary bg-primary-soft px-3.5 py-1.5 text-xs font-medium text-primary-dark transition-colors hover:bg-primary-soft/80 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                            >
                                <Icon name="send" className="h-4 w-4" />
                                <span>{shareButtonLabel}</span>
                            </button>
                        )}
                        {order.nota_pdf_url && (
                            <a
                                href={order.nota_pdf_url}
                                target="_blank"
                                rel="noreferrer"
                                onClick={(event) => {
                                    if (isDirty) {
                                        guardDirtyNavigation(
                                            event,
                                            isCorrection
                                                ? 'Koreksi timbang belum disimpan. PDF yang dibuka adalah Nota Final terakhir yang tersimpan. Tetap buka?'
                                                : 'Perubahan timbang belum disimpan. PDF yang dibuka adalah Draf versi tersimpan terakhir. Tetap buka?',
                                        );
                                    }
                                }}
                                className="inline-flex min-h-8 min-w-8 items-center gap-1.5 rounded-lg border border-outline bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                            >
                                <Icon name="printer" className="h-4 w-4" />
                                {pdfButtonLabel}
                            </a>
                        )}
                        <AppLink
                            href={backUrl}
                            routeName={backRouteName}
                            className="inline-flex min-h-8 min-w-8 items-center gap-1 rounded-lg border border-outline bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                        >
                            <Icon name="arrow-left" className="h-3.5 w-3.5" />
                            {backLabel}
                        </AppLink>
                        {canViewFinancials && order.status === 'delivered' && (
                            <AppLink
                                href={invoiceNextHref}
                                routeName={order.monthly_invoice_id ? 'monthly-invoices.show' : 'monthly-invoices.index'}
                                className="inline-flex min-h-8 min-w-8 items-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                            >
                                <span>{invoiceNextLabel}</span>
                                <Icon name="arrow-right" className="h-3.5 w-3.5" />
                            </AppLink>
                        )}
                    </div>
                }
            />

            <NotaInvoiceTabs
                active={order.status === 'delivered' || !canAccessWarehouse ? 'nota' : 'belanja'}
                mode={canViewFinancials ? 'admin' : 'gudang'}
                customerId={order.customer_id}
                billingPeriod={(order.realization_date || order.delivery_date).slice(0, 7)}
            />

            {!canViewFinancials && order.status === 'delivered' && (
                <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/80 px-5 py-4 text-xs text-emerald-950">
                    <div className="min-w-0">
                        <p className="text-sm font-bold">
                            {`Surat Jalan Berhasil Disimpan · ${order.nota_number || order.order_number}`}
                        </p>
                        <p className="mt-0.5 text-emerald-900/80">
                            Packing selesai dan stok telah diperbarui. Cetak Surat Jalan PDF (bebas harga) atau lanjutkan pesanan berikutnya.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {order.nota_pdf_url && (
                            <a
                                href={order.nota_pdf_url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-emerald-700 bg-white px-3 py-1.5 font-semibold text-emerald-950 hover:bg-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                            >
                                <Icon name="printer" className="h-3.5 w-3.5" />
                                <span>Cetak Surat Jalan PDF</span>
                            </a>
                        )}
                        <AppLink
                            href={
                                order.customer_id
                                    ? `/shopping-list?customer_id=${order.customer_id}`
                                    : '/shopping-list'
                            }
                            routeName="shopping-list.index"
                            className="inline-flex min-h-8 items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 font-semibold text-white hover:bg-primary-dark"
                        >
                            <span>Kerjakan Pesanan Berikutnya</span>
                            <Icon name="arrow-right" className="h-3.5 w-3.5" />
                        </AppLink>
                    </div>
                </div>
            )}

            {canViewFinancials && order.status === 'delivered' && (
                <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/80 px-5 py-4 text-xs text-emerald-950">
                    <div className="min-w-0">
                        <p className="text-sm font-bold">
                            {`Nota Berhasil Disimpan · ${order.nota_number || order.order_number}`}
                        </p>
                        <p className="mt-0.5 text-emerald-900/80">
                            Pekerjaan operasional selesai. Status pembayaran dikelola terpisah di Invoice Bulanan.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {order.nota_pdf_url && (
                            <>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    loading={sharingWa}
                                    onClick={() => void handleShareWhatsApp()}
                                >
                                    <Icon name="send" className="h-3.5 w-3.5" />
                                    <span>Kirim WhatsApp</span>
                                </Button>
                                <a
                                    href={`/supply-orders/${order.id}/nota-print`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-primary bg-primary px-3 py-1.5 font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                >
                                    <Icon name="pencil" className="h-3.5 w-3.5" />
                                    <span>Tanda Tangan &amp; Cetak</span>
                                </a>
                                <a
                                    href={order.nota_pdf_url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-emerald-700 bg-white px-3 py-1.5 font-semibold text-emerald-950 hover:bg-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                >
                                    <Icon name="printer" className="h-3.5 w-3.5" />
                                    <span>Cetak / PDF</span>
                                </a>
                            </>
                        )}
                        {canAccessWarehouse && (
                            <AppLink
                                href={
                                    order.customer_id
                                        ? `/shopping-list?customer_id=${order.customer_id}`
                                        : '/shopping-list'
                                }
                                routeName="shopping-list.index"
                                className="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-outline bg-white px-3 py-1.5 font-semibold text-ink hover:bg-canvas focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                            >
                                <span>Kerjakan Pesanan Berikutnya</span>
                            </AppLink>
                        )}
                        <AppLink
                            href={invoiceNextHref}
                            routeName={order.monthly_invoice_id ? 'monthly-invoices.show' : 'monthly-invoices.index'}
                            className="inline-flex min-h-8 items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            <span>Lanjut ke Invoice Bulanan</span>
                            <Icon name="arrow-right" className="h-3.5 w-3.5" />
                        </AppLink>
                    </div>
                </div>
            )}

            {hasPendingRevision && (
                <div
                    role="status"
                    className="mb-4 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950"
                >
                    <span className="font-semibold">
                        Ada pengajuan revisi pesanan yang masih menunggu keputusan Admin sebelum pengiriman difinalisasi.
                    </span>
                    <a
                        href="#revisi-pesanan"
                        className="inline-flex min-h-8 items-center rounded-full border border-amber-700 bg-white px-3 py-1 font-semibold text-amber-950 hover:bg-amber-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                    >
                        Lihat Revisi
                    </a>
                </div>
            )}

            {order.cancellation_reason && (
                <div className="mb-4 rounded-xl border border-danger-border bg-danger-bg px-4 py-3 text-sm text-danger-text break-words">
                    <strong>Pesanan Dibatalkan:</strong> {order.cancellation_reason}
                </div>
            )}

            {canViewFinancials ? (
                <div className={`mb-5 grid gap-4 sm:grid-cols-2 ${showMargin ? 'lg:grid-cols-4' : ''}`}>
                    <div className="rounded-xl border border-line bg-white p-4">
                        <p className="text-xs text-muted">Status Pesanan &amp; Draf</p>
                        <div className="mt-1.5 flex flex-wrap items-center gap-1.5">
                            <Badge variant={meta.variant}>{meta.label}</Badge>
                            {isDraftNota && <Badge variant="warning">Draf Nota</Badge>}
                            {order.status === 'delivered' && <Badge variant="success">Nota Final</Badge>}
                        </div>
                        {canFulfill && !isCorrection && (
                            <p className="mt-1.5 text-xs text-muted tabular-nums">
                                {`Tersimpan ${savedDraftCount}/${order.items.length} baris · Belum diperiksa ${uncheckedCount}`}
                            </p>
                        )}
                    </div>
                    <div className="rounded-xl border border-line bg-white p-4">
                        <p className="text-xs text-muted">Estimasi PO</p>
                        <p className="font-semibold tabular-nums">{formatRupiah(orderedTotal)}</p>
                        {(canFulfill || isCorrection) && (
                            <>
                                <p className="mt-2 text-xs text-muted">{amountLabel}</p>
                                <p className="text-lg font-bold text-mas-green tabular-nums">
                                    {isCorrection && !edited
                                        ? formatRupiah(order.total_sell_amount ?? 0)
                                        : liveTotalSell !== null
                                          ? formatRupiah(liveTotalSell)
                                          : '—'}
                                </p>
                            </>
                        )}
                    </div>
                    {showMargin && (
                        <>
                            <div className="rounded-xl border border-line bg-white p-4">
                                <p className="text-xs text-muted">Estimasi HPP (Pilot)</p>
                                <p className="mt-1 text-lg font-bold text-ink tabular-nums">
                                    {!allQuantitiesPresentAndValid && previewAmounts
                                        ? '—'
                                        : totalCost == null
                                          ? 'Biaya belum lengkap'
                                          : formatRupiah(totalCost)}
                                </p>
                            </div>
                            <div className="rounded-xl border border-line bg-white p-4">
                                <p className="text-xs text-muted">Estimasi Laba Kotor</p>
                                <p className="mt-1 text-lg font-bold text-emerald-700 tabular-nums">
                                    {!allQuantitiesPresentAndValid && previewAmounts
                                        ? '—'
                                        : margin == null
                                          ? 'Biaya belum lengkap'
                                          : formatRupiah(margin)}
                                </p>
                            </div>
                        </>
                    )}
                </div>
            ) : (
                <div className="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-line bg-white px-4 py-3 text-sm">
                    <span className="text-muted">Status:</span>
                    <Badge variant={meta.variant}>{meta.label}</Badge>
                    {canFulfill && !isCorrection && (
                        <span className="text-xs text-muted tabular-nums">
                            {`· Tersimpan ${savedDraftCount}/${order.items.length} baris · Belum diperiksa ${uncheckedCount}`}
                        </span>
                    )}
                </div>
            )}

            {order.notes && (
                <div className="mb-4 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50/70 px-4 py-3 text-xs text-amber-950">
                    <Icon name="info" className="mt-0.5 h-4 w-4 shrink-0 text-amber-700" />
                    <div>
                        <span className="font-bold">Catatan Pengiriman Pesanan: </span>
                        <span className="whitespace-pre-wrap">{order.notes}</span>
                    </div>
                </div>
            )}

            <dl className="mb-5 grid gap-3 rounded-xl border border-line bg-white p-4 text-xs sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <dt className="text-muted">Tanggal Dokumen PO</dt>
                    <dd className="mt-0.5 font-semibold text-ink tabular-nums">
                        {order.document_order_date ? formatCompactDate(order.document_order_date) : 'Tidak tercantum'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted">Tanggal Input Sistem</dt>
                    <dd className="mt-0.5 font-semibold text-ink tabular-nums">
                        {order.input_date ? formatCompactDate(order.input_date) : '-'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted">Acuan Harga Kontrak</dt>
                    <dd className="mt-0.5 font-semibold text-mas-green tabular-nums">{formatCompactDate(order.order_date)}</dd>
                </div>
                <div>
                    <dt className="text-muted">Jadwal Pengiriman</dt>
                    <dd className="mt-0.5 font-semibold text-ink tabular-nums">{formatCompactDate(order.delivery_date)}</dd>
                </div>
                <div>
                    <dt className="text-muted">Realisasi Pengiriman</dt>
                    <dd className="mt-0.5 font-semibold text-ink tabular-nums">
                        {order.realization_date ? formatCompactDate(order.realization_date) : 'Belum terkirim'}
                    </dd>
                </div>
            </dl>

            {isDirty && (
                <div
                    role="status"
                    className="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-warning-border bg-warning-bg px-4 py-3 text-xs text-warning-text"
                >
                    <Icon name="info" className="h-4 w-4 shrink-0" />
                    <span className="font-semibold">
                        {isCorrection
                            ? 'Ada koreksi timbang yang belum disimpan. Cetak Nota Final dan Bagikan masih menggunakan versi terakhir yang tersimpan sampai koreksi dikonfirmasi.'
                            : 'Ada perubahan hasil timbang yang belum disimpan. Simpan draf atau tinjau hasil timbang agar data tercatat.'}
                    </span>
                </div>
            )}

            {fulfillDraftNotice}

            <form
                noValidate
                onSubmit={(event) => {
                    event.preventDefault();
                    setWeightError('');
                    const nextErrors: Record<string, string> = {};
                    const invalidIds: string[] = [];

                    if (isCorrection) {
                        if (reason.trim() === '') {
                            nextErrors.correction_reason = 'Alasan koreksi nota final wajib diisi.';
                            invalidIds.push('correction_reason');
                        } else if (reason.length > 500) {
                            nextErrors.correction_reason = 'Alasan koreksi maksimal 500 karakter.';
                            invalidIds.push('correction_reason');
                        }
                    }

                    if (!isCorrection && !order.realization_date) {
                        const dateInput = event.currentTarget.querySelector<HTMLInputElement>('#realization_date');
                        if (dateInput) {
                            const rawDate = dateInput.value.trim();
                            if (rawDate === '') {
                                nextErrors.realization_date = 'Tanggal realisasi kirim wajib diisi.';
                                invalidIds.push('realization_date');
                            } else {
                                const parsed = parseDate(rawDate);
                                if (parsed.error) {
                                    nextErrors.realization_date = 'Format tanggal realisasi tidak valid. Gunakan format hh/bb/tttt.';
                                    invalidIds.push('realization_date');
                                } else if (parsed.iso > order.today) {
                                    nextErrors.realization_date = 'Tanggal realisasi kirim tidak boleh melebihi hari ini.';
                                    invalidIds.push('realization_date');
                                }
                            }
                        }
                    }

                    for (const item of order.items) {
                        const domId = `weight-${item.id}`;
                        const input = event.currentTarget.querySelector<HTMLInputElement>(`#${domId}`);
                        const raw = qtyMap[item.id] ?? '';
                        const itemName = item.ingredient_name || item.raw_item_name;
                        const err = validateWeightValue(raw, input, 'final', itemName);
                        if (err) {
                            nextErrors[domId] = err;
                            invalidIds.push(domId);
                        }
                    }

                    setFieldErrors(nextErrors);
                    if (invalidIds.length > 0) {
                        setWeightError(invalidIds.map((id) => nextErrors[id]).join(' '));
                        focusFirstField(invalidIds);
                        return;
                    }

                    setConfirmChecked(false);
                    setConfirmError('');
                    setReviewOpen(true);
                }}
                className="overflow-hidden rounded-xl border border-line bg-white"
            >
                {canFulfill && isCorrection && (
                    <div className="border-b border-line bg-amber-50/40 p-4 text-sm">
                        <div className="mb-2">
                            <RequiredFieldsLegend />
                        </div>
                        <label htmlFor="correction_reason" className="block font-semibold text-ink">
                            Alasan koreksi nota final{' '}
                            <span aria-hidden="true" className="text-danger-text">*</span>
                            <span className="sr-only"> (wajib diisi)</span>
                        </label>
                        <input
                            id="correction_reason"
                            ref={reasonInput}
                            required
                            maxLength={500}
                            aria-invalid={Boolean(fieldErrors.correction_reason)}
                            aria-describedby={fieldErrors.correction_reason ? 'correction_reason-error' : undefined}
                            placeholder="Contoh: Timbang ulang di penerimaan RS atau retur sebagian barang"
                            className={`mt-1.5 block w-full max-w-xl rounded-lg border px-3 py-2 text-sm focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                fieldErrors.correction_reason
                                    ? 'border-danger-text bg-danger-bg/30'
                                    : 'border-outline bg-white'
                            }`}
                            value={reason}
                            onChange={(e) => {
                                setReason(e.target.value);
                                clearWeightFieldError('correction_reason');
                            }}
                        />
                        {fieldErrors.correction_reason && (
                            <p id="correction_reason-error" role="alert" className="mt-1 text-xs font-medium text-danger-text">
                                {fieldErrors.correction_reason}
                            </p>
                        )}
                    </div>
                )}

                {order.status === 'delivered' ? (
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3 text-xs text-muted">
                        <span>
                            {`Tanggal realisasi tercatat: ${order.realization_date ? formatCompactDate(order.realization_date) : 'Belum tercatat'}`}
                        </span>
                        {canViewFinancials && order.invoice_number && (
                            <Badge variant="success">{`Terekap di ${order.invoice_number}`}</Badge>
                        )}
                    </div>
                ) : (
                    canFulfill && (
                        <div className="border-b border-line bg-[#F8FAFC] p-4 text-sm">
                            <div className="mb-2">
                                <RequiredFieldsLegend />
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <div className="flex flex-wrap items-center gap-2 text-xs font-semibold text-ink">
                                        <label htmlFor="realization_date">
                                            Tanggal realisasi kirim{' '}
                                            <span aria-hidden="true" className="text-danger-text">*</span>
                                            <span className="sr-only"> (wajib diisi)</span>
                                        </label>
                                        <DateInput
                                            id="realization_date"
                                            aria-invalid={Boolean(fieldErrors.realization_date)}
                                            aria-describedby={fieldErrors.realization_date ? 'realization_date-error' : undefined}
                                            required
                                            max={order.today}
                                            value={realization}
                                            onChange={(iso) => {
                                                setRealization(iso);
                                                clearWeightFieldError('realization_date');
                                            }}
                                            className="w-44"
                                        />
                                    </div>
                                    {fieldErrors.realization_date && (
                                        <p id="realization_date-error" role="alert" className="mt-1 text-xs font-medium text-danger-text">
                                            {fieldErrors.realization_date}
                                        </p>
                                    )}
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        disabled={saving || uncheckedCount === 0}
                                        onClick={handleFillEmptyMatchesPo}
                                        className="inline-flex min-h-8 items-center gap-1.5 rounded-full border border-primary bg-white px-3.5 py-1 text-xs font-semibold text-primary hover:bg-primary/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        <Icon name="check" className="h-3.5 w-3.5" />
                                        {uncheckedCount === order.items.length
                                            ? 'Sesuai PO'
                                            : uncheckedCount > 0
                                              ? `Sesuai PO (${uncheckedCount} kosong)`
                                              : 'Semua Baris Terisi'}
                                    </button>
                                    <AppLink
                                        href={shoppingListUrl}
                                        routeName="shopping-list.index"
                                        className="inline-flex min-h-8 items-center rounded-full border border-outline bg-white px-3 py-1 text-xs font-semibold text-ink hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                    >
                                        Periksa Daftar Belanja
                                    </AppLink>
                                </div>
                            </div>
                        </div>
                    )
                )}

                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3.5">
                    <div>
                        <h2 className="text-sm font-bold text-ink">{`Rincian Barang & Timbang Aktual (${order.items.length} baris)`}</h2>
                        {canFulfill && (
                            <p id="weight-precision" className="mt-1 text-xs text-muted">
                                {isCorrection
                                    ? 'Koreksi nota final maksimal 2 angka desimal. Angka 0 berarti barang tidak dikirim.'
                                    : 'Baris baru kosong sampai diisi atau klik Sesuai PO. Draf lama tetap terjaga (maks. 3 desimal); finalisasi maks. 2 desimal. Isi 0 jika tidak dikirim.'}
                            </p>
                        )}
                    </div>
                </div>

                <div
                    tabIndex={0}
                    role="region"
                    aria-label="Tabel rincian barang dan timbang aktual"
                    className="table-region"
                >
                    <table className="w-full min-w-[720px] text-left text-sm">
                        <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th scope="col" className="px-4 py-3">Barang</th>
                                <th scope="col" className="px-3 py-3">Satuan</th>
                                <th scope="col" className="px-3 py-3 text-right">Jumlah PO</th>
                                <th scope="col" className="w-48 px-3 py-3 text-right">
                                    Timbang Aktual
                                    {canFulfill && (
                                        <>
                                            {' '}
                                            <span aria-hidden="true" className="text-danger-text">*</span>
                                            <span className="sr-only"> (wajib diisi)</span>
                                        </>
                                    )}
                                </th>
                                <th scope="col" className="px-3 py-3 text-right">Selisih</th>
                                {canViewFinancials && (
                                    <th scope="col" className="px-3 py-3 text-right">Harga Jual Kontrak</th>
                                )}
                                {canViewFinancials && showMargin && (
                                    <th scope="col" className="px-3 py-3 text-right">Est. Biaya Satuan</th>
                                )}
                                {canViewFinancials && (
                                    <th scope="col" className="px-3 py-3 text-right">Estimasi PO</th>
                                )}
                                {canViewFinancials && (canFulfill || isCorrection) && (
                                    <th scope="col" className="px-4 py-3 text-right">{amountLabel}</th>
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {order.items.map((item) => {
                                const rawVal = qtyMap[item.id] ?? '';
                                const effectiveQty = resolveEffectiveQty(item);
                                const hasNumber = effectiveQty !== null && Number.isFinite(effectiveQty) && effectiveQty >= 0;
                                const qtyDiff = hasNumber ? Math.round((effectiveQty - item.quantity) * 1000) / 1000 : null;
                                const rowSubtotalSell =
                                    hasNumber && previewAmounts
                                        ? Math.round(effectiveQty * (item.unit_sell_price ?? 0) * 100) / 100
                                        : !previewAmounts
                                          ? (item.subtotal_sell ?? 0)
                                          : null;
                                const rowEdited = isRowEdited(item);
                                const isThreeDecimals = hasMoreThanTwoDecimals(rawVal);
                                const itemName = item.ingredient_name || item.raw_item_name;

                                let rowStateLabel: string;
                                let rowStateTone: string;
                                if (!hasNumber) {
                                    rowStateLabel = 'Belum diperiksa';
                                    rowStateTone = 'bg-slate-100 text-slate-700';
                                } else if (rowEdited) {
                                    rowStateLabel = effectiveQty === 0 ? 'Nol · Belum disimpan' : 'Belum disimpan';
                                    rowStateTone = 'bg-amber-100 text-amber-900';
                                } else if (effectiveQty === 0) {
                                    rowStateLabel = isCorrection ? 'Tersimpan · Nol' : 'Tersimpan (Draf) · Nol';
                                    rowStateTone = 'bg-slate-200 text-slate-800';
                                } else {
                                    rowStateLabel = isCorrection ? 'Tersimpan (Final)' : 'Tersimpan (Draf)';
                                    rowStateTone = 'bg-emerald-50 text-emerald-800';
                                }

                                return (
                                    <tr key={item.id} className={!hasNumber && canFulfill ? 'bg-amber-50/20' : undefined}>
                                        <td className="px-4 py-2.5 align-top">
                                            <div className="font-semibold text-ink">{itemName}</div>
                                            {canAccessWarehouse && item.sources?.map((s, i) => (
                                                <p key={i} className="text-xs text-muted">
                                                    {`Nota ${s.receipt_number} · ${formatDecimal(s.quantity, 3)} ${item.unit}`}
                                                </p>
                                            ))}
                                            {canFulfill && !isCorrection && (
                                                <div className="text-xs text-slate-600 tabular-nums">
                                                    {`Tersedia ${formatDecimal(item.available_quantity ?? 0, 3)} · Cadangan PO ${formatDecimal(item.reserved_quantity ?? 0, 3)} · Kurang ${formatDecimal(Math.max(0, Number((item.quantity - (item.available_quantity ?? 0)).toFixed(3))), 3)} ${item.unit}`}
                                                </div>
                                            )}
                                            {item.raw_item_name !== item.ingredient_name && (
                                                <div className="text-[11px] text-muted">{`Nama PO RS: ${item.raw_item_name}`}</div>
                                            )}
                                            {item.notes && (
                                                <div className="mt-0.5 inline-block rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-700">
                                                    {`Catatan: ${item.notes}`}
                                                </div>
                                            )}
                                            {item.has_price_discrepancy && canViewFinancials && item.po_unit_price != null && (
                                                <div className="mt-0.5 text-[11px] font-semibold text-amber-700">
                                                    {`Selisih harga PO (${formatRupiah(item.po_unit_price)}) — memakai harga kontrak`}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-3 py-2.5 align-top font-mono text-xs text-ink">{item.unit}</td>
                                        <td className="px-3 py-2.5 align-top text-right font-mono tabular-nums">
                                            {formatDecimal(item.quantity, 3)}
                                        </td>
                                        <td className="px-3 py-2.5 align-top text-right">
                                            {canFulfill ? (
                                                <div className="flex flex-col items-end gap-1">
                                                    <div className="flex items-center justify-end gap-1.5">
                                                        <input
                                                            id={`weight-${item.id}`}
                                                            type="number"
                                                            name="weight"
                                                            aria-invalid={Boolean(fieldErrors[`weight-${item.id}`])}
                                                            aria-describedby={
                                                                fieldErrors[`weight-${item.id}`]
                                                                    ? `weight-precision weight-${item.id}-error`
                                                                    : 'weight-precision'
                                                            }
                                                            required
                                                            disabled={saving}
                                                            aria-label={`Jumlah timbang ${itemName}`}
                                                            placeholder="Kosong"
                                                            step={isCorrection ? '0.01' : '0.001'}
                                                            min="0"
                                                            inputMode="decimal"
                                                            value={rawVal}
                                                            onChange={(e) => {
                                                                setWeightError('');
                                                                clearWeightFieldError(`weight-${item.id}`);
                                                                setQtyMap((prev) => ({ ...prev, [item.id]: e.target.value }));
                                                            }}
                                                            className={`min-h-8 w-24 rounded-lg border px-2.5 py-1 text-right font-mono text-xs tabular-nums focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary ${
                                                                fieldErrors[`weight-${item.id}`]
                                                                    ? 'border-danger-text bg-danger-bg/30'
                                                                    : 'border-outline bg-white'
                                                            }`}
                                                        />
                                                        {!isCorrection && (
                                                            <button
                                                                type="button"
                                                                disabled={saving}
                                                                aria-label={`Sesuai PO untuk ${itemName}`}
                                                                onClick={() => handleSetSingleItemPo(item)}
                                                                className="min-h-8 shrink-0 rounded-lg border border-primary bg-white px-2 py-1 text-[11px] font-semibold text-primary hover:bg-primary/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-50"
                                                            >
                                                                Sesuai PO
                                                            </button>
                                                        )}
                                                    </div>
                                                    {fieldErrors[`weight-${item.id}`] && (
                                                        <p
                                                            id={`weight-${item.id}-error`}
                                                            role="alert"
                                                            className="text-right text-[11px] font-medium text-danger-text"
                                                        >
                                                            {fieldErrors[`weight-${item.id}`]}
                                                        </p>
                                                    )}
                                                    <div className="flex flex-wrap justify-end gap-1">
                                                        <span className={`rounded px-1.5 py-0.5 text-[10px] font-semibold ${rowStateTone}`}>
                                                            {rowStateLabel}
                                                        </span>
                                                        {!isCorrection && isThreeDecimals && (
                                                            <span className="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-semibold text-amber-900">
                                                                3 desimal (khusus draf)
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            ) : (
                                                <div className="flex flex-col items-end gap-1">
                                                    <span className="font-mono font-semibold tabular-nums">
                                                        {effectiveQty === null ? '-' : formatDecimal(effectiveQty, 3)}
                                                    </span>
                                                    <span className={`rounded px-1.5 py-0.5 text-[10px] font-semibold ${rowStateTone}`}>
                                                        {rowStateLabel}
                                                    </span>
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-3 py-2.5 align-top text-right font-mono text-xs tabular-nums">
                                            {qtyDiff === null ? (
                                                <span className="text-muted">—</span>
                                            ) : qtyDiff === 0 ? (
                                                <span className="text-muted">0</span>
                                            ) : (
                                                <span
                                                    className={`font-semibold ${qtyDiff > 0 ? 'text-primary' : 'text-amber-700'}`}
                                                >
                                                    {`${qtyDiff > 0 ? '+' : ''}${formatDecimal(qtyDiff, 3)}`}
                                                </span>
                                            )}
                                        </td>
                                        {canViewFinancials && (
                                            <td className="px-3 py-2.5 align-top text-right font-mono text-xs font-semibold text-blue-800 tabular-nums">
                                                {formatRupiah(item.unit_sell_price ?? 0)}
                                            </td>
                                        )}
                                        {canViewFinancials && showMargin && (
                                            <td className="px-3 py-2.5 align-top text-right font-mono text-xs text-muted tabular-nums">
                                                {item.is_cost_complete === false ||
                                                item.unit_cost_price === null ||
                                                item.unit_cost_price === undefined
                                                    ? 'Belum lengkap'
                                                    : formatRupiah(item.unit_cost_price)}
                                            </td>
                                        )}
                                        {canViewFinancials && (
                                            <td className="px-3 py-2.5 align-top text-right font-mono text-xs tabular-nums">
                                                {formatRupiah(orderedSubtotal(item))}
                                            </td>
                                        )}
                                        {canViewFinancials && (canFulfill || isCorrection) && (
                                            <td className="px-4 py-2.5 align-top text-right font-mono text-xs font-semibold text-ink tabular-nums">
                                                {rowSubtotalSell !== null ? formatRupiah(rowSubtotalSell) : '—'}
                                            </td>
                                        )}
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {weightError && (
                    <div
                        role="alert"
                        className="flex flex-wrap items-center justify-between gap-2 border-t border-danger-border bg-danger-bg px-5 py-3 text-sm text-danger-text"
                    >
                        <span>{weightError}</span>
                        {weightError.toLowerCase().includes('muat ulang') && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => {
                                    clearFulfillDraft();
                                    router.reload();
                                }}
                            >
                                Muat Ulang Pesanan Terbaru
                            </Button>
                        )}
                    </div>
                )}

                {canFulfill && (
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-slate-50 px-5 py-3.5">
                        <p className="text-xs text-muted tabular-nums">
                            {isCorrection
                                ? 'Koreksi nota final menyesuaikan saldo stok sesuai selisih dan tercatat di riwayat.'
                                : uncheckedCount > 0
                                  ? `${uncheckedCount} baris belum diperiksa. Simpan draf atau lengkapi seluruh baris sebelum finalisasi.`
                                  : 'Seluruh baris sudah terisi dan siap ditinjau untuk finalisasi.'}
                        </p>
                        <div className="flex flex-wrap items-center gap-2.5">
                            {!isCorrection && (
                                <button
                                    ref={saveDraftButton}
                                    type="button"
                                    onClick={(event) => handleSaveDraftClick(event.currentTarget.form)}
                                    disabled={saving}
                                    aria-busy={saving || undefined}
                                    className="min-h-8 min-w-8 rounded-lg border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 disabled:opacity-50"
                                >
                                    {saving ? 'Menyimpan...' : 'Simpan Draf Timbang'}
                                </button>
                            )}
                            <button
                                ref={reviewButton}
                                type="submit"
                                disabled={saving}
                                className="inline-flex min-h-8 min-w-8 items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 disabled:opacity-50"
                            >
                                <Icon name="truck" className="h-4 w-4" />
                                {saving ? 'Menyimpan...' : isCorrection ? 'Tinjau Koreksi' : 'Tinjau Hasil Timbang'}
                            </button>
                        </div>
                    </div>
                )}
            </form>

            {/* Tindakan Sekunder: Revisi, Riwayat Koreksi & Pembatalan */}
            <div className="mt-6 space-y-4">
                <div id="revisi-pesanan">
                    <OrderRevision orderId={order.id} />
                </div>

                {corrections.length > 0 && (
                    <section className="space-y-2 rounded-xl border border-line bg-white p-4 text-sm">
                        <h2 className="text-sm font-bold text-ink">{`Riwayat Koreksi Nota Final (${corrections.length})`}</h2>
                        {corrections.map((c) => {
                            let parsedChanges: { item: string; before: number; after: number; unit: string }[] = [];
                            try {
                                parsedChanges = JSON.parse(c.changes);
                            } catch {
                                parsedChanges = [];
                            }
                            return (
                                <details key={c.id} className="rounded-lg border border-line bg-slate-50/70 p-3 text-xs">
                                    <summary className="cursor-pointer font-semibold text-ink">
                                        {`${c.actor_name || `Admin #${c.actor_id}`} · ${formatCompactDateTime(c.created_at)} · ${c.reason}`}
                                    </summary>
                                    <ul className="mt-2 space-y-1 text-muted">
                                        {parsedChanges.map((r, i) => (
                                            <li key={i} className="tabular-nums">
                                                {`${r.item}: ${formatDecimal(r.before, 3)} → ${formatDecimal(r.after, 3)} ${r.unit}`}
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            );
                        })}
                    </section>
                )}

                {canViewFinancials && (canConfirm || (canFulfill && !isCorrection)) && (
                    <details className="rounded-xl border border-line bg-white p-4 text-sm">
                        <summary className="cursor-pointer font-semibold text-red-700">Batalkan pesanan</summary>
                        <form
                            className="mt-3 space-y-3"
                            noValidate
                            onSubmit={(e) => {
                                e.preventDefault();
                                const trimmed = cancelReason.trim();
                                if (trimmed === '') {
                                    setCancelError('Alasan pembatalan pesanan wajib diisi.');
                                    cancelReasonRef.current?.focus();
                                    return;
                                }
                                if (trimmed.length > 500) {
                                    setCancelError('Alasan pembatalan maksimal 500 karakter.');
                                    cancelReasonRef.current?.focus();
                                    return;
                                }
                                setCancelError('');
                                router.post(
                                    '/supply-orders/' + order.id + '/cancel',
                                    { reason: trimmed },
                                    {
                                        onSuccess: () => {
                                            setCancelReason('');
                                            setCancelError('');
                                        },
                                        onError: (errs) => {
                                            if (errs.reason) {
                                                setCancelError(String(errs.reason));
                                                cancelReasonRef.current?.focus();
                                            }
                                        },
                                    },
                                );
                            }}
                        >
                            <p className="text-xs text-muted">
                                Pesanan akan keluar dari daftar belanja dan seluruh cadangannya dilepas. Transaksi pembelian tetap tercatat.
                            </p>
                            <RequiredFieldsLegend />
                            <label htmlFor="cancel_reason" className="block text-xs font-semibold text-ink">
                                Alasan pembatalan{' '}
                                <span aria-hidden="true" className="text-danger-text">*</span>
                                <span className="sr-only"> (wajib diisi)</span>
                                <input
                                    id="cancel_reason"
                                    ref={cancelReasonRef}
                                    required
                                    maxLength={500}
                                    name="reason"
                                    value={cancelReason}
                                    aria-invalid={Boolean(cancelError)}
                                    aria-describedby={cancelError ? 'cancel_reason-error' : undefined}
                                    onChange={(e) => {
                                        setCancelReason(e.target.value);
                                        if (cancelError) setCancelError('');
                                    }}
                                    className={`mt-1 block w-full max-w-md rounded-lg border px-3 py-2 text-sm focus:border-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-primary ${
                                        cancelError
                                            ? 'border-danger-text bg-danger-bg/30'
                                            : 'border-outline bg-white'
                                    }`}
                                />
                            </label>
                            {cancelError && (
                                <p id="cancel_reason-error" role="alert" className="text-xs font-medium text-danger-text">
                                    {cancelError}
                                </p>
                            )}
                            <button
                                type="submit"
                                className="rounded-lg bg-red-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-red-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                            >
                                Konfirmasi pembatalan PO
                            </button>
                        </form>
                    </details>
                )}
            </div>

            <Dialog
                open={reviewOpen}
                onOpenChange={(next) => {
                    setReviewOpen(next);
                    setConfirmChecked(false);
                    setConfirmError('');
                }}
            >
                <DialogContent
                    aria-modal="true"
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        reviewButton.current?.focus();
                    }}
                >
                    <DialogTitle>{isCorrection ? 'Konfirmasi koreksi nota' : 'Konfirmasi hasil timbang'}</DialogTitle>
                    <DialogDescription className="mt-1">
                        {`${order.customer_name} · ${order.order_number} v${order.version}${order.nota_category ? ` · Peruntukan ${order.nota_category}` : ''} · Realisasi ${formatCompactDate(realization)}`}
                    </DialogDescription>
                    <div
                        className="my-4 max-h-[40dvh] overflow-y-auto"
                        tabIndex={0}
                        role="region"
                        aria-label="Perbandingan jumlah pesanan dan hasil timbang"
                    >
                        <table className="w-full text-right text-sm tabular-nums">
                            <thead className="sticky top-0 bg-slate-50 text-xs text-muted">
                                <tr>
                                    <th scope="col" className="py-2 text-left">Barang</th>
                                    <th scope="col" className="px-1 py-2">PO</th>
                                    <th scope="col" className="px-2 py-2">Aktual</th>
                                    <th scope="col" className="py-2">Selisih</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {order.items.map((item) => {
                                    const actual = resolveEffectiveQty(item) ?? 0;
                                    const delta = Math.round((actual - item.quantity) * 1000) / 1000;
                                    return (
                                        <tr key={item.id}>
                                            <th scope="row" className="py-2 pr-2 text-left font-medium [overflow-wrap:anywhere]">
                                                {`${item.ingredient_name || item.raw_item_name} (${item.unit})`}
                                            </th>
                                            <td className="px-1">{formatDecimal(item.quantity, 3)}</td>
                                            <td className="px-2 font-semibold">
                                                {actual === 0 ? '0 (tidak dikirim)' : formatDecimal(actual, 3)}
                                            </td>
                                            <td className={delta ? 'font-semibold text-amber-800' : 'text-muted'}>
                                                {`${delta > 0 ? '+' : ''}${formatDecimal(delta, 3)}`}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    {canViewFinancials && liveTotalSell !== null && (
                        <p className="mb-3 text-sm">
                            {`Estimasi PO ${formatRupiah(orderedTotal)} · ${amountLabel} `}
                            <strong>{formatRupiah(liveTotalSell)}</strong>
                        </p>
                    )}
                    <form
                        key={reviewOpen ? 'open' : 'closed'}
                        noValidate
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (!confirmChecked) {
                                setConfirmError('Centang konfirmasi pemeriksaan hasil timbang seluruh barang terlebih dahulu.');
                                confirmCheckboxRef.current?.focus();
                                return;
                            }
                            setConfirmError('');
                            handleFulfill('delivered');
                        }}
                    >
                        <label htmlFor="confirm_weigh_checked" className="flex items-start gap-2 text-sm">
                            <input
                                id="confirm_weigh_checked"
                                ref={confirmCheckboxRef}
                                type="checkbox"
                                required
                                checked={confirmChecked}
                                aria-invalid={Boolean(confirmError)}
                                aria-describedby={confirmError ? 'confirm-weigh-error' : undefined}
                                onChange={(event) => {
                                    setConfirmChecked(event.target.checked);
                                    if (confirmError) setConfirmError('');
                                }}
                                className="mt-0.5 rounded border-outline text-primary focus:ring-primary"
                            />
                            Saya sudah memeriksa hasil timbang seluruh barang.
                        </label>
                        {confirmError && (
                            <p id="confirm-weigh-error" role="alert" className="mt-2 text-xs font-medium text-danger-text">
                                {confirmError}
                            </p>
                        )}
                        <div className="mt-5 flex flex-wrap justify-end gap-2">
                            <DialogClose asChild>
                                <button
                                    type="button"
                                    className="rounded-lg border border-outline bg-white px-3 py-2 text-sm font-semibold text-ink hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                >
                                    Kembali
                                </button>
                            </DialogClose>
                            <Button type="submit" loading={saving}>
                                {isCorrection ? 'Konfirmasi Koreksi' : 'Konfirmasi & Tandai Terkirim'}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={shareOpen} onOpenChange={setShareOpen}>
                <DialogContent
                    aria-modal="true"
                    aria-describedby="nota-share-desc"
                    onCloseAutoFocus={(event) => {
                        if (shareButtonRef.current && shareButtonRef.current.isConnected) {
                            event.preventDefault();
                            shareButtonRef.current.focus();
                        }
                    }}
                >
                    <div className="flex items-start justify-between gap-3">
                        <div className="flex items-start gap-3">
                            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-success-bg text-success-text">
                                <Icon name="check" className="h-5 w-5" />
                            </span>
                            <div>
                                <DialogTitle className="text-lg">
                                    {canViewFinancials
                                        ? 'Pengiriman Final — Nota Final Siap Dibagikan'
                                        : 'Pengiriman Final — Surat Jalan Siap Dibagikan'}
                                </DialogTitle>
                                <DialogDescription id="nota-share-desc" className="mt-1">
                                    {`Pesanan ${order.order_number} untuk ${order.customer_name} sudah berstatus Terkirim. Dokumen berikut menggunakan versi final terakhir yang tersimpan.`}
                                </DialogDescription>
                            </div>
                        </div>
                        <DialogClose
                            aria-label="Tutup dialog"
                            className="rounded-lg p-1.5 text-muted transition-colors hover:bg-[#F7FAF8] hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            <Icon name="close" className="h-4 w-4" />
                        </DialogClose>
                    </div>

                    {isDirty && (
                        <div className="mt-3 rounded-lg border border-warning-border bg-warning-bg px-3 py-2 text-xs text-warning-text">
                            Koreksi yang sedang Anda ketik belum disimpan. Unduh/Bagikan ini memakai versi final tersimpan sebelumnya.
                        </div>
                    )}

                    <div className="mt-4 rounded-xl border border-line bg-[#F7FAF8] p-4 text-xs">
                        <div className="grid grid-cols-2 gap-2.5">
                            <div>
                                <p className="text-muted">Nomor Nota Final</p>
                                <p className="mt-0.5 font-semibold text-ink tabular-nums">
                                    {order.nota_number || order.order_number}
                                </p>
                            </div>
                            <div>
                                <p className="text-muted">Tanggal Realisasi</p>
                                <p className="mt-0.5 font-semibold text-ink tabular-nums">
                                    {formatCompactDate(order.realization_date || order.delivery_date)}
                                </p>
                            </div>
                            <div>
                                <p className="text-muted">Jumlah Baris</p>
                                <p className="mt-0.5 font-semibold text-ink tabular-nums">
                                    {`${order.items.length} item terkirim`}
                                </p>
                            </div>
                            {canViewFinancials && order.total_sell_amount !== undefined && (
                                <div>
                                    <p className="text-muted">Total Nota Final</p>
                                    <p className="mt-0.5 font-bold text-primary tabular-nums">
                                        {formatRupiah(order.total_sell_amount)}
                                    </p>
                                </div>
                            )}
                        </div>
                    </div>

                    {shareNotice && (
                        <div className="mt-3 flex items-start gap-2 rounded-lg border border-info-border bg-info-bg px-3 py-2 text-xs text-info-text">
                            <Icon name="info" className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>{shareNotice}</span>
                        </div>
                    )}

                    <div className="mt-5 flex flex-col gap-2.5">
                        <Button
                            variant="primary"
                            onClick={handleShareWhatsApp}
                            loading={sharingWa}
                            loadingText="Menyiapkan berkas PDF..."
                            className="w-full"
                        >
                            <Icon name="send" className="h-4 w-4" />
                            <span>Bagikan ke WhatsApp (+ Unduh PDF)</span>
                        </Button>

                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            {notaDownloadUrl && (
                                <a
                                    href={notaDownloadUrl}
                                    download={`${order.nota_number || order.order_number}.pdf`}
                                    className="inline-flex min-h-9 items-center justify-center gap-2 rounded-[20px] border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                >
                                    <Icon name="file" className="h-4 w-4 text-primary" />
                                    <span>{canViewFinancials ? 'Unduh Nota Final PDF' : 'Unduh Surat Jalan PDF'}</span>
                                </a>
                            )}

                            {order.nota_pdf_url && (
                                <a
                                    href={`/supply-orders/${order.id}/nota-print`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex min-h-9 items-center justify-center gap-2 rounded-[20px] border border-primary bg-primary/5 px-4 py-2 text-xs font-semibold text-primary transition-colors hover:bg-primary/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                >
                                    <Icon name="pencil" className="h-4 w-4 text-primary" />
                                    <span>Tanda Tangan &amp; Cetak</span>
                                </a>
                            )}

                            {order.nota_pdf_url && (
                                <a
                                    href={order.nota_pdf_url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex min-h-9 items-center justify-center gap-2 rounded-[20px] border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                >
                                    <Icon name="printer" className="h-4 w-4 text-muted" />
                                    <span>{canViewFinancials ? 'Cetak Nota Final' : 'Surat Jalan'}</span>
                                </a>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
                            <Button variant="outline" size="sm" onClick={handleCopyWhatsAppText}>
                                <Icon name="clipboard" className="h-3.5 w-3.5" />
                                <span>{copiedWa ? 'Teks WA Tersalin' : 'Salin Teks Ringkasan WA'}</span>
                            </Button>
                            <div className="flex flex-wrap items-center gap-2">
                                {canViewFinancials ? (
                                    <AppLink
                                        href={invoiceNextHref}
                                        routeName={order.monthly_invoice_id ? 'monthly-invoices.show' : 'monthly-invoices.index'}
                                        className="inline-flex min-h-8 items-center gap-1.5 rounded-lg bg-primary px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                    >
                                        <span>{invoiceNextLabel}</span>
                                        <Icon name="arrow-right" className="h-3.5 w-3.5" />
                                    </AppLink>
                                ) : (
                                    <AppLink
                                        href={backUrl}
                                        routeName={backRouteName}
                                        className="inline-flex min-h-8 items-center gap-1 rounded-lg border border-outline bg-white px-3 py-1.5 text-xs font-semibold text-ink hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                    >
                                        <Icon name="arrow-left" className="h-3.5 w-3.5" />
                                        <span>{backLabel}</span>
                                    </AppLink>
                                )}
                                <DialogClose asChild>
                                    <Button variant="outline" size="sm">
                                        Tutup
                                    </Button>
                                </DialogClose>
                            </div>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>
        </ErpLayout>
    );
}
