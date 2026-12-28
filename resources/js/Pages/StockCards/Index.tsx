import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { DateInput, FormField } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import InventoryTabs from '@/Components/Navigation/InventoryTabs';
import Pagination from '@/Components/Tables/Pagination';
import RowActionButton from '@/Components/Tables/RowActionButton';
import SortableHeader, { type SortDirection } from '@/Components/Tables/SortableHeader';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatDecimal } from '@/lib/units';
import type { StockCardsIndexProps, StockTransaction } from '@/types/inventory';

const tabs = [
    ['', 'Semua Jenis'],
    ['in', 'Stok Masuk'],
    ['out', 'Stok Keluar'],
    ['adjustment', 'Penyesuaian'],
];

function mutation(tx: StockTransaction) {
    const incoming = tx.transaction_type === 'in';
    const outgoing = tx.transaction_type === 'out';
    const negative = outgoing || (!incoming && tx.quantity < 0);
    return {
        label: incoming ? 'Masuk' : outgoing ? 'Keluar' : 'Penyesuaian',
        variant: incoming ? 'success' : outgoing ? 'danger' : 'info',
        color: incoming ? 'text-success-text' : negative ? 'text-danger-text' : 'text-ink',
        quantity: `${negative ? '-' : '+'}${formatDecimal(Math.abs(tx.quantity), 3, 2)} ${tx.unit}`,
        balance: tx.balance_after === null ? '-' : `${formatDecimal(tx.balance_after, 3, 2)} ${tx.unit}`,
    } as const;
}

function Source({ source }: { source: StockTransaction['source'] }) {
    return (
        <div>
            {source.href ? (
                <AppLink
                    href={source.href}
                    routeName={source.route_name}
                    className="inline-flex min-h-8 items-center font-medium text-primary hover:underline"
                >
                    {source.label}
                </AppLink>
            ) : (
                <span className="font-medium">{source.label}</span>
            )}
            {source.sub && <p className="text-xs text-muted">{source.sub}</p>}
        </div>
    );
}

function TransactionDialog({
    tx,
    open,
    onOpenChange,
    onRestoreFocus,
}: {
    tx: StockTransaction | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onRestoreFocus: () => void;
}) {
    const entry = tx ? mutation(tx) : null;
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            {tx && entry && (
                <DialogContent
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        onRestoreFocus();
                    }}
                >
                    <DialogTitle>{tx.ingredient_name}</DialogTitle>
                    <DialogDescription>Penelusuran Kartu Stok</DialogDescription>
                    <dl className="mt-5 grid grid-cols-2 gap-4 text-body [&_dd]:mt-1 [&_dt]:text-small [&_dt]:text-muted">
                        <div>
                            <dt>Tanggal &amp; Waktu</dt>
                            <dd>
                                {formatCompactDate(tx.transaction_date)} {tx.time}
                            </dd>
                        </div>
                        <div>
                            <dt>Jenis Mutasi</dt>
                            <dd>
                                <Badge variant={entry.variant}>{entry.label}</Badge>
                            </dd>
                        </div>
                        <div>
                            <dt>Jumlah Mutasi</dt>
                            <dd className={entry.color}>{entry.quantity}</dd>
                        </div>
                        <div>
                            <dt>Saldo Sesudah Mutasi</dt>
                            <dd className="font-semibold">{entry.balance}</dd>
                        </div>
                        <div className="col-span-2">
                            <dt>Sumber Dokumen &amp; Pengguna</dt>
                            <dd>
                                <Source source={tx.source} />
                                <p className="mt-1">Oleh {tx.operator ?? '-'}</p>
                            </dd>
                        </div>
                        <div className="col-span-2">
                            <dt>Catatan Lengkap</dt>
                            <dd className="whitespace-pre-wrap break-words">{tx.notes || '-'}</dd>
                        </div>
                    </dl>
                    <div className="mt-5 flex justify-end">
                        <DialogClose asChild>
                            <Button variant="outline">Tutup</Button>
                        </DialogClose>
                    </div>
                </DialogContent>
            )}
        </Dialog>
    );
}

