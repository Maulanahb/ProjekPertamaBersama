import { useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { FormField, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
    DialogClose,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { useFormDraft, useUnsavedChanges } from '@/lib/useFormDraft';
import { formatCompactDate, formatCompactDateTime, formatDecimal, formatRupiah } from '@/lib/units';
import type { ReceiptDetail } from '@/types/inventory';

const presets = [
    'Fisik barang belum diterima di gudang.',
    'Jenis atau jumlah barang tidak sesuai dengan surat jalan.',
    'Seluruh bahan diterima dalam kondisi rusak atau kedaluwarsa.',
    'Data draf perlu diperbaiki ulang oleh Admin.',
];

function ReasonDialog({
    receipt,
    reject = false,
    flowContext = {},
}: {
    receipt: ReceiptDetail;
    reject?: boolean;
    flowContext?: Record<string, string | number>;
}) {
    const field = reject ? 'rejection_reason' : 'cancellation_reason';
    const label = reject ? 'Tolak Penerimaan' : 'Batalkan Draf';
    const [open, setOpen] = useState(false);
    const form = useForm<Record<string, string>>({ [field]: '' });
    useUnsavedChanges(form.isDirty);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const options = {
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        };
        if (reject) {
            form.post(route('material-receipts.reject', { materialReceipt: receipt.id, ...flowContext }), options);
        } else {
            form.patch(route('material-receipts.cancel', { materialReceipt: receipt.id, ...flowContext }), options);
        }
    }

    return (
        <Dialog open={open} onOpenChange={(next) => !form.processing && setOpen(next)}>
            <DialogTrigger asChild>
                <Button variant="danger">{label}</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {`${label} ${receipt.receipt_number}?`}
                </DialogTitle>
                <DialogDescription className="mt-2">
                    {`Stok gudang tidak akan bertambah. Draf yang sudah ${reject ? 'ditolak' : 'dibatalkan'} tidak dapat dikonfirmasi lagi.`}
                </DialogDescription>
                <form className="mt-4 space-y-4" onSubmit={submit}>
                    <ErrorSummary errors={form.errors} />
                    {reject && (
                        <div className="space-y-2">
                            <p className="text-small font-medium">Pilih alasan cepat (opsional)</p>
                            {presets.map((preset) => (
                                <button
                                    key={preset}
                                    type="button"
                                    onClick={() => form.setData(field, preset)}
                                    className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 block w-full rounded-lg border border-line px-3 py-2 text-left text-small transition hover:border-primary hover:bg-primary/5"
                                >
                                    {preset}
                                </button>
                            ))}
                        </div>
                    )}
                    <FormField
                        htmlFor={field}
                        label={reject ? 'Alasan Penolakan' : 'Alasan Pembatalan (Opsional)'}
                        required={reject}
                    >
                        <TextareaInput
                            id={field}
                            name={field}
                            rows={3}
                            required={reject}
                            minLength={reject ? 5 : undefined}
                            maxLength={reject ? 1000 : 500}
                            value={form.data[field]}
                            onChange={(event) => form.setData(field, event.target.value)}
                            placeholder={
                                reject
                                    ? 'Jelaskan alasan penolakan minimal 5 karakter...'
                                    : 'Misalnya, salah memasukkan vendor atau duplikasi draf'
                            }
                        />
                    </FormField>
                    <div className="flex flex-wrap justify-end gap-2">
                        <DialogClose asChild>
                            <Button variant="outline" disabled={form.processing}>
                                Tutup
                            </Button>
                        </DialogClose>
                        <Button type="submit" variant="danger" loading={form.processing}>
                            {`Ya, ${label}`}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function WarehouseDecision({
    receipt,
    flowContext = {},
}: {
    receipt: ReceiptDetail;
    flowContext?: Record<string, string | number>;
}) {
    const [confirming, setConfirming] = useState(false);
    const form = useForm({ confirmation_notes: '' });
    const { clearDraft, notice } = useFormDraft({
        key: `material-receipt:confirm:${receipt.id}`,
        data: form.data,
        dirty: form.isDirty,
        enabled: receipt.status === 'pending_confirmation',
        restore: (saved) => {
            if (typeof saved.confirmation_notes === 'string') {
                form.setData('confirmation_notes', saved.confirmation_notes);
            }
        },
    });

    return (
        <Card className="space-y-4">
            <div>
                <h2 className="font-display text-h3 text-ink">Keputusan Petugas Gudang</h2>
                <p className="text-small text-muted">
                    Periksa kondisi fisik dan jumlah barang. Hanya bahan dalam kondisi baik yang menambah
                    saldo di Kartu Stok.
                </p>
            </div>
            {notice}
            <FormField
                htmlFor="confirmation_notes"
                label="Catatan Konfirmasi Gudang (Opsional)"
                error={form.errors.confirmation_notes}
            >
                <TextInput
                    id="confirmation_notes"
                    maxLength={1000}
                    value={form.data.confirmation_notes}
                    placeholder="Misalnya, barang diterima lengkap di rak gudang B"
                    onChange={(event) => form.setData('confirmation_notes', event.target.value)}
                />
            </FormField>
            <div className="flex flex-wrap gap-3">
                <Button onClick={() => setConfirming(true)} disabled={form.processing}>
                    <Icon name="check" className="h-4 w-4" /> Konfirmasi Penerimaan &amp; Tambah Stok
                </Button>
                <ReasonDialog receipt={receipt} reject flowContext={flowContext} />
            </div>
            <ConfirmDialog
                open={confirming}
                loading={form.processing}
                title="Konfirmasi penerimaan bahan?"
                subject={receipt.receipt_number}
                message="Jumlah bahan baik akan ditambahkan ke Kartu Stok. Draf ini akan terkunci."
                confirmLabel="Ya, Konfirmasi"
                onCancel={() => setConfirming(false)}
                onConfirm={() =>
                    form.post(route('material-receipts.confirm', { materialReceipt: receipt.id, ...flowContext }), {
                        onSuccess: () => clearDraft(),
                        onFinish: () => setConfirming(false),
                    })
                }
            />
        </Card>
    );
}

function AuditField({ label, children, time }: { label: string; children: ReactNode; time?: string | null }) {
    return (
        <div className="min-w-0">
            <dt className="text-label uppercase text-muted">{label}</dt>
            <dd className="mt-1 whitespace-pre-wrap break-words font-medium text-ink">{children ?? '-'}</dd>
            {time && <dd className="text-small text-muted">{formatCompactDateTime(time)}</dd>}
        </div>
    );
}

export default function Show({
    allocations,
    purchaseReview,
    evidenceId,
    receipt,
    canViewPrices = false,
    flowContext = {},
    backUrl,
    backLabel = 'Kembali ke Daftar',
    nextActions,
}: {
    evidenceId: number | null;
    allocations: {
        detail_id: number;
        name: string;
        quantity: number;
        unit: string;
        order_id?: number;
        order_number: string;
        order_status?: string;
        nota_category?: string | null;
        customer_name?: string | null;
    }[];
    purchaseReview: {
        source: string;
        total: number | null;
        rows: { ingredient_id: number; ingredient_name?: string | null; bought: number; short: number }[];
    } | null;
    receipt: ReceiptDetail;
    canViewPrices?: boolean;
    flowContext?: Record<string, string | number>;
    backUrl?: string;
    backLabel?: string;
    nextActions?: {
        shopping_list_url: string;
        stock_cards_url: string;
        related_order: { id: number; order_number: string; customer_name: string | null; url: string } | null;
        unallocated_good_qty: number;
    };
}) {
    const { auth, errors } = usePage().props;
    const pending = receipt.status === 'pending_confirmation';
    const confirmed = receipt.status === 'confirmed';
    const canEdit = pending && auth.permissions['material-receipts.create'];
    const canDecide = pending && auth.permissions['material-receipts.confirm'];
    const canViewPo = Boolean(auth.permissions['purchase-orders.view']);
    const showPriceColumn = canViewPrices && canViewPo;
    const resolvedBackUrl = backUrl || route('material-receipts.index');
    const backRouteName = resolvedBackUrl.includes('/shopping-list')
        ? 'shopping-list.index'
        : resolvedBackUrl.includes('/purchase-orders/')
          ? 'purchase-orders.show'
          : resolvedBackUrl.includes('/gudang/dashboard')
            ? 'gudang.dashboard'
            : resolvedBackUrl.includes('/stock-cards')
              ? 'stock-cards.index'
              : 'material-receipts.index';
    const shoppingListHref = nextActions?.shopping_list_url || '/shopping-list';
    const stockCardsHref = nextActions?.stock_cards_url || route('stock-cards.index');
    const relatedOrder = nextActions?.related_order ?? null;
    const unallocatedGoodQty = nextActions?.unallocated_good_qty ?? 0;

    // Satu CTA utama pasca konfirmasi: terkait pesanan -> Timbang / Alokasi Belanja; dari daftar umum -> Belanja (Admin) atau Kartu Stok (Gudang) tanpa mengarang kaitan.
    const confirmedPrimaryKey: 'order' | 'shopping' | 'stock' | null = (() => {
        if (!confirmed) return null;
        if (canViewPrices) {
            if (relatedOrder && unallocatedGoodQty <= 0) return 'order';
            if (unallocatedGoodQty > 0) return 'shopping';
            if (relatedOrder) return 'order';
            return 'stock';
        }
        if (relatedOrder) return 'order';
        return 'stock';
    })();

    const editButton = (
        <Button
            variant="outline"
            routeName="material-receipts.edit"
            href={route('material-receipts.edit', { materialReceipt: receipt.id, ...flowContext })}
        >
            Ubah Draf
        </Button>
    );

    return (
        <ErpLayout title={receipt.receipt_number}>
            <nav
                aria-label="Navigasi lokasi"
                className="mb-2 flex flex-wrap items-center gap-2 text-small text-muted"
            >
                Pengadaan &amp; Stok <Icon name="chevron-right" className="h-3 w-3" />
                <AppLink
                    routeName="material-receipts.index"
                    href={route('material-receipts.index')}
                    className="hover:text-primary"
                >
                    Pembelian &amp; Penerimaan
                </AppLink>
                <Icon name="chevron-right" className="h-3 w-3" /> {receipt.receipt_number}
            </nav>
            <PageHeader
                title={receipt.receipt_number}
                subtitle="Rincian penerimaan bahan baku, status konfirmasi gudang, dan jejak audit."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant={receipt.status_variant}>{receipt.status_label}</Badge>
                        <Button
                            variant="outline"
                            routeName={backRouteName}
                            href={resolvedBackUrl}
                        >
                            <Icon name="arrow-left" className="h-4 w-4" />
                            <span>{backLabel}</span>
                        </Button>
                        {canEdit && editButton}
                        {confirmed && relatedOrder && (
                            <Button
                                variant={confirmedPrimaryKey === 'order' ? 'primary' : 'outline'}
                                routeName="supply-orders.show"
                                href={relatedOrder.url}
                            >
                                <span>{`Lanjut Timbang ${relatedOrder.order_number}`}</span>
                                {confirmedPrimaryKey === 'order' && <Icon name="arrow-right" className="h-4 w-4" />}
                            </Button>
                        )}
                        {confirmed && (
                            <Button
                                variant={confirmedPrimaryKey === 'shopping' ? 'primary' : 'outline'}
                                routeName="shopping-list.index"
                                href={shoppingListHref}
                            >
                                <span>{canViewPrices ? 'Alokasikan di Daftar Belanja' : 'Daftar Belanja'}</span>
                                {confirmedPrimaryKey === 'shopping' && <Icon name="arrow-right" className="h-4 w-4" />}
                            </Button>
                        )}
                        <Button
                            variant={confirmedPrimaryKey === 'stock' ? 'primary' : 'outline'}
                            routeName="stock-cards.index"
                            href={stockCardsHref}
                        >
                            <span>{confirmedPrimaryKey === 'stock' ? 'Cek Kartu Stok' : 'Kartu Stok'}</span>
                            {confirmedPrimaryKey === 'stock' && <Icon name="arrow-right" className="h-4 w-4" />}
                        </Button>
                        {confirmed && !canViewPrices && !relatedOrder && (
                            <Button
                                variant="outline"
                                routeName="supply-orders.index"
                                href="/supply-orders?tab=timbang"
                            >
                                Antrean Timbang
                            </Button>
                        )}
                    </div>
                }
            />
            <div className="space-y-5">
                <FlashAlert />
                <ErrorSummary errors={errors} />
                {(evidenceId || purchaseReview) && (
                    <Card className="space-y-2 text-sm">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-display text-h3 text-ink">
                                {purchaseReview
                                    ? `Ringkasan Pembelian · ${purchaseReview.source === 'document' ? 'Dokumen Nota' : 'Input Manual'}`
                                    : 'Bukti Nota Pembelian'}
                            </h2>
                            {evidenceId && (
                                <a
                                    href={`/operational-evidence/${evidenceId}`}
                                    className="inline-flex min-h-8 items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1 text-xs font-semibold text-primary hover:bg-primary/5"
                                >
                                    <Icon name="file" className="h-3.5 w-3.5" />
                                    Unduh Bukti Nota Asli
                                </a>
                            )}
                        </div>
                        {purchaseReview && (
                            <div className="space-y-1 text-xs text-muted">
                                {purchaseReview.total != null && (
                                    <p className="font-semibold text-ink tabular-nums">
                                        {`Total nota tercatat: ${formatRupiah(Number(purchaseReview.total))}`}
                                    </p>
                                )}
                                {purchaseReview.rows.map((r, i) => (
                                    <p key={i} className="tabular-nums">
                                        {`${r.ingredient_name || `Bahan #${r.ingredient_id}`} · Dibeli ${formatDecimal(r.bought, 3)} · Kurang ${formatDecimal(r.short, 3)}`}
                                    </p>
                                ))}
                            </div>
                        )}
                    </Card>
                )}
                {allocations.length > 0 && (
                    <Card className="space-y-2 text-sm">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="font-display text-h3 text-ink">{`Alokasi ke Pesanan RS (${allocations.length})`}</h2>
                            <AppLink
                                href={shoppingListHref}
                                routeName="shopping-list.index"
                                className="text-xs font-semibold text-primary hover:underline"
                            >
                                Kelola di Daftar Belanja
                            </AppLink>
                        </div>
                        <ul className="divide-y divide-line text-xs">
                            {allocations.map((a, i) => (
                                <li key={i} className="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {a.order_id ? (
                                            <AppLink
                                                href={route('supply-orders.show', {
                                                    supplyOrder: a.order_id,
                                                    from: 'material-receipt',
                                                    receipt_id: receipt.id,
                                                })}
                                                routeName="supply-orders.show"
                                                className="font-semibold text-primary hover:underline"
                                            >
                                                {a.order_number}
                                            </AppLink>
                                        ) : (
                                            <span className="font-semibold text-ink">{a.order_number}</span>
                                        )}
                                        {a.customer_name && <span className="text-muted">· {a.customer_name}</span>}
                                        {a.nota_category && <Badge variant="info">{a.nota_category}</Badge>}
                                    </div>
                                    <span className="font-medium text-ink tabular-nums">
                                        {`${a.name} · ${formatDecimal(Number(a.quantity), 3)} ${a.unit}`}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
                {pending && (
                    <div className="flex items-start gap-3 rounded-input bg-warning-bg p-4 text-small text-warning-text">
                        <Icon name="clock" className="h-5 w-5 shrink-0" />
                        <div>
                            <strong>Menunggu Konfirmasi Petugas Gudang</strong>
                            <p>
                                Stok bahan baku dan Kartu Stok belum bertambah sampai Gudang mengonfirmasi
                                penerimaan fisik.
                            </p>
                        </div>
                    </div>
                )}
                {receipt.status === 'rejected' && (
                    <div className="rounded-input bg-danger-bg p-4 text-small text-danger-text">
                        <strong>Ditolak oleh Gudang</strong>
                        <p className="whitespace-pre-wrap break-words">{receipt.rejection_reason ?? '-'}</p>
                        <p>Stok gudang tidak bertambah dan penerimaan ini sudah terkunci.</p>
                    </div>
                )}
                {receipt.status === 'cancelled' && (
                    <div className="rounded-input border border-line bg-slate-50 p-4 text-small">
                        <strong>Draf Dibatalkan</strong>
                        <p className="whitespace-pre-wrap break-words">{receipt.cancellation_reason}</p>
                    </div>
                )}
                <Card>
                    <h2 className="mb-4 font-display text-h3 text-ink">Informasi Penerimaan &amp; Audit</h2>
                    <dl className="grid gap-5 text-body sm:grid-cols-2 lg:grid-cols-3">
                        <AuditField label="Tanggal Penerimaan">{formatCompactDate(receipt.receipt_date)}</AuditField>
                        <AuditField label="Referensi Pembelian Vendor">
                            {receipt.purchase_order_id && receipt.po_number && canViewPo ? (
                                <AppLink
                                    className="text-primary hover:underline"
                                    routeName="purchase-orders.show"
                                    href={route('purchase-orders.show', {
                                        purchaseOrder: receipt.purchase_order_id,
                                        from: 'material-receipt',
                                        receipt_id: receipt.id,
                                    })}
                                >
                                    {receipt.po_number}
                                </AppLink>
                            ) : (
                                (receipt.po_number ?? 'Pembelian Langsung (Tanpa Pembelian Vendor)')
                            )}
                        </AuditField>
                        <AuditField label="Vendor">
                            {receipt.supplier_name ?? 'Pembelian Langsung / Umum'}
                        </AuditField>
                        <AuditField label="Diinput Oleh (Admin)">{receipt.creator_name}</AuditField>
                        {receipt.status === 'confirmed' && (
                            <AuditField label="Dikonfirmasi Oleh (Gudang)" time={receipt.confirmed_at}>
                                {receipt.confirmer_name ?? receipt.receiver_name}
                            </AuditField>
                        )}
                        {receipt.status === 'rejected' && (
                            <AuditField label="Ditolak Oleh (Gudang)" time={receipt.rejected_at}>
                                {receipt.rejecter_name}
                            </AuditField>
                        )}
                        {receipt.status === 'cancelled' && (
                            <AuditField label="Dibatalkan Oleh" time={receipt.cancelled_at}>
                                {receipt.canceller_name}
                            </AuditField>
                        )}
                        {canViewPrices && receipt.notes && <AuditField label="Catatan Penerimaan">{receipt.notes}</AuditField>}
                        {receipt.confirmation_notes && (
                            <AuditField label="Catatan Konfirmasi Gudang">
                                {receipt.confirmation_notes}
                            </AuditField>
                        )}
                    </dl>
                </Card>
                <Card padding={false} className="overflow-hidden">
                    <div className="flex flex-wrap items-center justify-between gap-2 p-5">
                        <h2 className="font-display text-h3 text-ink">Barang &amp; Jumlah di Nota</h2>
                        <span className="text-xs font-semibold text-muted">{`${receipt.details.length} baris`}</span>
                    </div>
                    <div tabIndex={0} role="region" aria-label="Rincian bahan baku" className="table-region">
                        <table className="min-w-full text-left text-body [&_td]:px-5 [&_td]:py-4 [&_th]:px-5 [&_th]:py-3">
                            <thead className="whitespace-nowrap bg-primary/5 text-label uppercase text-muted">
                                <tr>
                                    <th scope="col">Bahan Baku</th>
                                    <th scope="col" className="text-right">
                                        Jumlah
                                    </th>
                                    <th scope="col">Kondisi</th>
                                    {showPriceColumn && (
                                        <th scope="col" className="text-right">
                                            Harga Satuan
                                        </th>
                                    )}
                                    <th scope="col">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {receipt.details.map((item) => (
                                    <tr key={item.id}>
                                        <td className="font-medium">{item.ingredient_name}</td>
                                        <td className="whitespace-nowrap text-right tabular-nums">
                                            {formatDecimal(item.quantity, 3)} {item.unit}
                                            {item.accepted && receipt.status==='confirmed' && <p className="text-xs text-muted">
                                                Belum dialokasikan {formatDecimal((item.quantity-allocations.filter(a=>a.detail_id===item.id).reduce((n,a)=>n+Number(a.quantity),0)), 3)} {item.unit}
                                            </p>}
                                        </td>
                                        <td>
                                            <Badge variant={item.accepted ? 'success' : 'danger'}>
                                                {item.condition_label}
                                            </Badge>
                                        </td>
                                        {showPriceColumn && (
                                            <td className="whitespace-nowrap text-right tabular-nums">
                                                {item.unit_price == null ? '-' : formatRupiah(item.unit_price)}
                                            </td>
                                        )}
                                        <td className="whitespace-pre-wrap text-small text-muted">
                                            {(canViewPrices && item.notes) ||
                                                (item.accepted
                                                    ? 'Layak masuk stok gudang'
                                                    : 'Tidak menambah stok gudang')}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
                {canDecide && <WarehouseDecision receipt={receipt} flowContext={flowContext} />}
                {canEdit && (
                    <Card className="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <h2 className="font-display text-h3 text-ink">
                                Kelola Draf Sebelum Dikonfirmasi
                            </h2>
                            <p className="text-small text-muted">
                                Admin dapat mengedit atau membatalkan draf selama Gudang belum
                                mengonfirmasinya.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-3">
                            {editButton}
                            <ReasonDialog receipt={receipt} flowContext={flowContext} />
                        </div>
                    </Card>
                )}
            </div>
        </ErpLayout>
    );
}
