import { useId, useState, type KeyboardEvent, type ReactNode } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import { Alert, AlertDescription, AlertTitle } from '@/Components/Ui/Alert';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/Components/Ui/Dialog';
import { formatCompactDate, formatDecimal, formatPercent, formatPeriodMonth, formatRupiah } from '@/lib/units';
import type {
    OwnerFinancialReport,
    OwnerReportHospitalItemBreakdown,
    OwnerReportHospitalRow,
    OwnerReportItemHospitalBreakdown,
    OwnerReportItemRow,
    OwnerReportNotaTrace,
    TimeReconciliationSummary,
} from '@/types/ptmas';

interface Props {
    period: string;
    report: OwnerFinancialReport;
    reconciliation: TimeReconciliationSummary;
    selectedCustomerName?: string | null;
}

type ReportRow = OwnerReportHospitalRow | OwnerReportItemRow;
type BreakdownRow = OwnerReportHospitalItemBreakdown | OwnerReportItemHospitalBreakdown;

const tabs = ['Ringkasan Usaha', 'Per Rumah Sakit', 'Per Barang'];
const financialColumns = ['Omzet', 'HPP (Modal Barang)', 'Laba Kotor', 'Margin Kotor'];
const EXPENSE_CATEGORY_LABELS: Record<string, string> = {
    salary: 'Gaji Karyawan',
    tax: 'Pajak',
    manpower: 'Tenaga Kerja / Sortir',
    shipping: 'Ongkir / Pengiriman',
    transport: 'Armada / Pendingin',
    waste: 'Susut / Bahan Rusak',
    other: 'Operasional Lainnya',
};
const linkStyle = 'inline-flex min-h-8 items-center focus-visible:ring-2 focus-visible:ring-primary font-semibold text-primary underline underline-offset-2 hover:text-primary-dark';

export function formatInvoiceAdjustment(value = 0) {
    if (Math.abs(value) < 0.01) return null;
    return formatRupiah(value, { signed: true });
}

function estimate(value: number | null, complete: boolean, percentage = false) {
    if (!complete) return 'Belum lengkap';
    if (value === null) return 'Tidak tersedia';
    return percentage ? formatPercent(value) : formatRupiah(value);
}

function Reconciliation({ data }: { data: TimeReconciliationSummary }) {
    const entries = [
        ['Uang Masuk (Pelunasan)', 'Tanggal pelunasan invoice', data.cash_in_total, `${data.cash_in_count} invoice lunas`],
        ['Tagihan RS Belum Lunas', 'Invoice resmi belum dibayar s.d. akhir bulan', data.period_end_receivables_total, `${data.period_end_receivables_count} invoice`],
        ['Belanja Bahan (Nota)', 'Total pembelian sesuai nota pemasok', data.period_purchases_total, `${data.period_purchases_count} penerimaan`],
    ] as const;
    const hasPurchaseDiscrepancy = data.period_purchase_difference > 0 || data.purchases_missing_price_count > 0;

    return (
        <Card className="mb-6 min-w-0">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="font-display text-h3 text-ink">Posisi Kas &amp; Transaksi Bulan Ini</h2>
                <p className="text-xs tabular-nums text-muted">{formatCompactDate(data.period_start)} hingga {formatCompactDate(data.period_end)}</p>
            </div>
            <dl className="mt-4 grid gap-4 sm:grid-cols-3">
                {entries.map(([label, basis, amount, count]) => (
                    <div key={label} className="rounded-xl border border-line bg-canvas/60 p-4">
                        <dt className="text-sm font-semibold text-ink">{label}</dt>
                        <dd className="mt-1.5 text-xs text-muted">
                            <span className="block break-words text-lg font-bold tabular-nums text-ink">{formatRupiah(amount)}</span>
                            <span className="mt-1 block font-medium text-ink/80">{count}</span>
                            <span className="mt-0.5 block">{basis}</span>
                        </dd>
                    </div>
                ))}
            </dl>
            {hasPurchaseDiscrepancy && (
                <>
                    <dl className="mt-4 grid gap-3 border-t border-line pt-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-muted">Nilai fisik diterima (layak dan rusak)</dt>
                            <dd className="font-semibold tabular-nums text-ink">{formatRupiah(data.period_received_total)}</dd>
                        </div>
                        <div>
                            <dt className="text-muted">Selisih pembelian dan penerimaan</dt>
                            <dd className="font-semibold tabular-nums text-ink">{formatRupiah(data.period_purchase_difference)}</dd>
                        </div>
                    </dl>
                    <Alert role="status" variant="warning" className="mt-3">
                        <AlertDescription>
                            {data.period_purchase_difference > 0 && <p>Jumlah yang diterima kurang dari jumlah pada nota. Selisih ini tidak menambah stok atau HPP.</p>}
                            {data.purchases_missing_price_count > 0 && <p>Nilai pembelian belum lengkap. Ada {data.purchases_missing_price_count} baris penerimaan tanpa harga beli.</p>}
                        </AlertDescription>
                    </Alert>
                </>
            )}
            {(data.purchases_fallback_receipt_date_count ?? 0) > 0 && data.purchases_date_basis_note && (
                <p className="mt-3 text-sm text-muted">{data.purchases_date_basis_note}</p>
            )}
        </Card>
    );
}

