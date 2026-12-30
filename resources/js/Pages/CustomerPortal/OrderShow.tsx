import OrderRevision from '@/Components/Forms/OrderRevision';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { getSupplyOrderStatus } from '@/lib/statuses';
import { formatCompactDate, formatDecimal, formatRupiah } from '@/lib/units';
import type { SupplyOrderItemDetail } from '@/types/ptmas';

interface Props {
    order: {
        id: number;
        order_number: string;
        nota_number: string | null;
        nota_category?: string | null;
        sibling_orders?: Array<{
            id: number;
            order_number: string;
            nota_number: string | null;
            nota_category: string | null;
            status: string;
        }>;
        customer_name: string;
        external_po_number: string | null;
        source_type: string;
        document_order_date?: string | null;
        input_date?: string | null;
        order_date: string;
        delivery_date: string;
        realization_date?: string | null;
        status: string;
        total_sell_amount: number;
        notes: string | null;
        invoice_number: string | null;
        nota_pdf_url: string | null;
        draft_nota_url: string | null;
        invoice_pdf_url: string | null;
        items: SupplyOrderItemDetail[];
    };
}

export default function CustomerPortalOrderShow({ order }: Props) {
    const meta = getSupplyOrderStatus(order.status);
    return (
        <ErpLayout title={`Detail Pesanan ${order.order_number}`}>
            <PageHeader
                eyebrow={`Portal ${order.customer_name}`}
                title={`Pesanan ${order.order_number}`}
                subtitle={`Tanggal Kirim: ${formatCompactDate(order.delivery_date)} · No. PO RS: ${order.external_po_number || '-'}`}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {(order.nota_pdf_url || order.draft_nota_url) && (
                            <a
                                href={order.nota_pdf_url ?? order.draft_nota_url ?? undefined}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex min-h-10 items-center gap-1.5 rounded-full bg-primary px-4 py-2 text-xs font-semibold text-white shadow-card transition-colors hover:bg-primary-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                            >
                                <Icon name="printer" className="h-4 w-4" />
                                <span>{order.draft_nota_url ? 'Unduh Draf Nota PDF' : 'Unduh Nota Final PDF'}</span>
                            </a>
                        )}
                        {order.invoice_pdf_url && (
                            <a
                                href={order.invoice_pdf_url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs font-semibold text-mas-green-dark transition-colors hover:bg-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                            >
                                <Icon name="file" className="h-4 w-4" />
                                <span>{`Unduh Invoice (${order.invoice_number})`}</span>
                            </a>
                        )}
                        <AppLink
                            href="/portal/invoices"
                            routeName="portal.invoices.index"
                            className="inline-flex min-h-10 items-center gap-1.5 rounded-full border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink shadow-card transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                        >
                            <Icon name="clipboard" className="h-3.5 w-3.5 text-muted" />
                            <span>Invoice Bulanan</span>
                        </AppLink>
                        <AppLink
                            href="/portal/orders"
                            routeName="portal.orders.index"
                            className="inline-flex min-h-10 items-center gap-1 rounded-full border border-outline bg-white px-4 py-2 text-xs font-semibold text-ink shadow-card transition-colors hover:bg-surface-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 focus-visible:ring-offset-2"
                        >
                            <Icon name="arrow-left" className="h-3.5 w-3.5" />
                            Kembali ke Pesanan
                        </AppLink>
                    </div>
                }
            />
            <OrderRevision orderId={order.id} />
            {(order.nota_category || (order.sibling_orders && order.sibling_orders.length > 0)) && (
                <div className="bento-card mb-4 flex flex-wrap items-center gap-2 px-4 py-3 text-xs">
                    {order.nota_category && (
                        <span className="inline-flex items-center gap-1.5 font-semibold text-ink">
                            <span>Peruntukan:</span>
                            <Badge variant="info">{order.nota_category}</Badge>
                        </span>
                    )}
                    {order.sibling_orders && order.sibling_orders.length > 0 && (
                        <>
                            <span className="text-muted">Nota saudara dari PO yang sama:</span>
                            {order.sibling_orders.map((sibling) => (
                                <AppLink
                                    key={sibling.id}
                                    href={`/portal/orders/${sibling.id}`}
                                    routeName="portal.orders.show"
                                    className="inline-flex min-h-8 items-center rounded-full border border-line bg-surface-low px-3 py-1 text-xs font-semibold text-ink tabular-nums hover:border-outline hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50"
                                >
                                    {`${sibling.nota_number || sibling.order_number}${sibling.nota_category ? ` (${sibling.nota_category})` : ''}`}
                                </AppLink>
                            ))}
                        </>
                    )}
                </div>
            )}
            {order.draft_nota_url && (
                <p className="mb-4 rounded-xl border border-amber-200/90 bg-amber-50/45 p-3.5 text-sm text-amber-900">
                    Draf ini merupakan bukti pesanan yang disetujui dan belum menjadi tagihan. Unduh ulang setelah revisi disetujui. Nota final tersedia setelah pengiriman dikonfirmasi.
                </p>
            )}

            <div className="mb-5 grid gap-3.5 sm:grid-cols-3">
                <div className="bento-card p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Status Pesanan</p>
                    <div className="mt-2">
                        <Badge variant={meta.variant}>{meta.label}</Badge>
                    </div>
                </div>
                <div className="bento-card p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">Nomor Nota Pengiriman</p>
                    <p className="mt-1.5 text-sm font-semibold text-ink tabular-nums">{order.nota_number || 'Menunggu Konfirmasi Admin'}</p>
                </div>
                <div className="bento-card p-4">
                    <p className="text-xs font-semibold uppercase tracking-wider text-muted">{order.draft_nota_url ? 'Estimasi Nilai Pesanan' : 'Total Nilai Nota'}</p>
                    <p className="mt-1.5 text-xl font-bold text-mas-green-dark tabular-nums">{formatRupiah(order.total_sell_amount)}</p>
                </div>
            </div>

            <dl className="bento-card mb-5 grid gap-3.5 p-4 text-xs sm:grid-cols-2 lg:grid-cols-5">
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
                    <dd className="mt-0.5 font-semibold text-mas-green-dark tabular-nums">{formatCompactDate(order.order_date)}</dd>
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

            <div className="bento-card overflow-hidden">
                {/* Mobile item cards */}
                <div className="divide-y divide-line md:hidden">
                    {order.items.map((item) => (
                        <div key={item.id} className="space-y-1.5 p-4 text-xs">
                            <div className="flex items-start justify-between gap-2">
                                <p className="font-semibold text-ink">{item.ingredient_name || item.raw_item_name}</p>
                                <p className="shrink-0 font-semibold text-ink tabular-nums">{formatRupiah(item.subtotal_sell ?? 0)}</p>
                            </div>
                            {item.notes && <p className="text-muted">{item.notes}</p>}
                            <p className="text-muted tabular-nums">
                                {`Pesan ${formatDecimal(item.quantity, 3)} ${item.unit} · Kirim ${item.delivered_quantity != null ? formatDecimal(item.delivered_quantity, 3) : '-'} ${item.unit} · ${formatRupiah(item.unit_sell_price ?? 0)}`}
                            </p>
                        </div>
                    ))}
                </div>

                {/* Desktop table */}
                <div role="region" aria-label="Rincian barang pesanan" tabIndex={0} className="hidden overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary/50 md:block">
                    <table className="w-full min-w-[640px] text-left text-sm">
                        <thead className="border-b border-line bg-surface-low/70 text-xs font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th scope="col" className="px-4 py-3">Barang</th>
                                <th scope="col" className="px-4 py-3 text-right">Jumlah Dipesan</th>
                                <th scope="col" className="px-4 py-3 text-right">Jumlah Dikirim</th>
                                <th scope="col" className="px-4 py-3">Satuan</th>
                                <th scope="col" className="px-4 py-3 text-right">Harga Kontrak</th>
                                <th scope="col" className="px-4 py-3 text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {order.items.map((item) => (
                                <tr key={item.id} className="hover:bg-surface-low/50">
                                    <td className="px-4 py-3">
                                        <div className="font-semibold text-ink">{item.ingredient_name || item.raw_item_name}</div>
                                        {item.notes && <div className="text-xs text-muted">{item.notes}</div>}
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">{formatDecimal(item.quantity, 3)}</td>
                                    <td className="px-4 py-3 text-right font-semibold text-ink tabular-nums">
                                        {item.delivered_quantity != null ? formatDecimal(item.delivered_quantity, 3) : '-'}
                                    </td>
                                    <td className="px-4 py-3 text-xs text-ink">{item.unit}</td>
                                    <td className="px-4 py-3 text-right tabular-nums">
                                        {formatRupiah(item.unit_sell_price ?? 0)}
                                    </td>
                                    <td className="px-4 py-3 text-right font-semibold text-ink tabular-nums">
                                        {formatRupiah(item.subtotal_sell ?? 0)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </ErpLayout>
    );
}