export default function Index({
    receiptContext = null,
    orderContext = null,
    transactions,
    ingredients,
    filters,
}: StockCardsIndexProps) {
    const { auth } = usePage().props;
    const [detail, setDetail] = useState<StockTransaction | null>(null);
    const [detailOpen, setDetailOpen] = useState(false);
    const detailTriggerRef = useRef<HTMLButtonElement | null>(null);

    function openDetail(tx: StockTransaction, trigger: HTMLButtonElement) {
        detailTriggerRef.current = trigger;
        setDetail(tx);
        setDetailOpen(true);
    }

    function restoreDetailFocus() {
        const trigger = detailTriggerRef.current;
        if (trigger?.isConnected) {
            trigger.focus();
        }
        detailTriggerRef.current = null;
    }
    const selected = ingredients.find((ingredient) => String(ingredient.id) === filters.ingredient_id);
    const fromReceiptFlow = Boolean(receiptContext);
    const fulfillmentNextHref = orderContext ? orderContext.url : '/supply-orders?tab=timbang';
    const fulfillmentNextRoute = orderContext ? 'supply-orders.show' : 'supply-orders.index';
    const fulfillmentNextLabel = orderContext ? `Lanjut Timbang ${orderContext.order_number}` : 'Lanjut ke Antrean Timbang';
    const hasFilter =
        filters.ingredient_id ||
        filters.transaction_type ||
        filters.from_date ||
        filters.to_date ||
        filters.sort !== 'transaction_date' ||
        filters.dir !== 'desc';

    function filterBy(changes: Partial<StockCardsIndexProps['filters']>) {
        const params = Object.fromEntries(
            Object.entries({ ...filters, ...changes }).filter(([, value]) => value !== ''),
        );
        router.get(route('stock-cards.index'), params, { preserveScroll: true, replace: true });
    }

    const sortProps = {
        currentSort: filters.sort,
        currentDir: filters.dir,
        onSort: (sort: string, dir: SortDirection) => filterBy({ sort, dir }),
    };

    return (
        <ErpLayout title="Buku Kartu Mutasi Stok Bahan Baku">
            <PageHeader
                eyebrow="Pengadaan"
                title="Buku Kartu Mutasi Stok Bahan Baku"
                subtitle="Riwayat penerimaan vendor, pengeluaran pengiriman RS, dan penyesuaian fisik."
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {receiptContext && (
                            <Button
                                variant="outline"
                                routeName="material-receipts.show"
                                href={receiptContext.url}
                            >
                                <Icon name="arrow-left" className="h-4 w-4" />
                                <span>{`Kembali ke ${receiptContext.receipt_number}`}</span>
                            </Button>
                        )}
                        {auth.permissions['stock-adjustments.create'] && (
                            <Button
                                variant={fromReceiptFlow ? 'outline' : 'primary'}
                                routeName="stock-adjustments.create"
                                href={route('stock-adjustments.create', { ingredient_id: selected?.id })}
                            >
                                <Icon name="plus" className="h-4 w-4" /> Buat Penyesuaian Fisik
                            </Button>
                        )}
                        <Button variant="outline" routeName="shopping-list.index" href="/shopping-list">
                            Daftar Belanja
                        </Button>
                        {auth.permissions['material-receipts.view'] && (
                            <Button
                                variant="outline"
                                routeName="material-receipts.index"
                                href={route('material-receipts.index')}
                            >
                                Pembelian &amp; Penerimaan
                            </Button>
                        )}
                        <Button
                            variant={fromReceiptFlow ? 'primary' : 'outline'}
                            routeName={fulfillmentNextRoute}
                            href={fulfillmentNextHref}
                        >
                            <span>{fromReceiptFlow ? fulfillmentNextLabel : 'Antrean Timbang'}</span>
                            {fromReceiptFlow && <Icon name="arrow-right" className="h-4 w-4" />}
                        </Button>
                    </div>
                }
            />
            <InventoryTabs current="stock-cards.index" />
            <div className="space-y-5">
                <FlashAlert />
                {receiptContext && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-primary/25 bg-[#EEF4FF] px-4 py-3 text-xs text-ink"
                    >
                        <span className="font-medium">
                            {`Menampilkan mutasi stok masuk dari penerimaan ${receiptContext.receipt_number}. Setelah saldo dipastikan cocok, lanjutkan ke persiapan pengiriman.`}
                        </span>
                        <AppLink
                            href={fulfillmentNextHref}
                            routeName={fulfillmentNextRoute}
                            className="inline-flex min-h-8 items-center gap-1 rounded-full bg-primary px-3.5 py-1 font-semibold text-white hover:bg-primary-dark"
                        >
                            <span>{fulfillmentNextLabel}</span>
                            <Icon name="arrow-right" className="h-3.5 w-3.5" />
                        </AppLink>
                    </div>
                )}
                <Card>
                    <div className="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_auto_auto_auto]">
                        <div className="sm:col-span-2 xl:col-span-1">
                            <FormField htmlFor="ingredient_id" label="Bahan Baku">
                                <Combobox
                                    id="ingredient_id"
                                    value={filters.ingredient_id}
                                    onValueChange={(ingredient_id) => filterBy({ ingredient_id })}
                                    searchPlaceholder="Cari bahan baku..."
                                    options={[
                                        { value: '', label: 'Semua Bahan Baku' },
                                        ...ingredients.map((ingredient) => ({
                                            value: String(ingredient.id),
                                            label: `${ingredient.name} (Saldo ${formatDecimal(ingredient.current_stock, 3, 2)} ${ingredient.unit})`,
                                        })),
                                    ]}
                                />
                            </FormField>
                        </div>
                        <FormField htmlFor="from_date" label="Dari Tanggal">
                            <DateInput
                                id="from_date"
                                value={filters.from_date}
                                onChange={(iso) => filterBy({ from_date: iso })}
                            />
                        </FormField>
                        <FormField htmlFor="to_date" label="Sampai Tanggal">
                            <DateInput
                                id="to_date"
                                value={filters.to_date}
                                onChange={(iso) => filterBy({ to_date: iso })}
                            />
                        </FormField>
                        <Button variant="outline" routeName="stock-cards.index" href={route('stock-cards.index')}>
                            <Icon name="rotate-ccw" className="h-4 w-4" /> Atur Ulang
                        </Button>
                    </div>
                    <nav
                        aria-label="Filter jenis mutasi"
                        className="mt-5 flex gap-2 overflow-x-auto border-t border-line pt-4"
                    >
                        {tabs.map(([type, label]) => (
                            <AppLink
                                key={type}
                                routeName="stock-cards.index"
                                preserveScroll
                                href={route('stock-cards.index', {
                                    ...filters,
                                    transaction_type: type || undefined,
                                })}
                                aria-current={filters.transaction_type === type ? 'page' : undefined}
                                className={`whitespace-nowrap rounded-lg px-3 py-2 text-small font-semibold transition ${filters.transaction_type === type ? 'bg-primary text-white' : 'text-muted hover:bg-slate-100'}`}
                            >
                                {label}
                            </AppLink>
                        ))}
                    </nav>
                </Card>
                {selected && (
                    <Card className="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <p className="text-label uppercase text-muted">Kartu Stok Terpilih</p>
                            <h2 className="font-display text-h3 text-ink">{selected.name}</h2>
                        </div>
                        <div className="sm:text-right">
                            <p className="text-label uppercase text-muted">Saldo Fisik Saat Ini</p>
                            <p className="text-xl font-semibold tabular-nums text-primary">
                                {formatDecimal(selected.current_stock, 3, 2)} {selected.unit}
                            </p>
                        </div>
                    </Card>
                )}
                <Card padding={false} className="overflow-hidden">
                    {transactions.data.length === 0 ? (
                        <div className="p-8 text-center text-small text-muted">
                            <Icon name="inbox" className="mx-auto mb-2 h-7 w-7" />
                            <p className="font-semibold text-ink">
                                {hasFilter ? 'Tidak ada mutasi yang sesuai dengan filter.' : 'Belum ada mutasi stok.'}
                            </p>
                            <p className="mt-1">
                                Mutasi tercatat otomatis saat Gudang mengonfirmasi penerimaan bahan atau mengirim pesanan suplai.
                            </p>
                            <div className="mt-3 flex flex-wrap justify-center gap-2">
                                {hasFilter && (
                                    <Button variant="outline" routeName="stock-cards.index" href={route('stock-cards.index')}>
                                        Atur Ulang Filter
                                    </Button>
                                )}
                                {auth.permissions['material-receipts.view'] && (
                                    <Button variant="outline" routeName="material-receipts.index" href={route('material-receipts.index')}>
                                        Buka Pembelian &amp; Penerimaan
                                    </Button>
                                )}
                            </div>
                        </div>
                    ) : (
                        <>
                            <ul aria-label="Daftar mutasi stok" className="divide-y divide-line md:hidden">
                                {transactions.data.map((tx) => {
                                    const entry = mutation(tx);
                                    return (
                                        <li key={tx.id} className="space-y-3 p-4 text-small">
                                            <div className="flex items-start justify-between gap-3">
                                                <div>
                                                    <p className="font-semibold">{tx.ingredient_name}</p>
                                                    <p className="text-muted">
                                                        {formatCompactDate(tx.transaction_date)} {tx.time}
                                                    </p>
                                                </div>
                                                <Badge variant={entry.variant}>{entry.label}</Badge>
                                            </div>
                                            <dl className="grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3 tabular-nums">
                                                <div>
                                                    <dt className="text-muted">Jumlah</dt>
                                                    <dd className={entry.color}>{entry.quantity}</dd>
                                                </div>
                                                <div>
                                                    <dt className="text-muted">Saldo Berjalan</dt>
                                                    <dd className="font-semibold">{entry.balance}</dd>
                                                </div>
                                            </dl>
                                            {tx.notes && (
                                                <p className="whitespace-pre-wrap break-words">{tx.notes}</p>
                                            )}
                                            <div className="flex items-center justify-between gap-2">
                                                <div>
                                                    <Source source={tx.source} />
                                                    <p className="mt-1 text-muted">
                                                        Operator {tx.operator ?? '-'}
                                                    </p>
                                                </div>
                                                <RowActionButton
                                                    className="min-h-8 min-w-8"
                                                    icon="eye"
                                                    label={`Detail mutasi ${tx.ingredient_name}`}
                                                    onClick={(event) => openDetail(tx, event.currentTarget)}
                                                />
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                            <div className="hidden md:block">
                                <div
                                    tabIndex={0}
                                    role="region"
                                    aria-label="Buku kartu mutasi stok bahan baku"
                                    className="table-region"
                                >
                                    <table className="min-w-full text-left text-small [&_td]:px-4 [&_td]:py-4 [&_th]:px-4 [&_th]:py-3">
                                        <thead className="whitespace-nowrap bg-primary/5 text-label uppercase text-muted">
                                            <tr>
                                                <SortableHeader
                                                    {...sortProps}
                                                    label="Tanggal & Waktu"
                                                    column="transaction_date"
                                                    defaultDir="desc"
                                                />
                                                <SortableHeader
                                                    {...sortProps}
                                                    label="Bahan Baku"
                                                    column="ingredient_name"
                                                />
                                                <SortableHeader
                                                    {...sortProps}
                                                    label="Mutasi"
                                                    column="transaction_type"
                                                />
                                                <th scope="col" className="text-right">
                                                    Masuk
                                                </th>
                                                <th scope="col" className="text-right">
                                                    Keluar
                                                </th>
                                                <th scope="col" className="text-right">
                                                    Penyesuaian
                                                </th>
                                                <th scope="col" className="text-right">
                                                    Saldo Sesudah
                                                </th>
                                                <th scope="col">Catatan</th>
                                                <th scope="col">Sumber</th>
                                                <th scope="col">Pengguna</th>
                                                <th scope="col">Detail</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-line">
                                            {transactions.data.map((tx) => {
                                                const entry = mutation(tx);
                                                return (
                                                    <tr key={tx.id} className="hover:bg-slate-50">
                                                        <td>
                                                            {formatCompactDate(tx.transaction_date)}
                                                            <p className="text-xs text-muted">{tx.time}</p>
                                                        </td>
                                                        <td className="min-w-36 font-medium">
                                                            {tx.ingredient_name}
                                                        </td>
                                                        <td>
                                                            <Badge variant={entry.variant}>
                                                                {entry.label}
                                                            </Badge>
                                                        </td>
                                                        {['in', 'out', 'adjustment'].map((type) => (
                                                            <td
                                                                key={type}
                                                                className={`whitespace-nowrap text-right tabular-nums ${tx.transaction_type === type ? entry.color : 'text-muted'}`}
                                                            >
                                                                {tx.transaction_type === type
                                                                    ? entry.quantity
                                                                    : '-'}
                                                            </td>
                                                        ))}
                                                        <td className="whitespace-nowrap bg-primary/5 text-right font-semibold tabular-nums">
                                                            {entry.balance}
                                                        </td>
                                                        <td>
                                                            <p
                                                                className="max-w-44 truncate"
                                                                title={tx.notes ?? undefined}
                                                            >
                                                                {tx.notes || '-'}
                                                            </p>
                                                        </td>
                                                        <td className="min-w-40">
                                                            <Source source={tx.source} />
                                                        </td>
                                                        <td>{tx.operator ?? '-'}</td>
                                                        <td>
                                                            <RowActionButton
                                                                className="min-h-8 min-w-8"
                                                                icon="eye"
                                                                label={`Detail mutasi ${tx.ingredient_name}`}
                                                                onClick={(event) => openDetail(tx, event.currentTarget)}
                                                            />
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </>
                    )}
                    <Pagination paginated={transactions} />
                </Card>
            </div>
            <TransactionDialog
                tx={detail}
                open={detailOpen}
                onOpenChange={setDetailOpen}
                onRestoreFocus={restoreDetailFocus}
            />
        </ErpLayout>
    );
}
