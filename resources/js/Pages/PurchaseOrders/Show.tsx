import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatRupiah } from '@/lib/units';
import type { PurchaseOrderShowProps } from '@/types/orders';

function fmtQty(value: number): string {
    return value.toLocaleString('id-ID', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

export default function Show({
    order,
    statuses,
    backUrl,
    backLabel = 'Kembali ke Daftar',
}: PurchaseOrderShowProps) {
    const { auth } = usePage().props;
    const canManagePo = Boolean(auth.permissions['purchase-orders.manage']);
    const isAdmin = auth.user?.role === 'admin';

    const [selectedStatus, setSelectedStatus] = useState(order.status);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [updating, setUpdating] = useState(false);

    const resolvedBackUrl = backUrl || route('purchase-orders.index');
    const backRouteName = resolvedBackUrl.includes('/material-receipts/')
        ? 'material-receipts.show'
        : resolvedBackUrl.includes('/material-receipts')
          ? 'material-receipts.index'
          : 'purchase-orders.index';

    const pendingReceipt = order.material_receipts.find(
        (rc) => rc.status === 'pending_confirmation',
    );
    const confirmedReceipts = order.material_receipts.filter(
        (rc) => rc.status === 'confirmed',
    );
    const receiptShowHref = (receiptId: number) =>
        route('material-receipts.show', {
            materialReceipt: receiptId,
            from: 'purchase-order',
            po_id: order.id,
        });
    const createReceiptHref = route('material-receipts.create', {
        purchase_order_id: order.id,
        from: 'purchase-order',
        po_id: order.id,
    });

    const primaryNextAction: {
        href: string;
        routeName: string;
        label: string;
    } | null = (() => {
        if (!isAdmin) return null;
        if (pendingReceipt) {
            return {
                href: receiptShowHref(pendingReceipt.id),
                routeName: 'material-receipts.show',
                label: `Konfirmasi Penerimaan (${pendingReceipt.receipt_number})`,
            };
        }
        if (order.can_receive_po) {
            return {
                href: createReceiptHref,
                routeName: 'material-receipts.create',
                label: 'Catat Penerimaan Bahan',
            };
        }
        if (order.status === 'received') {
            if (confirmedReceipts.length === 1) {
                return {
                    href: receiptShowHref(confirmedReceipts[0].id),
                    routeName: 'material-receipts.show',
                    label: `Lihat Penerimaan (${confirmedReceipts[0].receipt_number})`,
                };
            }
            return {
                href: route('material-receipts.index', {
                    search: order.order_number,
                }),
                routeName: 'material-receipts.index',
                label: 'Lihat Penerimaan PO Ini',
            };
        }
        return null;
    })();

    const targetLabel =
        statuses.find((st) => st.value === selectedStatus)?.label ??
        selectedStatus;
    const isCancel = selectedStatus === 'cancelled';

    const handleConfirmStatus = () => {
        if (updating || selectedStatus === order.status) {
            return;
        }
        setUpdating(true);
        router.patch(
            route('purchase-orders.update-status', order.id),
            { status: selectedStatus },
            {
                preserveScroll: true,
                onFinish: () => {
                    setUpdating(false);
                    setConfirmOpen(false);
                },
            },
        );
    };

    return (
        <ErpLayout title={`Detail PO Vendor ${order.order_number}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between print:hidden">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Navigasi lokasi"
                    >
                        <AppLink
                            href={route('purchase-orders.index')}
                            routeName="purchase-orders.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar PO Vendor
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">
                            Detail PO Vendor
                        </span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            {order.order_number}
                        </h1>
                        <span className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-small font-medium text-primary">
                            <span className="h-1.5 w-1.5 rounded-full bg-primary" />
                            {order.status_label}
                        </span>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <AppLink
                        href={resolvedBackUrl}
                        routeName={backRouteName}
                        className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                    >
                        <Icon name="arrow-left" className="h-4 w-4" />
                        {backLabel}
                    </AppLink>

                    {isAdmin && pendingReceipt && order.can_receive_po && (
                        <AppLink
                            href={createReceiptHref}
                            routeName="material-receipts.create"
                            className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                        >
                            Catat Penerimaan Baru
                        </AppLink>
                    )}

                    <button
                        type="button"
                        onClick={() => window.print()}
                        className={
                            primaryNextAction
                                ? 'inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5'
                                : 'inline-flex items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark'
                        }
                    >
                        <Icon name="printer" className="h-4 w-4" />
                        Cetak Surat PO
                    </button>

                    {primaryNextAction && (
                        <AppLink
                            href={primaryNextAction.href}
                            routeName={primaryNextAction.routeName}
                            className="inline-flex items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark"
                        >
                            <span>{primaryNextAction.label}</span>
                            <Icon name="arrow-right" className="h-4 w-4" />
                        </AppLink>
                    )}
                </div>
            </div>

            <div className="space-y-6">
                <FlashAlert />

                <Card className="w-full sm:p-8">
                    <div className="flex flex-col gap-3 border-b border-line pb-4 md:flex-row md:items-center md:justify-between">
                        <p className="text-small text-muted">
                            Dibuat pada{' '}
                            <span className="font-medium text-ink">
                                {order.created_at_formatted ?? '-'}
                            </span>
                        </p>

                        {canManagePo && !order.is_locked ? (
                            <div className="flex flex-wrap items-center gap-2.5 print:hidden">
                                <label
                                    htmlFor="po-status"
                                    className="text-label uppercase text-muted"
                                >
                                    Ubah Status
                                </label>
                                <select
                                    id="po-status"
                                    value={selectedStatus}
                                    onChange={(e) =>
                                        setSelectedStatus(e.target.value)
                                    }
                                    className="rounded-input border border-line bg-white px-3 py-2 text-body text-ink focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                                >
                                    {statuses.map((st) => {
                                        const requiresReceipt =
                                            (st.value ===
                                                'partially_received' ||
                                                st.value === 'received') &&
                                            !order.has_receipts;
                                        return (
                                            <option
                                                key={st.value}
                                                value={st.value}
                                                disabled={requiresReceipt}
                                            >
                                                {st.label}
                                                {requiresReceipt
                                                    ? ' (Otomatis dari Penerimaan Bahan)'
                                                    : ''}
                                            </option>
                                        );
                                    })}
                                </select>
                                <button
                                    type="button"
                                    disabled={selectedStatus === order.status}
                                    onClick={() => setConfirmOpen(true)}
                                    className="inline-flex items-center rounded-input bg-primary px-3.5 py-2 text-small font-semibold text-white transition hover:bg-primary-dark disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    Simpan Status
                                </button>
                            </div>
                        ) : canManagePo && order.is_locked ? (
                            <span className="inline-flex items-center rounded-input bg-slate-100 px-3 py-1.5 text-small text-muted print:hidden">
                                {order.status === 'received'
                                    ? 'PO sudah diterima (terkunci)'
                                    : 'PO telah dibatalkan (terkunci)'}
                            </span>
                        ) : null}
                    </div>

                    <dl className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Nomor PO
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.order_number}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Vendor
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.vendor_name}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Tanggal Pesan
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.order_date_formatted ?? '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Tanggal Pengiriman Diharapkan
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.expected_date_formatted ?? '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                            <dt className="text-label uppercase text-muted">
                                Dibuat Oleh
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {order.creator_name}
                            </dd>
                        </div>

                        {order.notes && (
                            <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                                <dt className="text-label uppercase text-muted">
                                    Catatan
                                </dt>
                                <dd className="mt-1.5 whitespace-pre-line text-body font-medium text-ink">
                                    {order.notes}
                                </dd>
                            </div>
                        )}
                    </dl>
                </Card>

                <Card padding={false} className="overflow-hidden">
                    <div className="border-b border-line px-6 py-5">
                        <h2 className="text-lg font-semibold text-ink">
                            Rincian Bahan Baku yang Dipesan
                        </h2>
                        <p className="mt-0.5 text-small text-muted">
                            Jumlah, satuan, harga, dan subtotal tiap bahan baku.
                        </p>
                    </div>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-label="Rincian bahan baku PO Vendor"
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
                                        Bahan Baku
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Dipesan
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Diterima Baik
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Sisa
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-left text-label uppercase text-muted"
                                    >
                                        Satuan
                                    </th>
                                    <th
                                        scope="col"
                                        className="px-6 py-3.5 text-right text-label uppercase text-muted"
                                    >
                                        Harga / Satuan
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
                                            <td className="px-6 py-4 font-medium text-ink">
                                                {detail.ingredient_name}
                                                {detail.rejected > 0 && (
                                                    <span className="mt-0.5 block text-[11px] font-normal text-danger-text">
                                                        Rusak/Ditolak:{' '}
                                                        {fmtQty(
                                                            detail.rejected,
                                                        )}{' '}
                                                        {detail.unit}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-4 text-right tabular-nums text-ink">
                                                {fmtQty(detail.quantity)}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-4 text-right font-medium tabular-nums text-success-text">
                                                {fmtQty(detail.accepted)}
                                            </td>
                                            <td
                                                className={`whitespace-nowrap px-6 py-4 text-right font-medium tabular-nums ${
                                                    detail.remaining > 0
                                                        ? 'text-warning-text'
                                                        : 'text-muted'
                                                }`}
                                            >
                                                {fmtQty(detail.remaining)}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-4 text-muted">
                                                {detail.unit}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-4 text-right tabular-nums text-ink">
                                                {formatRupiah(detail.price)}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-4 text-right font-medium tabular-nums text-ink">
                                                {formatRupiah(detail.subtotal)}
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td
                                            colSpan={8}
                                            className="px-6 py-8 text-center text-muted"
                                        >
                                            Tidak ada detail bahan baku dalam PO
                                            ini.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                            {order.details.length > 0 && (
                                <tfoot className="border-t border-line bg-primary/5">
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-6 py-4 text-right text-label uppercase text-muted"
                                        >
                                            Grand Total Estimasi
                                        </td>
                                        <td className="px-6 py-4 text-right text-lg font-semibold tabular-nums text-primary">
                                            {formatRupiah(order.grand_total)}
                                        </td>
                                    </tr>
                                </tfoot>
                            )}
                        </table>
                    </div>
                </Card>

                <Card
                    padding={false}
                    className="overflow-hidden print:hidden"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-5">
                        <div>
                            <h2 className="text-lg font-semibold text-ink">
                                Riwayat Penerimaan Bahan Baku
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Status PO hanya menjadi Diterima setelah
                                pemeriksaan fisik dicatat di Penerimaan Bahan.
                            </p>
                        </div>
                        {isAdmin && order.can_receive_po && (
                            <AppLink
                                href={createReceiptHref}
                                routeName="material-receipts.create"
                                className="text-small font-semibold text-primary hover:underline"
                            >
                                + Catat Penerimaan Sekarang
                            </AppLink>
                        )}
                    </div>

                    {order.has_receipts ? (
                        <div
                            tabIndex={0}
                            role="region"
                            aria-label="Riwayat penerimaan bahan PO Vendor"
                            className="overflow-x-auto"
                        >
                            <table className="min-w-full text-body">
                                <thead className="bg-primary/5">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="px-6 py-3 text-left text-label uppercase text-muted"
                                        >
                                            No. Penerimaan
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3 text-left text-label uppercase text-muted"
                                        >
                                            Tanggal Terima
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3 text-left text-label uppercase text-muted"
                                        >
                                            Petugas
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3 text-left text-label uppercase text-muted"
                                        >
                                            Status
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3 text-right text-label uppercase text-muted"
                                        >
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line bg-white">
                                    {order.material_receipts.map((rc) => (
                                        <tr
                                            key={rc.id}
                                            className="transition hover:bg-primary/5"
                                        >
                                            <td className="whitespace-nowrap px-6 py-3 font-medium text-primary">
                                                <AppLink
                                                    href={receiptShowHref(rc.id)}
                                                    routeName="material-receipts.show"
                                                    className="hover:underline"
                                                >
                                                    {rc.receipt_number}
                                                </AppLink>
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-3 tabular-nums text-ink">
                                                {rc.receipt_date_formatted ??
                                                    '-'}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-3 text-muted">
                                                {rc.officer_name}
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-3">
                                                <Badge
                                                    variant={rc.status_variant}
                                                >
                                                    {rc.status_label}
                                                </Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-6 py-3 text-right text-small font-medium">
                                                <AppLink
                                                    href={receiptShowHref(rc.id)}
                                                    routeName="material-receipts.show"
                                                    className="text-primary hover:text-primary-dark"
                                                >
                                                    Lihat Bukti
                                                </AppLink>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <div className="px-6 py-8 text-center text-small text-muted">
                            Belum ada catatan penerimaan fisik bahan baku untuk
                            PO ini.
                        </div>
                    )}
                </Card>
            </div>

            <ConfirmDialog
                open={confirmOpen}
                loading={updating}
                tone={isCancel ? 'danger' : 'primary'}
                eyebrow={
                    isCancel ? 'Batalkan PO' : 'Perbarui Status PO Vendor'
                }
                title={
                    isCancel
                        ? 'Batalkan Pesanan Pembelian (PO)?'
                        : 'Perbarui Status PO Vendor?'
                }
                subjectLabel="PO Vendor"
                subject={order.order_number}
                message={
                    isCancel
                        ? `Pesanan Pembelian (PO) ${order.order_number} akan diubah menjadi Dibatalkan. Pastikan pembatalan ini memang disengaja.`
                        : `Status PO Vendor ${order.order_number} akan diubah menjadi ${targetLabel}.`
                }
                confirmLabel={isCancel ? 'Ya, Batalkan PO' : 'Ya, Simpan Status'}
                onCancel={() => {
                    if (!updating) {
                        setConfirmOpen(false);
                    }
                }}
                onConfirm={handleConfirmStatus}
            />
        </ErpLayout>
    );
}
