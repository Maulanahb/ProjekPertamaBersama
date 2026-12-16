import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatRupiah } from '@/lib/units';
import type {
    CateringOrderShowProps,
    CateringOrderStatus,
} from '@/types/orders';

const STATUS_BADGE: Record<CateringOrderStatus, [string, string]> = {
    pending: [
        'bg-amber-50 text-amber-800 border border-amber-200',
        'bg-amber-500',
    ],
    confirmed: [
        'bg-info-bg text-info-text border border-info-text/20',
        'bg-info-text',
    ],
    processing: ['bg-primary text-white', 'bg-white'],
    delivered: [
        'bg-success-bg text-success-text border border-success-text/20',
        'bg-success-text',
    ],
    cancelled: [
        'bg-danger-bg text-danger-text border border-danger-text/20',
        'bg-danger-text',
    ],
};

const NEXT_STEP: Partial<
    Record<CateringOrderStatus, { status: CateringOrderStatus; label: string }>
> = {
    pending: { status: 'confirmed', label: 'Konfirmasi' },
    confirmed: { status: 'processing', label: 'Proses' },
    processing: { status: 'delivered', label: 'Selesai' },
};

const INVOICE_PRINT_CSS = `
.invoice-sheet{width:100%;max-width:190mm;margin:0 auto;padding:0;color:#202938;background:#fff;font-family:Arial,Helvetica,sans-serif;font-size:10pt}
.invoice-header{display:flex;justify-content:space-between;gap:20px;padding:22px 24px;background:#485d80;color:#fff}
.invoice-company .invoice-brand-title{margin:0;font-size:23pt;font-weight:700;letter-spacing:.5px}
.invoice-company p{margin:3px 0;font-size:11pt;font-weight:600}
.invoice-company span{display:block;margin-top:14px;font-size:9pt;color:#e5eaf2}
.invoice-title{min-width:210px;text-align:right}
.invoice-title h2{margin:0;font-size:31pt;font-weight:700;line-height:1.1}
.invoice-title>strong{display:block;margin:5px 0 12px;font-size:12pt}
.invoice-date{display:flex;flex-direction:column;margin-top:5px;font-size:8.5pt}
.invoice-date span{color:#dce5f0}
.invoice-accent{height:9px;background:#b6d7df}
.invoice-info{display:flex;justify-content:space-between;gap:25px;padding:25px 8px}
.invoice-label{display:block;margin-bottom:7px;font-size:8pt;font-weight:700;color:#596579}
.invoice-customer h3{margin:0 0 6px;font-size:15pt;font-weight:700}
.invoice-customer p{margin:3px 0;font-size:9pt;line-height:1.4}
.invoice-amount{min-width:220px;text-align:right}
.invoice-amount strong{display:block;color:#485d80;font-size:23pt;font-weight:700}
.invoice-status{display:block;margin-top:6px;color:#596579;font-size:8.5pt}
.invoice-table{width:100%;border-collapse:collapse;margin-top:5px;font-size:9pt}
.invoice-table thead{background:#485d80;color:#fff}
.invoice-table th{padding:10px;text-align:right;font-weight:600;white-space:nowrap}
.invoice-table th:first-child,.invoice-table td:first-child{text-align:left}
.invoice-table td{padding:12px 10px;text-align:right;vertical-align:top;border-bottom:1px solid #e3e7ed}
.invoice-table tbody tr:nth-child(even){background:#f2f4f7}
.invoice-table td strong{display:block;font-size:9.5pt}
.invoice-table td small{display:block;margin-top:3px;color:#687386;font-size:8pt}
.invoice-item-total{font-weight:700}
.invoice-bottom{display:flex;justify-content:space-between;align-items:flex-start;gap:20px;margin-top:28px;padding:18px 8px 0;border-top:2px solid #485d80}
.invoice-notes{max-width:105mm}
.invoice-notes strong{display:block;margin-bottom:6px;font-size:10pt}
.invoice-notes p{margin:0;font-size:8.5pt;line-height:1.5;white-space:pre-line}
.invoice-total{width:65mm;background:#485d80;color:#fff}
.invoice-total>div{display:flex;justify-content:space-between;gap:10px;padding:9px 10px;font-size:9pt}
.invoice-grand-total{border-top:1px solid rgba(255,255,255,.4);font-weight:700}
.invoice-footer{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;margin-top:40px;padding:0 8px}
.invoice-thanks{text-align:right}
.invoice-thanks h3{margin:0;font-size:15pt;font-weight:700}
.invoice-thanks p{margin-top:4px;font-size:9pt;font-style:italic;color:#596579}
.invoice-signature{min-width:55mm;text-align:center}
.invoice-signature span,.invoice-signature strong{display:block;font-size:9pt}
.signature-space{height:45px;border-bottom:1px solid #485d80;margin-bottom:6px}
@page{size:A4 portrait;margin:12mm}
@media print{
  html,body{width:100%!important;min-height:0!important;margin:0!important;padding:0!important;background:#fff!important;color:#202938!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
  body *{visibility:hidden!important}
  .print-only,.print-only *{visibility:visible!important}
  .print-only{display:block!important;position:absolute!important;top:0!important;left:0!important;width:100%!important;margin:0!important;padding:0!important;background:#fff!important}
  .invoice-sheet{width:100%!important;max-width:none!important}
  .invoice-header,.invoice-info,.invoice-table tr,.invoice-bottom,.invoice-footer{break-inside:avoid;page-break-inside:avoid}
}
`;

