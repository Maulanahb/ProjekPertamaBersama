import OrderRevision from '@/Components/Forms/OrderRevision';
import { DateInput } from '@/Components/Forms/FormInputs';
import { router } from '@inertiajs/react';
import { useRef, useState, type FormEvent } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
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
        order_number: string;
        nota_number: string | null;
        nota_category?: string | null;
        sibling_orders?: {
            id: number;
            order_number: string;
            nota_number: string | null;
            nota_category: string | null;
            status: string;
        }[];
        customer_name: string;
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

export default function SupplyOrderShow({ order, corrections, canViewFinancials, canConfirm, canFulfill, fallbackLabel }: Props) {
    const meta = getSupplyOrderStatus(order.status);
    const [qtyMap, setQtyMap] = useState<Record<number, string>>(() => {
        const init: Record<number, string> = {};
        for (const item of order.items) {
            init[item.id] = String(item.delivered_quantity ?? item.quantity);
        }
        return init;
    });
    const [saving, setSaving] = useState(false);
    const [reason,setReason]=useState('');
    const [realization, setRealization] = useState(order.realization_date ?? order.today);
    const initialSnapshot = useRef(
        JSON.stringify({
            qtyMap,
            reason: '',
            realization: order.realization_date ?? order.today,
        }),
    );
    const isDirty =
        canFulfill &&
        JSON.stringify({ qtyMap, reason, realization }) !==
            initialSnapshot.current;

    const handleConfirm = () => {
        router.post(`/supply-orders/${order.id}/confirm`);
    };

    const handleFulfill = (e: FormEvent, nextStatus: 'preparing' | 'delivered') => {
        e.preventDefault();
        setSaving(true);
        router.post(
            `/supply-orders/${order.id}/fulfill`,
            {
                status: nextStatus, reason,
                realization_date: nextStatus === 'delivered' && !order.realization_date ? realization : null,
                items: order.items.map((it) => ({
                    id: it.id,
                    delivered_quantity: parseFloat(qtyMap[it.id] ?? String(it.quantity)) || 0,
                })),
            },
            { onFinish: () => setSaving(false) },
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
                        <p className="text-xs text-muted">Omzet Kontrak RS</p>
                        <p className="mt-1 text-lg font-bold text-blue-700 tabular-nums">{formatRupiah(order.total_sell_amount ?? 0)}</p>
                    </div>
                    <div className="rounded-xl border border-line bg-white p-4">
                        <p className="text-xs text-muted">Estimasi HPP (Pilot)</p>
                        <p className="mt-1 text-lg font-bold text-ink tabular-nums">
                            {order.is_cost_complete === false || order.total_cost_amount === null || order.total_cost_amount === undefined
                                ? 'Biaya belum lengkap'
                                : formatRupiah(order.total_cost_amount)}
                        </p>
                    </div>
                    <div className="rounded-xl border border-line bg-white p-4">
                        <p className="text-xs text-muted">Estimasi Laba Kotor</p>
                        <p className="mt-1 text-lg font-bold text-emerald-700 tabular-nums">
                            {order.is_cost_complete === false || order.margin_amount === null || order.margin_amount === undefined
                                ? 'Biaya belum lengkap'
                                : formatRupiah(order.margin_amount)}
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
                handleFulfill(event, 'delivered');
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
                    <h2 className="text-sm font-bold text-ink">{`Rincian Item & Timbang Aktual (${order.items.length} baris)`}</h2>
                    {canViewFinancials && order.invoice_number && (
                        <Badge variant="success">{`Terekap di ${order.invoice_number}`}</Badge>
                    )}
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[700px] text-left text-sm">
                        <thead className="border-b border-line bg-slate-50 text-xs font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th className="px-4 py-3">Barang</th>
                                <th className="px-4 py-3 text-right">Jumlah Dipesan</th>
                                <th className="px-4 py-3 text-right w-36">Jumlah Ditimbang</th>
                                <th className="px-4 py-3">Satuan</th>
                                {canViewFinancials && <th className="px-4 py-3 text-right">Harga Kontrak</th>}
                                {canViewFinancials && <th className="px-4 py-3 text-right">Est. Biaya Satuan</th>}
                                {canViewFinancials && <th className="px-4 py-3 text-right">Subtotal Jual</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {order.items.map((item) => (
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
                                    <td className="px-4 py-2.5 text-right font-mono tabular-nums">{formatDecimal(item.quantity, 3)}</td>
                                    <td className="px-4 py-2.5 text-right">
                                        {canFulfill ? (
                                            <input
                                                type="number"
                                                aria-label={`Jumlah timbang ${item.ingredient_name || item.raw_item_name}`}
                                                step="0.001"
                                                min="0"
                                                value={qtyMap[item.id] ?? String(item.quantity)}
                                                onChange={(e) => setQtyMap((prev) => ({ ...prev, [item.id]: e.target.value }))}
                                                className="min-h-8 w-28 focus:ring-2 focus:ring-primary rounded-lg border border-line px-2.5 py-1 text-right font-mono text-xs tabular-nums"
                                            />
                                        ) : (
                                            <span className="font-mono font-semibold tabular-nums">
                                                {item.delivered_quantity == null ? '-' : formatDecimal(item.delivered_quantity, 3)}
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-2.5 font-mono text-xs">{item.unit}</td>
                                    {canViewFinancials && (
                                        <td className="px-4 py-2.5 text-right font-mono text-xs tabular-nums">
                                            {formatRupiah(item.unit_sell_price ?? 0)}
                                        </td>
                                    )}
                                    {canViewFinancials && (
                                        <td className="px-4 py-2.5 text-right font-mono text-xs text-muted tabular-nums">
                                            {item.is_cost_complete === false || item.unit_cost_price === null || item.unit_cost_price === undefined
                                                ? 'Belum lengkap'
                                                : formatRupiah(item.unit_cost_price)}
                                        </td>
                                    )}
                                    {canViewFinancials && (
                                        <td className="px-4 py-2.5 text-right font-mono text-xs font-semibold text-ink tabular-nums">
                                            {formatRupiah(item.subtotal_sell ?? 0)}
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>

                {canFulfill && (
                    <div className="flex flex-wrap items-center justify-end gap-2.5 border-t border-line bg-slate-50 px-5 py-3.5">
                        {order.status !== 'delivered' && (
                            <button
                                type="button"
                                disabled={saving}
                                onClick={(e) => handleFulfill(e, 'preparing')}
                                className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 rounded-lg border border-line bg-white px-4 py-2 text-xs font-semibold text-ink hover:bg-slate-100"
                            >
                                Simpan Draf Timbang
                            </button>
                        )}
                        <button
                            type="submit"
                            disabled={saving}
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary-dark"
                        >
                            <Icon name="truck" className="h-4 w-4" />
                            {saving ? 'Menyimpan...' : order.status === 'delivered' ? 'Perbarui Timbang Aktual' : 'Simpan Timbang & Tandai Terkirim'}
                        </button>
                    </div>
                )}
            </form>
        </ErpLayout>
    );
}
