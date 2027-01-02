import { useMemo, useState, type FormEvent } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/Components/Ui/Dialog';
import { formatCompactDate, formatCompactDateTime, formatDecimal, formatPercent, formatRupiah } from '@/lib/units';
import type { PurchasePriceAnalytics, PurchasePriceRiskItem } from '@/types/ptmas';

const linkStyle = 'inline-flex min-h-8 items-center focus-visible:ring-2 focus-visible:ring-primary font-semibold text-primary underline underline-offset-2 hover:text-primary-dark';

function price(value: number | null) {
    return value === null ? 'Belum tersedia' : formatRupiah(value);
}

function PurchaseTransactions({ item }: { item: PurchasePriceRiskItem }) {
    const titleId = `purchase-transactions-${item.ingredient_id}`;

    return (
        <>
            <div className="flex items-start justify-between gap-3">
                <DialogTitle><span id={titleId}>Pembelian {item.name} ({item.unit})</span></DialogTitle>
                <DialogClose asChild><Button type="button" size="sm" variant="outline">Tutup</Button></DialogClose>
            </div>
            <DialogDescription>
                Seluruh transaksi pembelian terverifikasi. Pilih nomor penerimaan untuk melihat dokumen sumber.
            </DialogDescription>
            {item.same_day_order_ambiguous && item.same_day_order_note && (
                <p className="mt-3 rounded-lg bg-warning-bg p-3 text-sm text-warning-text">{item.same_day_order_note}</p>
            )}
            {item.transactions.length === 0 ? (
                <p className="mt-4 text-sm text-muted">Belum ada pembelian terverifikasi untuk barang ini.</p>
            ) : (
                <div role="region" tabIndex={0} aria-labelledby={titleId} className="mt-4 max-h-[60vh] overflow-x-auto rounded-lg border border-line">
                    <table className="w-full text-left text-sm tabular-nums text-ink">
                        <thead className="sticky top-0 z-10 bg-canvas text-xs text-muted">
                            <tr>
                                <th scope="col" className="p-3">Penerimaan</th>
                                <th scope="col" className="p-3">Pemasok</th>
                                <th scope="col" className="p-3 text-right">Jumlah</th>
                                <th scope="col" className="p-3 text-right">Harga Satuan</th>
                                <th scope="col" className="p-3 text-right">Harga per {item.unit}</th>
                                <th scope="col" className="p-3 text-right">Nilai Pembelian</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {item.transactions.map((transaction, index) => (
                                <tr key={`${transaction.receipt_id}-${index}`}>
                                    <th scope="row" className="p-3">
                                        <AppLink href={transaction.receipt_url} className={linkStyle}>{transaction.receipt_number}</AppLink>
                                        <p className="whitespace-nowrap text-xs font-normal text-muted">Beli {formatCompactDate(transaction.purchase_date ?? transaction.receipt_date)}</p>
                                        {transaction.purchase_date && transaction.purchase_date !== transaction.receipt_date && (
                                            <p className="whitespace-nowrap text-xs font-normal text-muted">Diterima {formatCompactDate(transaction.receipt_date)}</p>
                                        )}
                                        {transaction.confirmed_at && <p className="text-xs font-normal text-muted">Dikonfirmasi {formatCompactDateTime(transaction.confirmed_at)}</p>}
                                    </th>
                                    <td className="p-3">{transaction.supplier_name}</td>
                                    <td className="whitespace-nowrap p-3 text-right">{formatDecimal(transaction.quantity, 3)} {transaction.unit}</td>
                                    <td className="whitespace-nowrap p-3 text-right">{price(transaction.unit_price)}</td>
                                    <td className="whitespace-nowrap p-3 text-right">
                                        {transaction.comparable ? price(transaction.normalized_unit_price) : 'Satuan tidak sebanding'}
                                    </td>
                                    <td className="whitespace-nowrap p-3 text-right">{price(transaction.total_value)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </>
    );
}

function RiskRow({ item }: { item: PurchasePriceRiskItem }) {
    const latest = item.transactions[0];
    const showMargin = item.risk_margin_pct !== null && item.active_sell_price !== null && item.active_sell_price > 0
        && item.latest_buy_price !== null
        && !['zero_sell_price', 'missing_sell_price', 'missing_buy_data', 'unit_mismatch'].includes(item.indicator_code);

    return (
        <tr>
            <th scope="row" className="min-w-36 p-3">
                {item.name}
                <span className="block text-xs font-normal text-muted">{item.unit}</span>
            </th>
            <td className="p-3 text-right">
                <span className="whitespace-nowrap">{price(item.active_sell_price)}</span>
                {item.active_sell_price !== null && item.active_sell_unit && <p className="text-xs text-muted">per {item.active_sell_unit}</p>}
                {item.active_price_period_label && <p className="text-xs text-muted">{item.active_price_period_label.split(' s.d. ').map(formatCompactDate).join(' – ')}</p>}
            </td>
            <td className="min-w-44 p-3 text-right">
                <div className="font-semibold">
                    {price(item.latest_buy_price)}
                    {latest && !latest.comparable && <span className="text-xs"> / {latest.unit}</span>}
                </div>
                <div className="text-xs text-muted">
                    <p>{formatCompactDate(item.latest_buy_date)}</p>
                    <p>{item.latest_supplier_name}</p>
                    {item.latest_buy_source === 'market_note' && (
                        <Badge variant="warning" className="mt-1">Harga beli harian</Badge>
                    )}
                    {item.latest_receipt_url && (
                        <AppLink href={item.latest_receipt_url} className={linkStyle}>
                            {item.latest_buy_source === 'market_note'
                                ? 'Buka harga beli'
                                : (item.latest_receipt_number ?? 'Lihat penerimaan')}
                        </AppLink>
                    )}
                    {item.same_day_order_ambiguous && item.same_day_order_note && (
                        <p className="mt-1 text-warning-text">{item.same_day_order_note}</p>
                    )}
                </div>
            </td>
            <td className="whitespace-nowrap p-3 text-right">{price(item.min_buy_price)}</td>
            <td className="whitespace-nowrap p-3 text-right">{price(item.max_buy_price)}</td>
            <td className="whitespace-nowrap p-3 text-right font-semibold">{price(item.weighted_avg_buy_price)}</td>
            <td className="whitespace-nowrap p-3 text-right">{item.period_transaction_count} / {item.total_transaction_count}</td>
            <td className="min-w-36 p-3 text-right">
                <Badge variant={item.indicator_variant}>{item.indicator_label}</Badge>
                {showMargin && <p className="mt-1 font-semibold">{formatPercent(item.risk_margin_pct)}</p>}
            </td>
            <td className="p-3">
                <Dialog>
                    <DialogTrigger asChild>
                        <Button type="button" size="sm" variant="secondary" aria-label={`Rincian pembelian ${item.name}`}>Lihat Rincian</Button>
                    </DialogTrigger>
                    <DialogContent className="max-w-6xl">
                        <PurchaseTransactions item={item} />
                    </DialogContent>
                </Dialog>
            </td>
        </tr>
    );
}

const defaultFilters = { query: '', indicator: '' };
const attentionCodes = ['loss', 'zero_margin', 'alert', 'caution', 'ambiguous_price'];
const pageSize = 15;

export default function PurchasePriceRiskPanel({ analytics }: { analytics: PurchasePriceAnalytics }) {
    const [filters, setFilters] = useState(defaultFilters);
    const [draftIndicator, setDraftIndicator] = useState(defaultFilters.indicator);
    const [page, setPage] = useState(1);
    const indicators = useMemo(
        () =>
            new Map<string, string>([
                ['ambiguous_price', 'Urutan harga beli belum pasti'],
                ...analytics.items.map((item): [string, string] => [item.indicator_code, item.indicator_label]),
            ]),
        [analytics.items],
    );
    const indicatorOptions = useMemo(
        () => [
            { value: 'attention', label: 'Perlu Perhatian (Risiko & Belum Pasti)' },
            { value: '', label: `Semua (${analytics.items.length} barang)` },
            ...Array.from(indicators, ([code, label]) => ({ value: code, label })),
        ],
        [analytics.items.length, indicators],
    );
    const items = analytics.items.filter((item) =>
        (filters.indicator === 'attention'
            ? attentionCodes.includes(item.indicator_code)
            : !filters.indicator || item.indicator_code === filters.indicator)
        && item.name.toLocaleLowerCase('id-ID').includes(filters.query),
    );
    const currentPage = Math.min(page, Math.ceil(items.length / pageSize) || 1);
    const start = (currentPage - 1) * pageSize;
    const end = Math.min(start + pageSize, items.length);

    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        setPage(1);
        setFilters({
            query: String(form.get('query') ?? '').trim().toLocaleLowerCase('id-ID'),
            indicator: draftIndicator,
        });
    }

    return (
        <Card className="mb-6 min-w-0">
            <h2 id="purchase-risk-title" className="font-display text-h3 text-ink">Analisis Risiko Harga Beli vs Harga Kontrak</h2>
            <p className="mt-1 text-sm text-ink">
                Harga Kontrak aktif per {formatCompactDate(analytics.active_price_as_of)} · Periode {analytics.active_price_period_label?.split(' s.d. ').map(formatCompactDate).join(' – ') ?? 'Belum tersedia'}
            </p>
            <p className="mt-1 text-sm text-muted">
                Harga minimum, maksimum, dan rata-rata tertimbang mencakup pembelian dengan satuan sebanding pada bulan laporan; harga beli terbaru otomatis menggabungkan nota pembelian dan catatan harga beli harian.
                Indikator risiko tidak mengubah Harga Kontrak berjalan secara otomatis.
            </p>
            <div className="mt-3 flex flex-wrap items-center gap-2" role="group" aria-label="Ambang margin">
                <Badge variant="danger">Merugi &lt;0%</Badge>
                <Badge variant="danger">Waspada 0–&lt;10%</Badge>
                <Badge variant="warning">Perhatian 10–&lt;15%</Badge>
                <Badge variant="success">Aman &gt;=15%</Badge>
                <Badge variant="warning">Urutan harga belum pasti</Badge>
            </div>
            <search aria-label="Filter komoditas">
                <form aria-labelledby="purchase-risk-title" onSubmit={applyFilters} className="my-4 flex flex-wrap items-end gap-3">
                    <div className="min-w-0 flex-1 basis-52">
                        <label htmlFor="purchase-query" className="mb-1 block text-xs font-semibold text-ink">Nama komoditas</label>
                        <input id="purchase-query" name="query" type="search" placeholder="Ketik nama bahan..." autoCapitalize="none" spellCheck={false} className="w-full rounded-lg border-line text-sm focus-visible:ring-2 focus-visible:ring-primary" />
                    </div>
                    <div className="min-w-0 flex-1 basis-52">
                        <label htmlFor="purchase-indicator" className="mb-1 block text-xs font-semibold text-ink">Indikator risiko</label>
                        <Combobox
                            id="purchase-indicator"
                            name="indicator"
                            value={draftIndicator}
                            options={indicatorOptions}
                            clearable
                            onValueChange={(next) => {
                                setDraftIndicator(next);
                                setPage(1);
                                setFilters((prev) => ({ ...prev, indicator: next }));
                            }}
                            placeholder="Cari indikator risiko..."
                            className="py-2 text-sm"
                        />
                    </div>
                    <Button type="submit">Terapkan</Button>
                    <Button type="button" variant="outline" onClick={(event) => {
                        event.currentTarget.form?.reset();
                        setDraftIndicator(defaultFilters.indicator);
                        setFilters(defaultFilters);
                        setPage(1);
                    }}>Atur Ulang</Button>
                </form>
            </search>
            <p role="status" className="mb-2 text-xs text-muted">
                {!analytics.items.length ? 'Belum ada komoditas untuk dianalisis.' :
                    !items.length ? 'Tidak ada komoditas yang sesuai. Ubah atau atur ulang filter.' :
                    `Menampilkan ${start + 1}–${end} dari ${items.length} barang`}
            </p>
            {items.length > 0 && (
                <div key={`${filters.indicator}-${filters.query}-${currentPage}`} role="region" aria-labelledby="purchase-risk-title" tabIndex={0} className="max-h-[65vh] overflow-x-auto rounded-lg border border-line">
                    <table className="w-full text-left text-sm tabular-nums text-ink">
                        <thead className="sticky top-0 z-10 bg-canvas text-xs text-muted">
                            <tr>
                                <th scope="col" className="p-3">Barang &amp; Satuan</th>
                                <th scope="col" className="p-3 text-right">Harga Kontrak Aktif</th>
                                <th scope="col" className="p-3 text-right">Beli Terakhir &amp; Tanggal</th>
                                <th scope="col" className="p-3 text-right">Min</th>
                                <th scope="col" className="p-3 text-right">Maks</th>
                                <th scope="col" className="p-3 text-right">Rata-rata Tertimbang</th>
                                <th scope="col" className="p-3 text-right">Jumlah Transaksi (periode / total)</th>
                                <th scope="col" className="p-3 text-right">Indikator Risiko</th>
                                <th scope="col" className="p-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-line">
                            {items.slice(start, end).map((item) => <RiskRow key={item.ingredient_id} item={item} />)}
                        </tbody>
                    </table>
                </div>
            )}
            {items.length > pageSize && (
                <nav aria-label="Halaman risiko harga beli" className="mt-3 flex flex-wrap justify-end gap-2">
                    <Button size="sm" variant="outline" disabled={currentPage === 1} onClick={() => setPage(currentPage - 1)}>Sebelumnya</Button>
                    <Button size="sm" variant="outline" disabled={end === items.length} onClick={() => setPage(currentPage + 1)}>Berikutnya</Button>
                </nav>
            )}
        </Card>
    );
}
