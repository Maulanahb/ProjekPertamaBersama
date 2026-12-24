import OrderRevision from '@/Components/Forms/OrderRevision';
import { DateInput } from '@/Components/Forms/FormInputs';
import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatSourceType, getSupplyOrderStatus } from '@/lib/statuses';
import { formatCompactDate, formatDecimal, formatRupiah } from '@/lib/units';
import type { SupplyOrderItemDetail } from '@/types/ptmas';

interface Props {
    corrections: {id:number;reason:string;actor_id:number;created_at:string;changes:string}[];
    order: {
        id: number;
        version: number;
        order_number: string;
        nota_category?: string | null;
        nota_number: string | null;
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
    fallbackLabel: string | null;
    canConfirm: boolean;
    canFulfill: boolean;
}

export default function SupplyOrderShow(props: Props) {
    return <SupplyOrderDetail key={`${props.order.id}:${props.order.version}`} {...props} />;
}

function SupplyOrderDetail({ order, corrections, canViewFinancials, canConfirm, canFulfill, fallbackLabel }: Props) {
    const meta = getSupplyOrderStatus(order.status);
    const [qtyMap, setQtyMap] = useState<Record<number, string>>(() => {
        const init: Record<number, string> = {};
        for (const item of order.items) {
            init[item.id] = String(item.delivered_quantity ?? item.quantity);
        }
        return init;
    });
    const [saving, setSaving] = useState(false);
    const [reviewOpen, setReviewOpen] = useState(false);
    const reviewButton = useRef<HTMLButtonElement>(null);
    const [weightError, setWeightError] = useState('');
    const [reason,setReason]=useState('');
    const [realization, setRealization] = useState(order.realization_date ?? order.today);
    const [shareOpen, setShareOpen] = useState(false);
    const [sharingWa, setSharingWa] = useState(false);
    const [copiedWa, setCopiedWa] = useState(false);
    const [shareNotice, setShareNotice] = useState('');

    const resolveEffectiveQty = (item: SupplyOrderItemDetail): number => {
        if (!canFulfill) {
            return item.delivered_quantity ?? item.quantity;
        }
        return parseFloat(qtyMap[item.id] ?? '');
    };

    const isCorrection = order.status === 'delivered';
    const quantitiesValid = order.items.every((item) => Number.isFinite(resolveEffectiveQty(item)) && resolveEffectiveQty(item) >= 0);
    const edited = canFulfill && order.items.some((item) => resolveEffectiveQty(item) !== (item.delivered_quantity ?? item.quantity));
    const isDirty = canFulfill && (edited || reason !== '' || realization !== (order.realization_date ?? order.today));
    const amountLabel = isCorrection ? (edited ? 'Pratinjau koreksi' : 'Tagihan final') : 'Estimasi timbang';
    const orderedSubtotal = (item: SupplyOrderItemDetail) => Math.round(item.quantity * (item.unit_sell_price ?? 0) * 100) / 100;
    const orderedTotal = order.items.reduce((sum, item) => sum + orderedSubtotal(item), 0);
    const liveTotalSell = order.items.reduce(
        (sum, item) => sum + Math.round(resolveEffectiveQty(item) * (item.unit_sell_price ?? 0) * 100) / 100,
        0,
    );
    const liveHasCompleteCost =
        order.is_cost_complete !== false &&
        order.items.every((item) => resolveEffectiveQty(item) === 0 || (item.is_cost_complete !== false && item.unit_cost_price != null));
    const liveTotalCost = liveHasCompleteCost
        ? order.items.reduce(
              (sum, item) => sum + Math.round(resolveEffectiveQty(item) * (item.unit_cost_price ?? 0) * 100) / 100,
              0,
          )
        : null;
    const liveMargin = liveTotalCost !== null ? Math.round((liveTotalSell - liveTotalCost) * 100) / 100 : null;
    const previewAmounts = canFulfill && (!isCorrection || edited);
    const totalCost = previewAmounts ? liveTotalCost : order.total_cost_amount;
    const margin = previewAmounts ? liveMargin : order.margin_amount;

    const notaDownloadUrl = order.nota_pdf_url
        ? `${order.nota_pdf_url}${order.nota_pdf_url.includes('?') ? '&' : '?'}download=1`
        : null;

    const buildWhatsAppMessage = (): string => {
        const docTitle = canViewFinancials ? 'Nota Pengiriman Resmi' : 'Surat Jalan Pengiriman';
        const headerLines = [
            `${docTitle} — PT MAS Supply`,
            `No. Nota: ${order.nota_number || order.order_number}`,
            `Rumah Sakit: ${order.customer_name}`,
            `No. PO RS: ${order.external_po_number || '-'}`,
            `Tanggal Kirim: ${formatCompactDate(order.realization_date || order.delivery_date)}`,
            '',
            'Rincian Barang Terkirim:',
            ...order.items.map((item) => {
                const delivered = item.delivered_quantity ?? item.quantity;
                return `- ${item.ingredient_name || item.raw_item_name}: ${formatDecimal(delivered, 3)} ${item.unit}`;
            }),
        ];

        if (canViewFinancials && order.total_sell_amount !== undefined) {
            headerLines.push('', `Total Nota: ${formatRupiah(order.total_sell_amount)}`);
        }

        headerLines.push('', `Dokumen ${canViewFinancials ? 'Nota PDF' : 'Surat Jalan PDF'} terlampir.`);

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
                            title: `${canViewFinancials ? 'Nota' : 'Surat Jalan'} ${order.nota_number || order.order_number}`,
                            text: message,
                            files: [pdfFile],
                        });
                        setShareNotice('Berkas PDF siap dibagikan lewat menu berbagi perangkat.');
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
        setShareNotice('PDF mulai diunduh dan WhatsApp dibuka. Lampirkan file PDF yang terunduh ke chat tujuan.');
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
        router.post(`/supply-orders/${order.id}/confirm`);
    };

    const handleFulfill = (nextStatus: 'preparing' | 'delivered') => {
        if (saving || !quantitiesValid) return;
        setReviewOpen(false);
        setWeightError('');
        setSaving(true);
        router.post(
            `/supply-orders/${order.id}/fulfill`,
            {
                status: nextStatus, reason,
                version: order.version,
                weight_confirmed: nextStatus === 'delivered',
                realization_date: nextStatus === 'delivered' && !order.realization_date ? realization : null,
                items: order.items.map((it) => ({
                    id: it.id,
                    delivered_quantity: resolveEffectiveQty(it),
                })),
            },
            {
                onError: (errors) => setWeightError(Object.values(errors).flat().join(' ')),
                onSuccess: (page) => {
                    const flash = (page.props as { flash?: { error?: string } }).flash;
                    if (nextStatus === 'delivered' && !flash?.error) {
                        setReason('');
                        setShareNotice('');
                        setShareOpen(true);
                    }
                },
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <ErpLayout title={`Pesanan ${order.order_number}`}>
            {(order.nota_category || (order.sibling_orders && order.sibling_orders.length > 0)) && (
                <div className="mb-3 flex flex-wrap items-center gap-2 rounded-xl border border-line bg-white px-4 py-2.5 text-xs">
                    {order.nota_category && (
                        <span className="font-semibold text-ink">Peruntukan: {order.nota_category}</span>
                    )}
                    {order.sibling_orders && order.sibling_orders.length > 0 && (
                        <>
                            <span className="text-muted">Nota lain dari PO yang sama:</span>
                            {order.sibling_orders.map((sibling) => (
                                <AppLink
                                    key={sibling.id}
                                    href={`/supply-orders/${sibling.id}`}
                                    routeName="supply-orders.show"
                                    className="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 font-mono text-[11px] font-semibold text-blue-800 hover:bg-blue-100"
                                >
                                    {`${sibling.nota_number || sibling.order_number}${sibling.nota_category ? ` (${sibling.nota_category})` : ''}`}
                                </AppLink>
                            ))}
                        </>
                    )}
                </div>
            )}
            <PageHeader
                eyebrow={`Pesanan ${order.order_number} · Sumber: ${formatSourceType(order.source_type)}`}
                title={`${order.customer_name} ${order.customer_city ? `(${order.customer_city})` : ''}`}
                subtitle={`Tanggal Kirim: ${formatCompactDate(order.delivery_date)} · No. PO RS: ${order.external_po_number || '-'} · Nota: ${order.nota_number || 'Belum terbit'}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {canConfirm && fallbackLabel && <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{`Konfirmasi pesanan sekaligus menyetujui ${fallbackLabel}.`}</p>}
                        {canConfirm && (
                            <button
                                type="button"
                                onClick={handleConfirm}
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                            >
                                <Icon name="check" className="h-4 w-4" />
                                Konfirmasi &amp; Terbitkan Nota
                            </button>
                        )}
                        {order.nota_pdf_url && order.status === 'delivered' && (
                            <Button
                                variant="secondary"
                                size="sm"
                                onClick={() => {
                                    setShareNotice('');
                                    setShareOpen(true);
                                }}
                            >
                                <Icon name="send" className="h-4 w-4" />
                                <span>{canViewFinancials ? 'Unduh / Share Nota' : 'Unduh / Share Surat Jalan'}</span>
                            </Button>
                        )}
                        {order.nota_pdf_url && (
                            <a
                                href={order.nota_pdf_url}
                                target="_blank"
                                rel="noreferrer"
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3.5 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                            >
                                <Icon name="printer" className="h-4 w-4" />
                                {canViewFinancials ? `Cetak Nota PDF (${order.nota_number})` : 'Cetak Surat Jalan'}
                            </a>
                        )}
                        <AppLink
                            href="/supply-orders"
                            routeName="supply-orders.index"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                        >
                            <Icon name="arrow-left" className="h-3.5 w-3.5" />
                            Kembali
                        </AppLink>
                        {canViewFinancials && (
                            <AppLink
                                href={order.status === 'delivered' ? '/monthly-invoices' : '/supply-orders?tab=nota'}
                                routeName={order.status === 'delivered' ? 'monthly-invoices.index' : 'supply-orders.index'}
                                onClick={(e) => {
                                    if (
                                        isDirty &&
                                        !window.confirm(
                                            'Perubahan timbang belum disimpan. Tetap lanjut ke langkah berikutnya?',
                                        )
                                    ) {
                                        e.preventDefault();
                                    }
                                }}
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg border border-line bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-slate-50"
                            >
                                <span>{order.status === 'delivered' ? 'Lanjut ke Invoice' : 'Lanjut ke Nota'}</span>
                                <Icon name="arrow-right" className="h-3.5 w-3.5" />
                            </AppLink>
                        )}
                    </div>
                }
            />
            <OrderRevision orderId={order.id} />
            {corrections.map(c=><details key={c.id} className="rounded-lg bg-white p-3 text-sm">
                <summary>Koreksi Admin #{c.actor_id} · {c.created_at} · {c.reason}</summary>
                {JSON.parse(c.changes).map((r:{item:string;before:number;after:number;unit:string},i:number)=><p key={i}>{r.item} · {r.before} → {r.after} {r.unit}</p>)}
            </details>)}
            {order.cancellation_reason && <p className="break-words p-3 text-sm text-red-800">Pembatalan · {order.cancellation_reason}</p>}
            {canViewFinancials && (canConfirm || (canFulfill && order.status !== 'delivered')) && <details className="rounded-xl border border-line bg-white p-4 text-sm">
                <summary className="cursor-pointer font-semibold text-red-700">Batalkan pesanan</summary>
                <form className="mt-3 space-y-3" onSubmit={e=>{
                    e.preventDefault();
                    router.post('/supply-orders/'+order.id+'/cancel',{reason: String(new FormData(e.currentTarget).get('reason'))});
                }}>
                    <p>Pesanan akan keluar dari daftar belanja dan seluruh cadangannya dilepas. Pembelian tetap tercatat.</p>
                    <label className="block">Alasan pembatalan <input required maxLength={500} name="reason" className="rounded-lg border-line" /></label>
                    <button className="rounded-lg bg-red-700 px-3 py-2 text-white">Konfirmasi pembatalan PO</button>
                </form>
            </details>}

            {canViewFinancials ? (
                <div className="mb-6 grid gap-4 sm:grid-cols-4">
                    <div className="rounded-xl border border-line bg-white p-4">
                        <p className="text-xs text-muted">Status Pesanan</p>
                        <div className="mt-1.5">
                            <Badge variant={meta.variant}>{meta.label}</Badge>
                        </div>
                    </div>
                    <div className="rounded-xl border border-line bg-white p-4">
                        <p className="text-xs text-muted">Estimasi PO</p>
                        <p className="font-semibold tabular-nums">{formatRupiah(orderedTotal)}</p>
                        {(canFulfill || isCorrection) && <>
                            <p className="mt-2 text-xs text-muted">{amountLabel}</p>
                            <p className="text-lg font-bold text-blue-700 tabular-nums">{quantitiesValid ? formatRupiah(isCorrection && !edited ? order.total_sell_amount : liveTotalSell) : '—'}</p>
                        </>}
                    </div>
                    <div className="rounded-xl border border-line bg-white p-4">
                        <p className="text-xs text-muted">Estimasi HPP (Pilot)</p>
                        <p className="mt-1 text-lg font-bold text-ink tabular-nums">
                            {!quantitiesValid ? '—' : totalCost == null ? 'Biaya belum lengkap' : formatRupiah(totalCost)}
                        </p>
                    </div>
                    <div className="rounded-xl border border-line bg-white p-4">
                        <p className="text-xs text-muted">Estimasi Laba Kotor</p>
                        <p className="mt-1 text-lg font-bold text-emerald-700 tabular-nums">
                            {!quantitiesValid ? '—' : margin == null ? 'Biaya belum lengkap' : formatRupiah(margin)}
                        </p>
                    </div>
                </div>
            ) : (
                <div className="mb-5 flex items-center gap-2 text-sm">
                    <span>Status Pesanan </span><Badge variant={meta.variant}>{meta.label}</Badge>
                </div>
            )}

            {order.notes && (
                <div className="mb-5 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50/70 px-4 py-3 text-xs text-amber-950">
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
                    <dd className="mt-0.5 font-semibold text-blue-700 tabular-nums">{formatCompactDate(order.order_date)}</dd>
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

            <form onSubmit={(event) => {
                event.preventDefault();
                for (const input of event.currentTarget.querySelectorAll<HTMLInputElement>('input[name="weight"]')) {
                    if (Number(input.valueAsNumber.toFixed(2)) !== input.valueAsNumber) {
                        input.setCustomValidity('Periksa kembali hasil timbang. Stok hanya mendukung dua angka desimal.');
                        input.reportValidity();
                        input.setCustomValidity('');
                        return;
                    }
                }
                setReviewOpen(true);
            }} className="rounded-xl border border-line bg-white overflow-hidden">
                {canFulfill && order.status==='delivered' && <label className="block p-4 text-sm">Alasan koreksi nota final <input required maxLength={500} className="rounded-lg border-line" value={reason} onChange={e=>setReason(e.target.value)}/></label>}
                {order.status === 'delivered' ? <p className="p-4 text-sm">Tanggal realisasi · {order.realization_date ? formatCompactDate(order.realization_date) : 'Belum tercatat'}</p> : canFulfill && (
                    <div className="flex flex-wrap items-center gap-4 border-b border-line p-4 text-sm">
                        <label className="flex flex-wrap items-center gap-2">Tanggal realisasi kirim <DateInput required max={order.today} value={realization} onChange={setRealization} className="w-44" /></label>
                        <button type="button" className="font-semibold text-blue-700" onClick={()=>setQtyMap(Object.fromEntries(order.items.map(item=>[item.id,String(item.quantity)])))}>Isi sesuai PO</button>
                        <a href="/shopping-list" className="text-blue-700">Periksa daftar belanja</a>
                    </div>
                )}
                <div className="border-b border-line px-5 py-3.5 flex items-center justify-between">
                    <div>
                        <h2 className="text-sm font-bold text-ink">{`Rincian Item & Timbang Aktual (${order.items.length} baris)`}</h2>
                        {canFulfill && <p id="weight-precision" className="mt-1 text-xs text-muted">
                            {isCorrection ? 'Koreksi maksimal 2 angka desimal.' : 'Draf maksimal 3 angka desimal. Pengiriman final maksimal 2 angka desimal.'}
                        </p>}
                    </div>
                    {canViewFinancials && order.invoice_number && (
                        <Badge variant="success">{`Terekap di ${order.invoice_number}`}</Badge>
                    )}
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[700px] text-left text-sm">
                        <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th className="px-4 py-3">Barang</th>
                                <th scope="col" className="px-4 py-3 text-right">Harga Jual Kontrak</th>
                                <th className="px-4 py-3 text-right">Jumlah Dipesan</th>
                                <th className="px-4 py-3 text-right w-36">Jumlah Ditimbang</th>
                                <th className="px-4 py-3">Satuan</th>
                                {canViewFinancials && <th className="px-4 py-3 text-right">Est. Biaya Satuan</th>}
                                {canViewFinancials && <th className="px-4 py-3 text-right">Estimasi PO</th>}
                                {canViewFinancials && (canFulfill || isCorrection) && <th className="px-4 py-3 text-right">{amountLabel}</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {order.items.map((item) => {
                                const effectiveQty = resolveEffectiveQty(item);
                                const qtyDiff = Math.round((effectiveQty - item.quantity) * 1000) / 1000;
                                const rowSubtotalSell = previewAmounts
                                    ? Math.round(effectiveQty * (item.unit_sell_price ?? 0) * 100) / 100
                                    : (item.subtotal_sell ?? 0);
                                return (
                                <tr key={item.id}>
                                    <td className="px-4 py-2.5">
                                        <div className="font-semibold text-ink">{item.ingredient_name || item.raw_item_name}</div>
                                        {item.sources?.map((s,i)=><p key={i} className="text-xs text-muted">Nota {s.receipt_number} · {s.quantity} {item.unit}</p>)}
                                        {canFulfill && order.status !== 'delivered' && <div className="text-xs text-slate-600">
                                            Tersedia {item.available_quantity} · Cadangan PO {item.reserved_quantity} · Kurang {Math.max(0, Number((item.quantity - (item.available_quantity ?? 0)).toFixed(3)))} {item.unit}
                                        </div>}
                                        {item.raw_item_name !== item.ingredient_name && (
                                            <div className="text-[11px] text-muted">{`Nama PO RS: ${item.raw_item_name}`}</div>
                                        )}
                                        {item.notes && (
                                            <div className="mt-0.5 inline-block rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-medium text-slate-700">
                                                {`Catatan: ${item.notes}`}
                                            </div>
                                        )}
                                        {item.has_price_discrepancy && canViewFinancials && item.po_unit_price !== null && (
                                            <div className="mt-0.5 text-[11px] font-semibold text-amber-700">
                                                {`Selisih harga PO (${formatRupiah(item.po_unit_price)}) — memakai harga kontrak`}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-4 py-2.5 text-right font-mono text-xs font-semibold text-blue-800 tabular-nums">
                                        {formatRupiah(item.unit_sell_price ?? 0)}
                                    </td>
                                    <td className="px-4 py-2.5 text-right font-mono tabular-nums">{formatDecimal(item.quantity, 3)}</td>
                                    <td className="px-4 py-2.5 text-right">
                                        {canFulfill ? (
                                            <div className="flex flex-col items-end gap-1">
                                                <input
                                                    type="number"
                                                    name="weight"
                                                    aria-describedby="weight-precision"
                                                    required
                                                    disabled={saving}
                                                    aria-label={`Jumlah timbang ${item.ingredient_name || item.raw_item_name}`}
                                                    step={isCorrection ? '0.01' : '0.001'}
                                                    min="0"
                                                    value={qtyMap[item.id] ?? String(item.quantity)}
                                                    onChange={(e) => setQtyMap((prev) => ({ ...prev, [item.id]: e.target.value }))}
                                                    className="min-h-8 w-28 focus:ring-2 focus:ring-primary rounded-lg border border-line px-2.5 py-1 text-right font-mono text-xs tabular-nums"
                                                />
                                                {Number.isFinite(qtyDiff) && qtyDiff !== 0 && (
                                                    <span className={`text-[11px] font-semibold tabular-nums ${qtyDiff > 0 ? 'text-primary' : 'text-amber-700'}`}>
                                                        {`${qtyDiff > 0 ? '+' : ''}${formatDecimal(qtyDiff, 2)} ${item.unit}`}
                                                    </span>
                                                )}
                                            </div>
                                        ) : (
                                            <span className="font-mono font-semibold tabular-nums">
                                                {item.delivered_quantity == null ? '-' : formatDecimal(item.delivered_quantity, 3)}
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-2.5 font-mono text-xs">{item.unit}</td>
                                    {canViewFinancials && (
                                        <td className="px-4 py-2.5 text-right font-mono text-xs text-muted tabular-nums">
                                            {item.is_cost_complete === false || item.unit_cost_price === null || item.unit_cost_price === undefined
                                                ? 'Belum lengkap'
                                                : formatRupiah(item.unit_cost_price)}
                                        </td>
                                    )}
                                    {canViewFinancials && <td className="px-4 py-2.5 text-right font-mono text-xs tabular-nums">{formatRupiah(orderedSubtotal(item))}</td>}
                                    {canViewFinancials && (canFulfill || isCorrection) && (
                                        <td className="px-4 py-2.5 text-right font-mono text-xs font-semibold text-ink tabular-nums">
                                            {Number.isFinite(effectiveQty) && effectiveQty >= 0 ? formatRupiah(rowSubtotalSell) : '—'}
                                        </td>
                                    )}
                                </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {weightError && <p role="alert" className="px-5 py-3 text-sm text-danger-text">{weightError}</p>}
                {canFulfill && (
                    <div className="flex flex-wrap items-center justify-end gap-2.5 border-t border-line bg-slate-50 px-5 py-3.5">
                        {order.status !== 'delivered' && (
                            <button
                                type="button"
                                onClick={(event) => {
                                    if (event.currentTarget.form?.reportValidity()) handleFulfill('preparing');
                                }}
                                disabled={saving}
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 rounded-lg border border-line bg-white px-4 py-2 text-xs font-semibold text-ink hover:bg-slate-100"
                            >
                                Simpan Draf Timbang
                            </button>
                        )}
                        <button
                            ref={reviewButton}
                            type="submit"
                            disabled={saving}
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                        >
                            <Icon name="truck" className="h-4 w-4" />
                            {saving ? 'Menyimpan...' : isCorrection ? 'Tinjau Koreksi' : 'Tinjau Hasil Timbang'}
                        </button>
                    </div>
                )}
            </form>

            <Dialog open={reviewOpen} onOpenChange={setReviewOpen}>
                <DialogContent onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    reviewButton.current?.focus();
                }}>
                    <DialogTitle>{isCorrection ? 'Konfirmasi koreksi nota' : 'Konfirmasi hasil timbang'}</DialogTitle>
                    <DialogDescription className="mt-1">
                        {order.customer_name} · {order.order_number} v{order.version}{order.nota_category && ` · ${order.nota_category}`} · {formatCompactDate(realization)}
                    </DialogDescription>
                    <div className="my-4 max-h-[40dvh] overflow-y-auto" tabIndex={0} role="region" aria-label="Perbandingan jumlah pesanan dan hasil timbang">
                        <table className="w-full text-right text-sm tabular-nums">
                            <thead className="sticky top-0 bg-slate-50 text-xs text-muted">
                                <tr><th className="py-2 text-left">Barang</th><th>PO</th><th>Aktual</th><th>Selisih</th></tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {order.items.map((item) => {
                                    const actual = resolveEffectiveQty(item);
                                    const delta = Math.round((actual - item.quantity) * 1000) / 1000;
                                    return (
                                        <tr key={item.id}>
                                            <th scope="row" className="py-2 pr-2 text-left font-medium [overflow-wrap:anywhere]">{item.ingredient_name || item.raw_item_name} ({item.unit})</th>
                                            <td>{formatDecimal(item.quantity, 3)}</td>
                                            <td className="px-2 font-semibold">{formatDecimal(actual, 3)}</td>
                                            <td className={delta ? 'font-semibold text-amber-800' : 'text-muted'}>{delta > 0 ? '+' : ''}{formatDecimal(delta, 3)}</td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    {canViewFinancials && <p className="mb-3 text-sm">Estimasi PO {formatRupiah(orderedTotal)} · {amountLabel} <strong>{formatRupiah(liveTotalSell)}</strong></p>}
                    <form onSubmit={(event) => {
                        event.preventDefault();
                        handleFulfill('delivered');
                    }}>
                        <label className="flex items-start gap-2 text-sm">
                            <input type="checkbox" required className="mt-0.5 rounded border-line text-primary focus:ring-primary" />
                            Saya sudah memeriksa hasil timbang seluruh barang.
                        </label>
                        <div className="mt-5 flex flex-wrap justify-end gap-2">
                            <DialogClose asChild><button type="button" className="px-3 py-2 text-sm font-semibold">Kembali</button></DialogClose>
                            <Button type="submit" loading={saving}>{isCorrection ? 'Konfirmasi Koreksi' : 'Konfirmasi & Tandai Terkirim'}</Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={shareOpen} onOpenChange={setShareOpen}>
                <DialogContent aria-describedby="nota-share-desc">
                    <div className="flex items-start justify-between gap-3">
                        <div className="flex items-start gap-3">
                            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-success-bg text-success-text">
                                <Icon name="check" className="h-5 w-5" />
                            </span>
                            <div>
                                <DialogTitle className="text-lg">
                                    {canViewFinancials
                                        ? 'Pengiriman Tercatat — Nota PDF Siap Dibagikan'
                                        : 'Pengiriman Tercatat — Surat Jalan Siap Dibagikan'}
                                </DialogTitle>
                                <DialogDescription id="nota-share-desc" className="mt-1">
                                    {`Pesanan ${order.order_number} untuk ${order.customer_name} sudah berstatus Terkirim. Pilih unduh PDF atau kirim langsung ke WhatsApp.`}
                                </DialogDescription>
                            </div>
                        </div>
                        <DialogClose
                            aria-label="Tutup dialog"
                            className="rounded-lg p-1.5 text-muted transition-colors hover:bg-[#F5F7FA] hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                        >
                            <Icon name="close" className="h-4 w-4" />
                        </DialogClose>
                    </div>

                    <div className="mt-4 rounded-xl border border-line bg-[#F8FAFC] p-4 text-xs">
                        <div className="grid grid-cols-2 gap-2.5">
                            <div>
                                <p className="text-muted">Nomor Nota</p>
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
                                    <p className="text-muted">Total Nota</p>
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
                                    className="inline-flex min-h-9 items-center justify-center gap-2 rounded-[20px] border border-line bg-white px-4 py-2 text-xs font-semibold text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                >
                                    <Icon name="file" className="h-4 w-4 text-primary" />
                                    <span>{canViewFinancials ? 'Unduh Nota PDF' : 'Unduh Surat Jalan PDF'}</span>
                                </a>
                            )}

                            {order.nota_pdf_url && (
                                <a
                                    href={order.nota_pdf_url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex min-h-9 items-center justify-center gap-2 rounded-[20px] border border-line bg-white px-4 py-2 text-xs font-semibold text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                >
                                    <Icon name="printer" className="h-4 w-4 text-muted" />
                                    <span>Pratinjau / Cetak PDF</span>
                                </a>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
                            <Button variant="outline" size="sm" onClick={handleCopyWhatsAppText}>
                                <Icon name="clipboard" className="h-3.5 w-3.5" />
                                <span>{copiedWa ? 'Teks WA Tersalin' : 'Salin Teks Ringkasan WA'}</span>
                            </Button>
                            <DialogClose asChild>
                                <Button variant="outline" size="sm">
                                    Tutup
                                </Button>
                            </DialogClose>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>
        </ErpLayout>
    );
}
