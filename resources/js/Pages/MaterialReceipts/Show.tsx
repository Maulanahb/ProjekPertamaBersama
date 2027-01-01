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

function ReasonDialog({ receipt, reject = false }: { receipt: ReceiptDetail; reject?: boolean }) {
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
            form.post(route('material-receipts.reject', receipt.id), options);
        } else {
            form.patch(route('material-receipts.cancel', receipt.id), options);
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

function WarehouseDecision({ receipt }: { receipt: ReceiptDetail }) {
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
                <ReasonDialog receipt={receipt} reject />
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
                    form.post(route('material-receipts.confirm', receipt.id), {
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
    allocations = [],
    purchaseReview = null,
    evidenceId = null,
    receipt,
    canViewPrices = false,
}: {
    evidenceId?: number | null;
    allocations?: {detail_id:number;name:string;quantity:number;unit:string;order_number:string}[];
    purchaseReview?: {source:string;total:number|null;rows:{ingredient_id:number;bought:number;short:number}[]}|null;
    receipt: ReceiptDetail;
    canViewPrices?: boolean;
}) {
    const { auth, errors } = usePage().props;
    const pending = receipt.status === 'pending_confirmation';
    const canEdit = pending && Boolean(auth.permissions['material-receipts.edit']);
    const canDecide = pending && Boolean(auth.permissions['material-receipts.confirm']);
    const canViewPo = Boolean(auth.permissions['purchase-orders.view']);
    const showPrices = canViewPrices && Boolean(auth.permissions['ingredients.buy_price.view']);
    const showPriceColumn = showPrices && canViewPo;
    const editButton = (
        <Button
            variant="outline"
            routeName="material-receipts.edit"
            href={route('material-receipts.edit', receipt.id)}
        >
            Ubah Draf
        </Button>
    );

    return (
        <ErpLayout title={receipt.receipt_number}>
            {evidenceId && <a href={'/operational-evidence/'+evidenceId} className="text-blue-700 underline">Unduh bukti nota asli</a>}
            {purchaseReview && <Card className="mb-3 text-sm">
                <h2 className="font-semibold">Pembelian · {purchaseReview.source==='document'?'Dokumen':'Manual'}</h2>
                {showPrices && purchaseReview.total!=null && <p>Total nota Rp {Number(purchaseReview.total).toLocaleString('id-ID')}</p>}
                {purchaseReview.rows.map((r,i)=><p key={i}>Bahan #{r.ingredient_id} · Dibeli {r.bought} · Kurang {r.short}</p>)}
            </Card>}
            {allocations.length>0 && <Card className="mb-3 text-sm">
                <h2 className="font-semibold">Alokasi PO</h2>
                {allocations.map((a,i)=><p key={i}>{a.order_number} · {a.name} · {a.quantity} {a.unit}</p>)}
            </Card>}
            <nav
                aria-label="Navigasi lokasi"
                className="mb-2 flex flex-wrap items-center gap-2 text-small text-muted"
            >
                Pengadaan &amp; Penerimaan <Icon name="chevron-right" className="h-3 w-3" />
                <AppLink
                    routeName="material-receipts.index"
                    href={route('material-receipts.index')}
                    className="hover:text-primary"
                >
                    Penerimaan Bahan
                </AppLink>
                <Icon name="chevron-right" className="h-3 w-3" /> {receipt.receipt_number}
            </nav>
            <PageHeader
                title={receipt.receipt_number}
                subtitle="Rincian penerimaan bahan baku, status konfirmasi gudang, dan jejak audit."
                actions={
                    <div className="flex flex-wrap items-center gap-3">
                        <Badge variant={receipt.status_variant}>{receipt.status_label}</Badge>
                        {canEdit && editButton}
                        <Button
                            variant="outline"
                            routeName="material-receipts.index"
                            href={route('material-receipts.index')}
                        >
                            Kembali ke Daftar
                        </Button>
                    </div>
                }
            />
            <div className="space-y-5">
                <FlashAlert />
                <ErrorSummary errors={errors} />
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
                        <AuditField label="Referensi Pesanan Pembelian (PO)">
                            {receipt.purchase_order_id && receipt.po_number && canViewPo ? (
                                <AppLink
                                    className="text-primary hover:underline"
                                    routeName="purchase-orders.show"
                                    href={route('purchase-orders.show', receipt.purchase_order_id)}
                                >
                                    {receipt.po_number}
                                </AppLink>
                            ) : (
                                (receipt.po_number ?? 'Penerimaan Langsung (Tanpa PO)')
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
                        {showPrices && receipt.notes && <AuditField label="Catatan Penerimaan">{receipt.notes}</AuditField>}
                        {receipt.confirmation_notes && (
                            <AuditField label="Catatan Konfirmasi Gudang">
                                {receipt.confirmation_notes}
                            </AuditField>
                        )}
                    </dl>
                </Card>
                <Card padding={false} className="overflow-hidden">
                    <h2 className="p-5 font-display text-h3 text-ink">Rincian Bahan Baku</h2>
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
                                                {item.unit_price === null ? '-' : formatRupiah(item.unit_price)}
                                            </td>
                                        )}
                                        <td className="whitespace-pre-wrap text-small text-muted">
                                            {(showPrices && item.notes) ||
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
                {canDecide && <WarehouseDecision receipt={receipt} />}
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
                            <ReasonDialog receipt={receipt} />
                        </div>
                    </Card>
                )}
            </div>
        </ErpLayout>
    );
}