export default function Show({
    order,
    materialReadiness,
    dailyCapacity,
}: CateringOrderShowProps) {
    const { auth, errors } = usePage().props;
    const isAdmin = Boolean(auth.permissions['catering-orders.manage']);
    const canCreatePlan =
        auth.user?.role === 'admin' || auth.user?.role === 'produksi';

    const [invoiceOpen, setInvoiceOpen] = useState(false);
    const [confirmMode, setConfirmMode] = useState<'next' | 'cancel' | null>(
        null,
    );
    const [updating, setUpdating] = useState(false);

    const badge = STATUS_BADGE[order.status] ?? [
        'bg-gray-100 text-gray-600',
        'bg-gray-400',
    ];
    const next = NEXT_STEP[order.status];
    const isOrderLocked =
        order.status === 'delivered' || order.status === 'cancelled';
    const processingBlocked = Boolean(
        next && next.status === 'processing' && !materialReadiness?.ready,
    );

    const handleConfirmStatus = () => {
        if (!confirmMode || updating) {
            return;
        }
        const targetStatus =
            confirmMode === 'cancel' ? 'cancelled' : next?.status;
        if (!targetStatus) {
            return;
        }
        setUpdating(true);
        router.patch(
            route('catering-orders.update-status', order.id),
            { status: targetStatus },
            {
                preserveScroll: true,
                onFinish: () => {
                    setUpdating(false);
                    setConfirmMode(null);
                },
            },
        );
    };

    const statusOrCapacityError = errors.capacity || errors.status;

    return (
        <ErpLayout title={`Detail Pesanan ${order.order_number}`}>
            <style>{INVOICE_PRINT_CSS}</style>

            <div className="no-print mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
                    >
                        <AppLink
                            href={route('catering-orders.index')}
                            routeName="catering-orders.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar Pesanan
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Detail Pesanan</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            {order.order_number}
                        </h1>
                        <span
                            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-small font-medium ${badge[0]}`}
                        >
                            <span
                                className={`h-1.5 w-1.5 rounded-full ${badge[1]}`}
                            />
                            {order.status_label}
                        </span>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <AppLink
                        href={route('catering-orders.index')}
                        routeName="catering-orders.index"
                        className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                    >
                        <Icon name="arrow-left" className="h-4 w-4" />
                        Kembali ke Daftar
                    </AppLink>

                    {isAdmin && (
                        <Button
                            href={route('catering-orders.create')}
                            routeName="catering-orders.create"
                        >
                            <Icon name="plus" className="h-4 w-4" />
                            Buat Pesanan Baru
                        </Button>
                    )}
                </div>
            </div>

            <div className="no-print space-y-6">
                <FlashAlert />

                {statusOrCapacityError && (
                    <div
                        className="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body font-medium text-danger-text"
                        role="alert"
                    >
                        {statusOrCapacityError}
                    </div>
                )}

                {order.status === 'pending' &&
                    dailyCapacity?.exceeds &&
                    isAdmin && (
                        <div
                            className="rounded-input border border-amber-200 bg-amber-50 p-4 text-body text-amber-900"
                            role="status"
                        >
                            <p className="font-semibold">
                                Peringatan Kapasitas Produksi Harian Penuh
                            </p>
                            <p className="mt-0.5 text-small text-amber-800">
                                {dailyCapacity.message}
                            </p>
                        </div>
                    )}

                {processingBlocked && isAdmin && (
                    <div
                        className="rounded-input border border-amber-200 bg-amber-50 p-4 text-body text-amber-900"
                        role="status"
                    >
                        <p className="font-semibold">
                            Menunggu Pemenuhan Bahan Baku dari Gudang
                        </p>
                        <p className="mt-0.5 text-small text-amber-800">
                            {materialReadiness.reason}
                        </p>
                    </div>
                )}

                <Card className="w-full sm:p-8">
                    <div className="flex flex-col gap-3 border-b border-line pb-4 md:flex-row md:items-center md:justify-between">
                        <p className="text-small text-muted">
                            Dibuat pada{' '}
                            <span className="font-medium text-ink">
                                {order.created_at_formatted ?? '-'}
                            </span>
                        </p>

                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={() => setInvoiceOpen(true)}
                                className="inline-flex items-center gap-1.5 rounded-input border border-line bg-white px-3 py-1.5 text-small font-medium text-ink shadow-sm transition hover:border-primary/30 hover:bg-primary/5"
                            >
                                <Icon
                                    name="eye"
                                    className="h-4 w-4 text-muted"
                                />
                                <span>Lihat Ringkasan Invoice</span>
                            </button>

                            <button
                                type="button"
                                onClick={() => window.print()}
                                className="inline-flex items-center gap-1.5 rounded-input border border-primary/30 bg-primary/5 px-3 py-1.5 text-small font-medium text-primary shadow-sm transition hover:bg-primary/10"
                            >
                                <Icon name="printer" className="h-4 w-4" />
                                <span>Cetak Invoice</span>
                            </button>

                            {isAdmin && (
                                <>
                                    {!isOrderLocked && (
                                        <AppLink
                                            href={route(
                                                'catering-orders.edit',
                                                order.id,
                                            )}
                                            routeName="catering-orders.edit"
                                            className="inline-flex items-center gap-1.5 rounded-input border border-line bg-white px-3 py-1.5 text-small font-medium text-ink shadow-sm transition hover:bg-primary/5"
                                        >
                                            <Icon
                                                name="pencil"
                                                className="h-3.5 w-3.5 text-muted"
                                            />
                                            <span>Edit Pesanan</span>
                                        </AppLink>
                                    )}

                                    {next &&
                                        (processingBlocked ? (
                                            <button
                                                type="button"
                                                disabled
                                                title={materialReadiness.reason}
                                                className="inline-flex cursor-not-allowed items-center gap-1.5 rounded-input bg-slate-200 px-3.5 py-1.5 text-small font-medium text-slate-500"
                                            >
                                                <Icon
                                                    name="lock"
                                                    className="h-4 w-4"
                                                />
                                                <span>
                                                    {next.label} (Bahan Belum
                                                    Siap)
                                                </span>
                                            </button>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setConfirmMode('next')
                                                }
                                                className="inline-flex items-center gap-1.5 rounded-input bg-primary px-3.5 py-1.5 text-small font-medium text-white shadow-sm transition hover:bg-primary-dark"
                                            >
                                                <Icon
                                                    name="check"
                                                    className="h-4 w-4"
                                                />
                                                <span>{next.label}</span>
                                            </button>
                                        ))}

                                    {!isOrderLocked ? (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setConfirmMode('cancel')
                                            }
                                            className="inline-flex items-center gap-1.5 rounded-input border border-danger-text/20 bg-danger-bg/50 px-3 py-1.5 text-small font-medium text-danger-text shadow-sm transition hover:bg-danger-bg"
                                        >
                                            <span>Batalkan Pesanan</span>
                                        </button>
                                    ) : (
                                        <span className="inline-flex items-center rounded-input bg-slate-100 px-3 py-1.5 text-small text-muted">
                                            {order.status === 'delivered'
                                                ? 'Pesanan selesai (terkunci)'
                                                : 'Pesanan telah dibatalkan (terkunci)'}
                                        </span>
                                    )}
                                </>
                            )}
                        </div>
                    </div>

                    <dl className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Nama Pelanggan / Institusi
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.customer?.name ?? '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                No. Telepon / WhatsApp
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.customer?.phone ?? '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Alamat Email
                            </dt>
                            <dd className="mt-1.5 break-all text-body font-medium text-ink">
                                {order.customer?.email || '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Status Pelanggan
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.customer?.is_active
                                    ? 'Aktif'
                                    : 'Nonaktif'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                            <dt className="text-label uppercase text-muted">
                                Alamat Penerimaan / Acara Lengkap
                            </dt>
                            <dd className="mt-1.5 whitespace-pre-line text-body font-medium text-ink">
                                {order.customer?.address ??
                                    'Belum ada alamat penerimaan / acara terdaftar'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Tanggal Diterima / Acara
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.delivery_date_formatted ?? '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Tanggal Pemesanan
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.order_date_formatted ?? '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Petugas Input
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.creator_name}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Terakhir Diperbarui
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.updated_at_formatted ?? '-'}
                            </dd>
                        </div>

                        {order.backdate_reason && (
                            <div className="rounded-input border border-amber-200 bg-amber-50/70 p-4 md:col-span-2">
                                <dt className="text-label uppercase text-amber-900">
                                    Alasan Pencatatan Mundur (Audit Backdate)
                                </dt>
                                <dd className="mt-1.5 whitespace-pre-line text-body font-medium text-amber-950">
                                    {order.backdate_reason}
                                </dd>
                            </div>
                        )}

                        <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                            <dt className="text-label uppercase text-muted">
                                Catatan Khusus Pesanan
                            </dt>
                            <dd className="mt-1.5 whitespace-pre-line text-body font-medium text-ink">
                                {order.notes ||
                                    'Tidak ada catatan khusus untuk pesanan katering ini.'}
                            </dd>
                        </div>

                        {(order.production_plans.length > 0 ||
                            order.status === 'confirmed' ||
                            order.status === 'processing') && (
                            <div className="rounded-input border border-primary/20 bg-primary/5 p-4 md:col-span-2">
                                <dt className="text-label uppercase text-muted">
                                    Rencana Produksi Dapur
                                </dt>
                                <dd className="mt-1.5 flex flex-wrap items-center gap-3 text-body font-medium text-ink">
                                    {order.production_plans.map((plan) => (
                                        <AppLink
                                            key={plan.id}
                                            href={route(
                                                'production-plans.show',
                                                plan.id,
                                            )}
                                            routeName="production-plans.show"
                                            className="inline-flex items-center gap-1.5 rounded-full border border-primary/30 bg-white px-3 py-1 text-small font-semibold text-primary hover:bg-primary/5"
                                        >
                                            <span>{plan.plan_number}</span>
                                            {plan.production_date_formatted && (
                                                <span className="text-muted">
                                                    (
                                                    {
                                                        plan.production_date_formatted
                                                    }
                                                    )
                                                </span>
                                            )}
                                        </AppLink>
                                    ))}

                                    {order.production_plans.length === 0 &&
                                        (canCreatePlan ? (
                                            <AppLink
                                                href={route(
                                                    'production-plans.create',
                                                    {
                                                        catering_order_id:
                                                            order.id,
                                                    },
                                                )}
                                                routeName="production-plans.create"
                                                className="inline-flex items-center gap-1.5 rounded-input bg-primary px-3 py-1.5 text-small font-semibold text-white transition hover:bg-primary-dark"
                                            >
                                                + Buat Rencana Produksi dari
                                                Pesanan Ini
                                            </AppLink>
                                        ) : (
                                            <span className="text-small text-muted">
                                                Belum dijadwalkan ke Rencana
                                                Produksi.
                                            </span>
                                        ))}
                                </dd>
                            </div>
                        )}
                    </dl>
                </Card>

                <Card padding={false} className="overflow-hidden">
                    <div className="flex flex-col gap-2 border-b border-line px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="text-lg font-semibold text-ink">
                                Rincian Menu Hidangan yang Dipesan
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Kuantitas porsi, harga satuan, dan subtotal
                                masing-masing hidangan.
                            </p>
                        </div>
                        <span className="text-small text-muted">
                            Total{' '}
                            <span className="font-medium text-ink">
                                {order.details.length}
                            </span>{' '}
                            jenis menu
                        </span>
                    </div>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Rincian menu pesanan katering"
                        className="overflow-x-auto"
                    >
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <th
                                        scope="col"
                                        className="w-12 px-6 py-3.5 text-center text-label uppercase text-muted"
                                    >
                                        #
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Menu Hidangan
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Jumlah Porsi
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Harga Satuan
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Subtotal
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {order.details.length > 0 ? (
                                    order.details.map((detail, idx) => (
                                        <tr
                                            key={detail.id}
                                            className="transition hover:bg-primary/5"
                                        >
                                            <td className="px-6 py-4 text-center text-small text-muted">
                                                {idx + 1}
                                            </td>
                                            <td className="px-6 py-4">
                                                <div className="font-medium text-ink">
                                                    {detail.product_name}
                                                </div>
                                                {detail.notes && (
                                                    <div className="text-small text-muted">
                                                        Catatan: {detail.notes}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-4 tabular-nums text-ink">
                                                {detail.quantity}{' '}
                                                {detail.product_unit}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-4 text-right tabular-nums text-ink">
                                                {formatRupiah(
                                                    detail.unit_price,
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-4 text-right font-medium tabular-nums text-ink">
                                                {formatRupiah(detail.subtotal)}
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-6 py-8 text-center text-muted"
                                        >
                                            Belum ada rincian item menu untuk
                                            pesanan ini.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                            <tfoot className="border-t border-line bg-primary/5">
                                <tr>
                                    <td
                                        colSpan={2}
                                        className="px-6 py-4 text-label uppercase text-muted"
                                    >
                                        Total Akumulasi Porsi
                                    </td>
                                    <td className="px-6 py-4 font-medium tabular-nums text-ink">
                                        {order.total_portions} porsi
                                    </td>
                                    <td className="px-6 py-4 text-right text-label uppercase text-muted">
                                        Grand Total
                                    </td>
                                    <td className="px-6 py-4 text-right text-lg font-semibold tabular-nums text-primary">
                                        {order.formatted_total}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </Card>
            </div>

            {/* Lembar Invoice khusus cetak */}
            <div className="print-only hidden">
                <div className="invoice-sheet">
                    <div className="invoice-header">
                        <div className="invoice-company">
                            <div className="invoice-brand-title">FOODFLOW</div>
                            <p>Catering &amp; Logistics</p>
                            <span>Sistem Informasi Manajemen Katering</span>
                        </div>
                        <div className="invoice-title">
                            <h2>INVOICE</h2>
                            <strong>{order.order_number}</strong>
                            <div className="invoice-date">
                                <span>Tanggal Pemesanan</span>
                                <strong>
                                    {order.order_date_formatted ?? '-'}
                                </strong>
                            </div>
                            <div className="invoice-date">
                                <span>Tanggal Diterima / Acara</span>
                                <strong>
                                    {order.delivery_date_formatted ?? '-'}
                                </strong>
                            </div>
                        </div>
                    </div>
                    <div className="invoice-accent" />
                    <div className="invoice-info">
                        <div className="invoice-customer">
                            <span className="invoice-label">KEPADA:</span>
                            <h3>{order.customer?.name ?? '-'}</h3>
                            <p>No. Telepon: {order.customer?.phone ?? '-'}</p>
                            <p>Email: {order.customer?.email ?? '-'}</p>
                            <p>Alamat: {order.customer?.address ?? '-'}</p>
                        </div>
                        <div className="invoice-amount">
                            <span className="invoice-label">
                                JUMLAH YANG HARUS DIBAYAR
                            </span>
                            <strong>{order.formatted_total}</strong>
                            <span className="invoice-status">
                                Status: {order.status_label}
                            </span>
                        </div>
                    </div>
                    <table className="invoice-table">
                        <thead>
                            <tr>
                                <th>Keterangan</th>
                                <th>Harga Satuan</th>
                                <th>Kuantitas</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            {order.details.map((detail) => (
                                <tr key={detail.id}>
                                    <td>
                                        <strong>{detail.product_name}</strong>
                                        {detail.notes && (
                                            <small>{detail.notes}</small>
                                        )}
                                    </td>
                                    <td>{formatRupiah(detail.unit_price)}</td>
                                    <td>
                                        {detail.quantity} {detail.product_unit}
                                    </td>
                                    <td className="invoice-item-total">
                                        {formatRupiah(detail.subtotal)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <div className="invoice-bottom">
                        <div className="invoice-notes">
                            <strong>Catatan Pesanan</strong>
                            <p>
                                {order.notes ||
                                    'Terima kasih telah mempercayakan kebutuhan katering Anda kepada FoodFlow.'}
                            </p>
                        </div>
                        <div className="invoice-total">
                            <div>
                                <span>Total Porsi</span>
                                <strong>{order.total_portions} porsi</strong>
                            </div>
                            <div className="invoice-grand-total">
                                <span>Grand Total</span>
                                <strong>{order.formatted_total}</strong>
                            </div>
                        </div>
                    </div>
                    <div className="invoice-footer">
                        <div className="invoice-thanks">
                            <h3>TERIMA KASIH</h3>
                            <p>
                                Terima kasih atas kepercayaan Anda kepada
                                FoodFlow.
                            </p>
                        </div>
                        <div className="invoice-signature">
                            <span>Petugas FoodFlow</span>
                            <div className="signature-space" />
                            <strong>{order.creator_name}</strong>
                        </div>
                    </div>
                </div>
            </div>

            {/* Modal Ringkasan Invoice (Radix Dialog) */}
            <Dialog open={invoiceOpen} onOpenChange={setInvoiceOpen}>
                <DialogContent className="max-w-3xl">
                    <div className="flex items-start justify-between border-b border-line pb-4">
                        <div>
                            <DialogTitle>
                                Ringkasan Invoice Pesanan Katering
                            </DialogTitle>
                            <DialogDescription className="mt-0.5 text-small">
                                Pratinjau tagihan resmi katering FoodFlow
                            </DialogDescription>
                        </div>
                        <button
                            type="button"
                            onClick={() => setInvoiceOpen(false)}
                            aria-label="Tutup"
                            className="rounded-lg p-1.5 text-muted transition hover:bg-slate-100 hover:text-ink"
                        >
                            <Icon name="close" className="h-5 w-5" />
                        </button>
                    </div>

                    <div className="space-y-4 py-5">
                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="rounded-input border border-line bg-primary/5 p-4">
                                <dt className="text-label uppercase text-muted">
                                    Nomor Invoice
                                </dt>
                                <dd className="mt-1.5 text-body font-medium text-ink">
                                    {order.order_number}
                                </dd>
                            </div>
                            <div className="rounded-input border border-line bg-primary/5 p-4">
                                <dt className="text-label uppercase text-muted">
                                    Tanggal Diterima / Acara
                                </dt>
                                <dd className="mt-1.5 text-body font-medium text-ink">
                                    {order.delivery_date_formatted ?? '-'}
                                </dd>
                            </div>
                            <div className="rounded-input border border-line bg-primary/5 p-4">
                                <dt className="text-label uppercase text-muted">
                                    Pelanggan
                                </dt>
                                <dd className="mt-1.5 text-body font-medium text-ink">
                                    {order.customer?.name ?? '-'}
                                </dd>
                                <dd className="text-small text-muted">
                                    {order.customer?.phone ?? '-'}
                                </dd>
                                <dd className="text-small text-muted">
                                    {order.customer?.address ?? '-'}
                                </dd>
                            </div>
                            <div className="rounded-input border border-line bg-primary/5 p-4">
                                <dt className="text-label uppercase text-muted">
                                    Status &amp; Petugas
                                </dt>
                                <dd className="mt-1.5 text-body font-medium text-ink">
                                    {order.status_label}
                                </dd>
                                <dd className="text-small text-muted">
                                    Petugas: {order.creator_name}
                                </dd>
                                {order.notes && (
                                    <dd className="text-small text-muted">
                                        Catatan: {order.notes}
                                    </dd>
                                )}
                            </div>
                        </dl>

                        <div className="overflow-x-auto rounded-input border border-line">
                            <table className="min-w-full text-small">
                                <thead className="bg-primary/5">
                                    <tr>
                                        <th className="px-4 py-3 text-left text-label uppercase text-muted">
                                            Menu
                                        </th>
                                        <th className="px-4 py-3 text-left text-label uppercase text-muted">
                                            Porsi
                                        </th>
                                        <th className="px-4 py-3 text-right text-label uppercase text-muted">
                                            Harga Satuan
                                        </th>
                                        <th className="px-4 py-3 text-right text-label uppercase text-muted">
                                            Subtotal
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {order.details.map((item) => (
                                        <tr key={item.id}>
                                            <td className="px-4 py-3 font-medium text-ink">
                                                {item.product_name}
                                            </td>
                                            <td className="px-4 py-3 tabular-nums text-ink">
                                                {item.quantity}
                                            </td>
                                            <td className="px-4 py-3 text-right tabular-nums text-ink">
                                                {formatRupiah(item.unit_price)}
                                            </td>
                                            <td className="px-4 py-3 text-right font-medium tabular-nums text-ink">
                                                {formatRupiah(item.subtotal)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="border-t border-line bg-primary/5">
                                    <tr>
                                        <td
                                            colSpan={2}
                                            className="px-4 py-3 text-muted"
                                        >
                                            Total: {order.total_portions} porsi
                                        </td>
                                        <td className="px-4 py-3 text-right text-label uppercase text-muted">
                                            Grand Total
                                        </td>
                                        <td className="px-4 py-3 text-right text-body font-semibold tabular-nums text-primary">
                                            {order.formatted_total}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <div className="flex items-center justify-end gap-3 border-t border-line pt-4">
                        <Button
                            variant="outline"
                            onClick={() => setInvoiceOpen(false)}
                        >
                            Tutup Pratinjau
                        </Button>
                        <Button
                            onClick={() => {
                                setInvoiceOpen(false);
                                window.setTimeout(() => window.print(), 100);
                            }}
                        >
                            Cetak Sekarang
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={confirmMode !== null}
                loading={updating}
                tone={confirmMode === 'cancel' ? 'danger' : 'primary'}
                eyebrow={
                    confirmMode === 'cancel'
                        ? 'Batalkan pesanan'
                        : 'Ubah status pesanan'
                }
                title={
                    confirmMode === 'cancel'
                        ? 'Batalkan pesanan ini?'
                        : `${next?.label ?? 'Ubah'} pesanan ini?`
                }
                subjectLabel="Pesanan"
                subject={order.order_number}
                message={
                    confirmMode === 'cancel'
                        ? 'Apakah Anda yakin ingin membatalkan pesanan ini?'
                        : next?.status === 'processing'
                          ? 'Seluruh bahan sudah Terpenuhi. Mengubah pesanan menjadi Diproses akan otomatis mengubah Rencana Produksi terkait menjadi Sedang Dimasak.'
                          : 'Apakah Anda yakin ingin mengubah status pesanan ini?'
                }
                detail={
                    confirmMode === 'cancel'
                        ? 'Status pesanan akan menjadi Dibatalkan dan terkunci.'
                        : ''
                }
                confirmLabel={
                    confirmMode === 'cancel'
                        ? 'Ya, Batalkan Pesanan'
                        : `Ya, ${next?.label ?? 'Lanjutkan'}`
                }
                onCancel={() => {
                    if (!updating) {
                        setConfirmMode(null);
                    }
                }}
                onConfirm={handleConfirmStatus}
            />
        </ErpLayout>
    );
}