function BusinessSummary({
    business,
    selectedCustomerName,
}: {
    business: OwnerFinancialReport['business'];
    selectedCustomerName?: string | null;
}) {
    const complete = business.is_cost_complete;
    const adjustment = business.invoice_adjustment ?? 0;
    const correction = formatInvoiceAdjustment(adjustment);
    const isFilteredHospital = Boolean(selectedCustomerName);
    const operatingLoss = !isFilteredHospital && complete && (business.estimated_operating_profit ?? 0) < 0;
    const expenseCategories = business.expenses_by_category ?? [];

    return (
        <>
            {isFilteredHospital && (
                <p className="mb-3 rounded-lg border border-info-border bg-info-bg px-3.5 py-2.5 text-xs text-info-text">
                    {`Filter aktif untuk ${selectedCustomerName}. Omzet, HPP, dan Laba Kotor mencerminkan transaksi RS ini. Biaya operasional (gaji, pajak, operasional) dicatat di tingkat seluruh usaha sehingga Laba Bersih dihitung pada tampilan Semua Rumah Sakit.`}
                </p>
            )}
            <dl className="divide-y divide-line text-sm text-ink">
                {correction && (
                    <>
                        <div className="flex flex-wrap items-baseline justify-between gap-2 px-3 py-3">
                            <dt>Omzet Bruto Nota</dt>
                            <dd className="ml-auto min-w-32 text-right font-semibold tabular-nums">
                                {formatRupiah(business.gross_revenue ?? business.total_revenue - adjustment)}
                            </dd>
                        </div>
                        <div className="flex flex-wrap items-baseline justify-between gap-2 px-3 py-3">
                            <dt>Koreksi Invoice Final</dt>
                            <dd className="ml-auto min-w-32 text-right font-semibold tabular-nums">{correction}</dd>
                        </div>
                    </>
                )}
                <div className="flex flex-wrap items-baseline justify-between gap-2 px-3 py-3">
                    <dt>
                        <span className="font-semibold">{correction ? 'Omzet Bersih (Terkoreksi)' : 'Omzet (Total Penjualan)'}</span>
                        <span className="block text-xs text-muted">Jumlah barang terkirim dikali Harga Kontrak RS</span>
                    </dt>
                    <dd className="ml-auto min-w-32 text-right font-semibold tabular-nums">
                        {formatRupiah(business.total_revenue)}
                    </dd>
                </div>
                <div className="flex flex-wrap items-baseline justify-between gap-2 px-3 py-3">
                    <dt>
                        <span className="font-semibold">HPP (Modal Barang)</span>
                        <span className="block text-xs text-muted">Total modal pembelian bahan baku yang terkirim</span>
                    </dt>
                    <dd className="ml-auto min-w-32 text-right font-semibold tabular-nums">
                        {estimate(business.estimated_cogs, complete)}
                    </dd>
                </div>
                <div className="flex flex-wrap items-baseline justify-between gap-2 bg-slate-50/70 px-3 py-3">
                    <dt>
                        <span className="font-semibold">Laba Kotor (Omzet - HPP)</span>
                        <span className="block text-xs text-muted">Keuntungan penjualan sebelum dikurangi biaya operasional</span>
                    </dt>
                    <dd className="ml-auto flex flex-wrap items-baseline justify-end gap-x-5 text-right tabular-nums">
                        <span className="text-xs font-medium text-muted">
                            Margin Kotor · {estimate(business.estimated_gross_margin_pct, complete, true)}
                        </span>
                        <span className="min-w-32 font-bold">
                            {estimate(business.estimated_gross_profit, complete)}
                        </span>
                    </dd>
                </div>
                {!isFilteredHospital && (
                    <>
                        <div className="px-3 py-3">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <dt>
                                    <span className="font-semibold">Biaya Operasional</span>
                                    <span className="block text-xs text-muted">Gaji karyawan, pajak, pengiriman, armada, dan biaya rutin lainnya</span>
                                </dt>
                                <dd className="ml-auto min-w-32 text-right font-semibold tabular-nums">
                                    {formatRupiah(business.operational_expenses)}
                                </dd>
                            </div>
                            {expenseCategories.length > 0 && (
                                <ul className="mt-2 space-y-1 border-t border-dashed border-line pt-2 pl-3 text-xs text-muted">
                                    {expenseCategories.map((cat) => (
                                        <li key={cat.category} className="flex items-center justify-between gap-2 tabular-nums">
                                            <span>{`${EXPENSE_CATEGORY_LABELS[cat.category] ?? cat.category} (${cat.count})`}</span>
                                            <span className="font-medium text-ink">{formatRupiah(cat.total)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                        <div className={`flex flex-wrap items-baseline justify-between gap-2 bg-canvas px-3 py-3.5 font-bold ${operatingLoss ? 'text-danger-text' : 'text-ink'}`}>
                            <dt>
                                <span>Laba Bersih (Laba Kotor - Biaya Operasional)</span>
                                <span className="block text-xs font-normal text-muted">Keuntungan bersih usaha setelah seluruh pengeluaran</span>
                            </dt>
                            <dd className="ml-auto flex flex-wrap items-baseline justify-end gap-x-5 text-right tabular-nums">
                                <span className="text-xs font-semibold">
                                    Margin Bersih · {estimate(business.estimated_operating_margin_pct, complete, true)}
                                </span>
                                <span className="min-w-32 text-base font-bold">
                                    {estimate(business.estimated_operating_profit, complete)}
                                </span>
                            </dd>
                        </div>
                    </>
                )}
            </dl>
            {correction && (
                <p className="mt-3 text-sm text-muted">
                    Koreksi invoice susulan memperbarui omzet bulan realisasi. Piutang akhir periode tetap sesuai catatan pada akhir bulan tersebut.
                </p>
            )}
        </>
    );
}

function ReportTable({ title, columns, actions, leftColumns = [], children }: {
    title: string;
    columns: string[];
    actions?: string;
    leftColumns?: number[];
    children: ReactNode;
}) {
    const id = useId();
    return (
        <div className="max-h-[60vh] overflow-x-auto rounded-lg border border-line" tabIndex={0} role="region" aria-labelledby={id}>
            <table className="w-full text-left text-sm tabular-nums text-ink">
                <caption id={id} className="px-3 py-3 text-left font-bold">{title}</caption>
                <thead className="sticky top-0 z-10 bg-canvas text-xs text-muted">
                    <tr>
                        {columns.map((label, index) => (
                            <th key={label} scope="col" className={index === 0 || leftColumns.includes(index) ? 'p-3 text-left' : 'p-3 text-right'}>{label}</th>
                        ))}
                        {actions && <th scope="col" className="p-3">{actions}</th>}
                    </tr>
                </thead>
                <tbody className="divide-y divide-line text-right [&_td]:whitespace-nowrap [&_td]:p-3 [&_th]:min-w-40 [&_th]:p-3 [&_th]:text-left">
                    {children}
                </tbody>
            </table>
        </div>
    );
}

function FinancialCells({ row }: { row: ReportRow | BreakdownRow | OwnerReportNotaTrace }) {
    const adjustment = 'invoice_adjustment' in row ? row.invoice_adjustment ?? 0 : 0;
    const correction = formatInvoiceAdjustment(adjustment);
    return (
        <>
            <td>
                {formatRupiah(row.revenue)}
                {correction && 'invoice_adjustment' in row && (
                    <div className="text-xs text-muted">
                        Bruto {formatRupiah(row.gross_revenue ?? row.revenue - adjustment)} · Koreksi {correction}
                    </div>
                )}
            </td>
            <td>{estimate(row.estimated_cogs, row.is_cost_complete)}</td>
            <td>{estimate(row.estimated_gross_profit, row.is_cost_complete)}</td>
            {'estimated_gross_margin_pct' in row && (
                <td>{estimate(row.estimated_gross_margin_pct, row.is_cost_complete, true)}</td>
            )}
        </>
    );
}

function ReportDetails({ row }: { row: ReportRow }) {
    const byItem = 'item_key' in row;
    const breakdown = byItem ? row.hospitals : row.items;

    return (
        <div className="mt-5 space-y-5">
            {breakdown.length > 0 ? (
                <ReportTable
                    title={byItem ? 'Kontribusi per Rumah Sakit' : 'Rincian Barang'}
                    columns={[byItem ? 'Rumah Sakit' : 'Barang', 'Jumlah', ...financialColumns]}
                >
                    {breakdown.map((entry) => (
                        <tr key={'item_key' in entry ? entry.item_key : entry.customer_id}>
                            <th scope="row">
                                {'name' in entry ? entry.name : entry.customer_name}
                                {!entry.is_cost_complete && <div><Badge variant="warning">Biaya belum lengkap</Badge></div>}
                            </th>
                            <td>{formatDecimal(entry.qty, 3)} {'unit' in entry ? entry.unit : byItem && row.unit}</td>
                            <FinancialCells row={entry} />
                        </tr>
                    ))}
                </ReportTable>
            ) : <p className="text-sm text-muted">Belum ada rincian penjualan.</p>}

            {row.notas.length > 0 ? (
                <ReportTable title="Jejak Nota" columns={['Nota dan pesanan', 'Tanggal kirim', 'Omzet', 'HPP (Modal Barang)', 'Laba Kotor']} actions="Dokumen">
                    {row.notas.map((nota, index) => (
                        <tr key={`${nota.order_id}-${index}`}>
                            <th scope="row">
                                {nota.nota_number}
                                <div className="text-xs font-normal text-muted">
                                    {nota.customer_name && <p>{nota.customer_name}</p>}
                                    <p>{nota.order_number} · {formatCompactDate(nota.order_date)}</p>
                                    {nota.external_po_number && <p>PO {nota.external_po_number}</p>}
                                    {nota.qty != null && <p>{formatDecimal(nota.qty, 3)} {nota.unit}</p>}
                                </div>
                                {!nota.is_cost_complete && <Badge variant="warning">Biaya belum lengkap</Badge>}
                            </th>
                            <td>{formatCompactDate(nota.realization_date)}</td>
                            <FinancialCells row={nota} />
                            <td className="text-left">
                                <div className="flex flex-col items-start gap-2 text-xs">
                                    <AppLink href={nota.order_url} className={linkStyle}>Lihat Pesanan</AppLink>
                                    {nota.nota_pdf_url && <a href={nota.nota_pdf_url} className={linkStyle}>Nota PDF</a>}
                                    {nota.intake_url && <AppLink href={nota.intake_url} className={linkStyle}>Sumber PO</AppLink>}
                                </div>
                            </td>
                        </tr>
                    ))}
                </ReportTable>
            ) : <p className="text-sm text-muted">Belum ada nota untuk rincian ini.</p>}

            {byItem && <ItemReceipts row={row} />}
        </div>
    );
}

function ItemReceipts({ row }: { row: OwnerReportItemRow }) {
    const allocations = row.physical_allocations ?? [];
    const hasAllocations = row.physical_allocation_available === true && allocations.length > 0;
    const isCompleteAllocation = row.physical_allocation_status === 'complete';
    const purchaseSourcesTable = row.purchase_sources.length > 0 ? (
        <ReportTable
            title="Riwayat penerimaan umum"
            columns={['Penerimaan dan pemasok', 'Tanggal beli', 'Jumlah', 'Harga beli per satuan']}
        >
            {row.purchase_sources.map((source, index) => {
                const purchaseDate = source.purchase_date ?? source.receipt_date;
                return (
                    <tr key={`${source.receipt_id}-${index}`}>
                        <th scope="row">
                            <AppLink href={source.receipt_url} className={linkStyle}>{source.receipt_number}</AppLink>
                            <div className="text-xs font-normal text-muted">{source.supplier_name}</div>
                        </th>
                        <td>
                            <div>{formatCompactDate(purchaseDate)}</div>
                            {source.purchase_date && source.purchase_date !== source.receipt_date && (
                                <div className="text-xs text-muted">Diterima {formatCompactDate(source.receipt_date)}</div>
                            )}
                        </td>
                        <td>{formatDecimal(source.quantity, 3)} {source.unit}</td>
                        <td>{source.unit_price === null ? 'Belum tersedia' : formatRupiah(source.unit_price)}</td>
                    </tr>
                );
            })}
        </ReportTable>
    ) : (
        <p className="text-sm text-muted">Belum ada penerimaan layak terkonfirmasi sampai tanggal realisasi periode ini.</p>
    );

    return (
        <div className="flex flex-col gap-4">
            {row.physical_allocation_note && (
                <Alert role="status" variant={isCompleteAllocation ? 'success' : 'warning'}>
                    <AlertTitle>
                        {row.physical_allocation_status === 'excess' ? 'Alokasi fisik berlebih' : isCompleteAllocation ? 'Alokasi fisik lengkap' : hasAllocations ? 'Alokasi fisik sebagian' : 'Belum ada alokasi fisik'}
                    </AlertTitle>
                    <AlertDescription>{row.physical_allocation_note}</AlertDescription>
                </Alert>
            )}

            {hasAllocations && (
                <ReportTable
                    title="Alokasi Fisik Aktual per Pesanan"
                    columns={['Pesanan, nota & RS', 'Penerimaan & pemasok', 'Tanggal beli', 'Jumlah alokasi', 'Harga beli per satuan']}
                    leftColumns={[1, 2]}
                >
                    {allocations.map((alloc) => {
                        const purchaseDate = alloc.purchase_date ?? alloc.receipt_date;
                        return (
                            <tr key={alloc.allocation_id}>
                                <th scope="row">
                                    <div>{alloc.customer_name}</div>
                                    <div className="mt-0.5 text-xs font-normal text-muted">
                                        <AppLink href={alloc.order_url} className={linkStyle}>
                                            {alloc.nota_number}
                                        </AppLink>
                                        {alloc.nota_number !== alloc.order_number && ` · ${alloc.order_number}`}
                                        {alloc.external_po_number && <p>PO {alloc.external_po_number}</p>}
                                    </div>
                                </th>
                                <td className="text-left">
                                    <AppLink href={alloc.receipt_url} className={linkStyle}>{alloc.receipt_number}</AppLink>
                                    <div className="text-xs text-muted">{alloc.supplier_name}</div>
                                </td>
                                <td className="text-left">
                                    <div>{formatCompactDate(purchaseDate)}</div>
                                    {alloc.purchase_date && alloc.receipt_date && alloc.purchase_date !== alloc.receipt_date && (
                                        <div className="text-xs text-muted">Diterima {formatCompactDate(alloc.receipt_date)}</div>
                                    )}
                                </td>
                                <td>{formatDecimal(alloc.quantity, 3)} {alloc.unit}</td>
                                <td>{alloc.unit_price === null ? 'Belum tersedia' : formatRupiah(alloc.unit_price)}</td>
                            </tr>
                        );
                    })}
                </ReportTable>
            )}

            {hasAllocations && isCompleteAllocation ? (
                <details className="rounded-lg border border-line bg-slate-50/50 p-3">
                    <summary className="cursor-pointer select-none text-sm font-semibold text-primary hover:underline">
                        Lihat riwayat penerimaan umum
                    </summary>
                    <div className="mt-3">{purchaseSourcesTable}</div>
                </details>
            ) : (
                purchaseSourcesTable
            )}
        </div>
    );
}

function SalesReport({ rows, byItem = false }: { rows: ReportRow[]; byItem?: boolean }) {
    if (!rows.length) return <p className="text-sm text-muted">Belum ada pengiriman pada periode ini.</p>;

    return (
        <ReportTable
            title={byItem ? 'Penjualan per Barang' : 'Penjualan per Rumah Sakit'}
            columns={[byItem ? 'Barang' : 'Rumah Sakit', ...(byItem ? ['Jumlah'] : []), 'Pesanan', ...financialColumns]}
            actions="Aksi"
        >
            {rows.map((row) => {
                const name = 'name' in row ? row.name : row.customer_name;
                return (
                    <tr key={'item_key' in row ? row.item_key : row.customer_id}>
                        <th scope="row">
                            {name}
                            {'city' in row && <div className="text-xs font-normal text-muted">{row.city}</div>}
                            {!row.is_cost_complete && <div><Badge variant="warning">Biaya belum lengkap</Badge></div>}
                        </th>
                        {'qty' in row && <td>{formatDecimal(row.qty, 3)} {row.unit}</td>}
                        <td>{row.orders_count}</td>
                        <FinancialCells row={row} />
                        <td className="text-left">
                            <Dialog>
                                <DialogTrigger asChild>
                                    <Button type="button" variant="secondary" size="sm" aria-label={`Rincian ${name}`}>Rincian</Button>
                                </DialogTrigger>
                                <DialogContent className="max-w-6xl text-left">
                                    <div className="flex items-start justify-between gap-3">
                                        <DialogTitle>{name} {'unit' in row && `(${row.unit})`}</DialogTitle>
                                        <DialogClose asChild><Button type="button" size="sm" variant="outline">Tutup</Button></DialogClose>
                                    </div>
                                    <DialogDescription>
                                        {row.orders_count} pesanan dengan omzet {formatRupiah(row.revenue)}.
                                        {!row.is_cost_complete && ` Biaya belum lengkap untuk ${row.incomplete_lines_count} baris.`}
                                    </DialogDescription>
                                    <ReportDetails row={row} />
                                </DialogContent>
                            </Dialog>
                        </td>
                    </tr>
                );
            })}
        </ReportTable>
    );
}

export default function OwnerFinancialReportPanel({ period, report, reconciliation, selectedCustomerName }: Props) {
    const { business } = report;
    const unallocated = formatInvoiceAdjustment(report.unallocated_invoice_adjustment);
    const [activeTab, setActiveTab] = useState(0);
    const id = useId();

    function navigateTabs(event: KeyboardEvent<HTMLButtonElement>, index: number) {
        let next: number;
        switch (event.key) {
            case 'ArrowLeft': next = (index + tabs.length - 1) % tabs.length; break;
            case 'ArrowRight': next = (index + 1) % tabs.length; break;
            case 'Home': next = 0; break;
            case 'End': next = tabs.length - 1; break;
            default: return;
        }
        event.preventDefault();
        document.getElementById(`${id}-tab-${next}`)?.focus();
        setActiveTab(next);
    }

    return (
        <>
            <Reconciliation data={reconciliation} />
            <Card className="mb-6 min-w-0">
                <h2 className="font-display text-h3 text-ink">
                    {`Laporan Keuangan Periode ${formatPeriodMonth(period)}${selectedCustomerName ? ` — ${selectedCustomerName}` : ''}`}
                </h2>
                <p className="mt-1 text-sm text-muted">Dasar perhitungan HPP · {report.hpp_method_label}</p>
                {!business.is_cost_complete && (
                    <div role="status" className="mt-4 rounded-lg border border-warning-border bg-warning-bg p-4 text-sm text-warning-text">
                        <Badge variant="warning">Biaya belum lengkap</Badge>
                        <p className="mt-2">
                            Omzet terverifikasi <strong>{formatRupiah(business.total_revenue)}</strong>.
                            Modal barang untuk {business.incomplete_lines_count} baris belum lengkap.
                            Laba tidak ditampilkan secara parsial.
                        </p>
                    </div>
                )}
                <div role="tablist" aria-label="Tingkat laporan keuangan" className="mt-4 flex flex-nowrap overflow-x-auto border-b border-line">
                    {tabs.map((label, index) => (
                        <button
                            key={label}
                            type="button"
                            role="tab"
                            id={`${id}-tab-${index}`}
                            aria-selected={activeTab === index}
                            tabIndex={activeTab === index ? 0 : -1}
                            onKeyDown={(event) => navigateTabs(event, index)}
                            onClick={(event) => {
                                setActiveTab(index);
                                event.currentTarget.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                            }}
                            className="min-h-8 shrink-0 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary border-b-2 border-transparent px-4 py-3 text-sm font-semibold text-muted hover:text-ink focus-visible:-outline-offset-2 aria-selected:border-primary aria-selected:text-primary"
                        >
                            {label}
                        </button>
                    ))}
                </div>
                <div role="tabpanel" aria-labelledby={`${id}-tab-0`} hidden={activeTab !== 0} tabIndex={activeTab === 0 ? 0 : undefined}>
                    <div className="pt-4"><BusinessSummary business={business} selectedCustomerName={selectedCustomerName} /></div>
                </div>
                <div role="tabpanel" aria-labelledby={`${id}-tab-1`} hidden={activeTab !== 1} tabIndex={activeTab === 1 && !report.by_hospital.length ? 0 : undefined}>
                    <div className="pt-4">{activeTab === 1 && <SalesReport rows={report.by_hospital} />}</div>
                </div>
                <div role="tabpanel" aria-labelledby={`${id}-tab-2`} hidden={activeTab !== 2} tabIndex={activeTab === 2 && !report.by_item.length ? 0 : undefined}>
                    {activeTab === 2 && (
                        <div className="space-y-3 pt-4">
                            {unallocated && (
                                <p className="rounded-lg border border-warning-border bg-warning-bg p-3 text-sm text-warning-text">
                                    Koreksi invoice final ({unallocated}) belum dialokasikan ke masing-masing barang. Omzet per barang menampilkan omzet bruto nota.
                                </p>
                            )}
                            <SalesReport rows={report.by_item} byItem />
                        </div>
                    )}
                </div>
            </Card>
        </>
    );
}
