import { useMemo, useState } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import { formatCompactDate, formatCompactDateTime, formatDecimal, formatPercent, formatRupiah } from '@/lib/units';
import type { PurchasePriceAnalytics, PurchasePriceRiskItem } from '@/types/ptmas';

const linkStyle = 'inline-flex min-h-8 items-center focus-visible:ring-2 focus-visible:ring-primary font-semibold text-primary underline underline-offset-2 hover:text-primary-dark';

function price(value: number | null) {
    return value === null ? 'Belum tersedia' : formatRupiah(value);
}

function PurchaseTransactions({ item }: { item: PurchasePriceRiskItem }) {
    const titleId = `purchase-transactions-${item.ingredient_id}`;
    const marketNotes = item.market_notes ?? [];
    const hasMarketNotes = marketNotes.length > 0;
    const hasTransactions = item.transactions.length > 0;
    const minMaxLabel =
        item.min_buy_price !== null && item.max_buy_price !== null
            ? `${formatRupiah(item.min_buy_price)} – ${formatRupiah(item.max_buy_price)}`
            : 'Belum tersedia';

    return (
        <>
            <div className="flex items-start justify-between gap-3">
                <DialogTitle><span id={titleId}>Rincian Harga Beli {item.name} ({item.unit})</span></DialogTitle>
                <DialogClose asChild><Button type="button" size="sm" variant="outline">Tutup</Button></DialogClose>
            </div>
            <DialogDescription>
                Ringkasan statistik nota resmi bulan laporan, catatan harga beli harian, dan riwayat pembelian terverifikasi.
            </DialogDescription>

            <dl className="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                <div className="rounded-lg border border-line bg-canvas/70 p-3">
                    <dt className="text-[11px] font-semibold uppercase tracking-wide text-muted">Harga Kontrak Aktif</dt>
                    <dd className="mt-1 text-sm font-bold tabular-nums text-ink">
                        {price(item.active_sell_price)}
                        {item.active_sell_price !== null && item.active_sell_unit && (
                            <span className="ml-1 text-xs font-normal text-muted">/ {item.active_sell_unit}</span>
                        )}
                    </dd>
                </div>
                <div className="rounded-lg border border-line bg-canvas/70 p-3">
                    <dt className="text-[11px] font-semibold uppercase tracking-wide text-muted">Terendah – Tertinggi (Nota)</dt>
                    <dd className="mt-1 text-sm font-bold tabular-nums text-ink">{minMaxLabel}</dd>
                </div>
                <div className="rounded-lg border border-line bg-canvas/70 p-3">
                    <dt className="text-[11px] font-semibold uppercase tracking-wide text-muted">Rata-rata Tertimbang (Nota)</dt>
                    <dd className="mt-1 text-sm font-bold tabular-nums text-ink">{price(item.weighted_avg_buy_price)}</dd>
                </div>
                <div className="rounded-lg border border-line bg-canvas/70 p-3">
                    <dt className="text-[11px] font-semibold uppercase tracking-wide text-muted">Transaksi Nota (Bulan / Total)</dt>
                    <dd className="mt-1 text-sm font-bold tabular-nums text-ink">
                        {`${item.period_transaction_count} / ${item.total_transaction_count}`}
                    </dd>
                </div>
            </dl>

            {item.same_day_order_ambiguous && item.same_day_order_note && (
                <p className="mt-3 rounded-lg bg-warning-bg p-3 text-sm text-warning-text">{item.same_day_order_note}</p>
            )}

            {!hasMarketNotes && !hasTransactions ? (
                <p className="mt-4 rounded-lg border border-dashed border-line p-4 text-sm text-muted">
                    Belum ada catatan harga beli harian maupun pembelian nota terverifikasi untuk barang ini.
                </p>
            ) : (
                <div className="mt-4 space-y-5">
                    {hasMarketNotes && (
                        <section aria-labelledby={`${titleId}-notes`}>
                            <h3 id={`${titleId}-notes`} className="mb-2 text-sm font-bold text-ink">
                                {`Riwayat Harga Beli Harian (${marketNotes.length})`}
                            </h3>
                            <div role="region" tabIndex={0} aria-labelledby={`${titleId}-notes`} className="max-h-60 overflow-x-auto rounded-lg border border-line">
                                <table className="w-full text-left text-sm tabular-nums text-ink">
                                    <thead className="sticky top-0 z-10 bg-canvas text-xs text-muted">
                                        <tr>
                                            <th scope="col" className="p-3">Tanggal</th>
                                            <th scope="col" className="p-3 text-right">Harga Satuan</th>
                                            <th scope="col" className="p-3 text-right">Harga per {item.unit}</th>
                                            <th scope="col" className="p-3">Keterangan / Alasan</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {marketNotes.map((note) => (
                                            <tr key={note.id}>
                                                <th scope="row" className="whitespace-nowrap p-3 font-semibold">{formatCompactDate(note.date)}</th>
                                                <td className="whitespace-nowrap p-3 text-right">
                                                    {price(note.price)}
                                                    <span className="ml-1 text-xs text-muted">/ {note.unit}</span>
                                                </td>
                                                <td className="whitespace-nowrap p-3 text-right">
                                                    {note.comparable ? price(note.normalized_unit_price) : 'Satuan tidak sebanding'}
                                                </td>
                                                <td className="p-3 text-muted">{note.reason || 'Harga beli harian'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </section>
                    )}

                    {hasTransactions && (
                        <section aria-labelledby={`${titleId}-receipts`}>
                            <h3 id={`${titleId}-receipts`} className="mb-2 text-sm font-bold text-ink">
                                {`Riwayat Nota Pembelian Terverifikasi (${item.transactions.length})`}
                            </h3>
                            <div role="region" tabIndex={0} aria-labelledby={`${titleId}-receipts`} className="max-h-[45vh] overflow-x-auto rounded-lg border border-line">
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
                        </section>
                    )}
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
            <th scope="row" className="min-w-40 p-3">
                {item.name}
                <span className="block text-xs font-normal text-muted">{item.unit}</span>
            </th>
            <td className="p-3 text-right">
                <span className="whitespace-nowrap font-semibold">{price(item.active_sell_price)}</span>
                {item.active_sell_price !== null && item.active_sell_unit && <p className="text-xs text-muted">per {item.active_sell_unit}</p>}
                {item.active_price_period_label && <p className="text-xs text-muted">{item.active_price_period_label.split(' s.d. ').map(formatCompactDate).join(' – ')}</p>}
            </td>
            <td className="min-w-48 p-3 text-right">
                <div className="font-semibold">
                    {price(item.latest_buy_price)}
                    {item.latest_buy_source !== 'market_note' && latest && !latest.comparable && <span className="text-xs"> / {latest.unit}</span>}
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
            <td className="min-w-40 p-3 text-right">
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

const attentionCodes = ['loss', 'zero_margin', 'alert', 'caution', 'ambiguous_price'];
const pageSize = 15;

export default function PurchasePriceRiskPanel({ analytics }: { analytics: PurchasePriceAnalytics }) {
    const [selectedIngredientId, setSelectedIngredientId] = useState('');
    const [selectedIndicator, setSelectedIndicator] = useState('');
    const [page, setPage] = useState(1);

    const commodityOptions = useMemo(
        () =>
            analytics.items.map((item) => ({
                value: String(item.ingredient_id),
                label: `${item.name} (${item.unit})`,
                keywords: `${item.name} ${item.unit}`,
            })),
        [analytics.items],
    );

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
        (selectedIndicator === 'attention'
            ? attentionCodes.includes(item.indicator_code)
            : !selectedIndicator || item.indicator_code === selectedIndicator)
        && (!selectedIngredientId || String(item.ingredient_id) === selectedIngredientId),
    );
    const currentPage = Math.min(page, Math.ceil(items.length / pageSize) || 1);
    const start = (currentPage - 1) * pageSize;
    const end = Math.min(start + pageSize, items.length);

    return (
        <Card className="mb-6 min-w-0">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h2 id="purchase-risk-title" className="font-display text-h3 text-ink">Analisis Risiko Harga Beli vs Harga Kontrak</h2>
                    <p className="mt-1 text-sm text-ink">
                        Harga Kontrak aktif per {formatCompactDate(analytics.active_price_as_of)} · Periode {analytics.active_price_period_label?.split(' s.d. ').map(formatCompactDate).join(' – ') ?? 'Belum tersedia'}
                    </p>
                </div>
                <Button
                    variant="outline"
                    size="sm"
                    href={route('admin.purchase-prices.index', { tab: 'upload' })}
                    routeName="admin.purchase-prices.index"
                >
                    <Icon name="plus" className="h-3.5 w-3.5" />
                    <span>Upload / Catat Harga Beli</span>
                </Button>
            </div>
            <p className="mt-1 text-sm text-muted">
                Harga beli terbaru menggabungkan nota pembelian resmi dan catatan harga beli harian; statistik terendah, tertinggi, dan rata-rata tertimbang pada modal rincian dihitung khusus dari nota resmi bulan laporan.
                Indikator risiko tidak mengubah Harga Kontrak berjalan secara otomatis.
            </p>
            <div className="mt-3 flex flex-wrap items-center gap-2" role="group" aria-label="Ambang margin">
                <Badge variant="danger">Merugi &lt;0%</Badge>
                <Badge variant="danger">Waspada 0–&lt;10%</Badge>
                <Badge variant="warning">Perhatian 10–&lt;15%</Badge>
                <Badge variant="success">Aman &gt;=15%</Badge>
                <Badge variant="warning">Urutan harga belum pasti</Badge>
            </div>
            <search aria-label="Filter komoditas" className="my-4 flex flex-wrap items-end gap-3">
                <div className="min-w-0 flex-1 basis-56">
                    <label htmlFor="purchase-query" className="mb-1 block text-xs font-semibold text-ink">Nama komoditas</label>
                    <Combobox
                        id="purchase-query"
                        name="query"
                        value={selectedIngredientId}
                        options={commodityOptions}
                        clearable
                        onValueChange={(next) => {
                            setSelectedIngredientId(next);
                            setPage(1);
                        }}
                        placeholder="Cari nama komoditas..."
                        emptyText="Komoditas tidak ditemukan."
                        className="py-2 text-sm"
                    />
                </div>
                <div className="min-w-0 flex-1 basis-56">
                    <label htmlFor="purchase-indicator" className="mb-1 block text-xs font-semibold text-ink">Indikator risiko</label>
                    <Combobox
                        id="purchase-indicator"
                        name="indicator"
                        value={selectedIndicator}
                        options={indicatorOptions}
                        clearable
                        onValueChange={(next) => {
                            setSelectedIndicator(next);
                            setPage(1);
                        }}
                        placeholder="Cari indikator risiko..."
                        emptyText="Indikator tidak ditemukan."
                        className="py-2 text-sm"
                    />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => {
                        setSelectedIngredientId('');
                        setSelectedIndicator('');
                        setPage(1);
                    }}
                >
                    Atur Ulang
                </Button>
            </search>
            <p role="status" className="mb-2 text-xs text-muted">
                {!analytics.items.length ? 'Belum ada komoditas untuk dianalisis.' :
                    !items.length ? 'Tidak ada komoditas yang sesuai. Ubah atau atur ulang filter.' :
                    `Menampilkan ${start + 1}–${end} dari ${items.length} barang`}
            </p>
            {items.length > 0 && (
                <div key={`${selectedIndicator}-${selectedIngredientId}-${currentPage}`} role="region" aria-labelledby="purchase-risk-title" tabIndex={0} className="max-h-[65vh] overflow-x-auto rounded-lg border border-line">
                    <table className="w-full text-left text-sm tabular-nums text-ink">
                        <thead className="sticky top-0 z-10 bg-canvas text-xs text-muted">
                            <tr>
                                <th scope="col" className="p-3">Barang &amp; Satuan</th>
                                <th scope="col" className="p-3 text-right">Harga Kontrak Aktif</th>
                                <th scope="col" className="p-3 text-right">Beli Terakhir &amp; Sumber</th>
                                <th scope="col" className="p-3 text-right">Indikator Risiko &amp; Margin</th>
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
