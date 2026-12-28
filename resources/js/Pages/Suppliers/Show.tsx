import { usePage } from '@inertiajs/react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import type { SupplierProps } from '@/types/supplier';

import { formatCompactDate, formatRupiah } from '@/lib/units';

type Price = { ingredient_id: number; ingredient: string; vendor: string; price: number | string; purchased: string; unit: string };
type Purchases = {
    summary: { receipts: number; total: number | string | null; unpriced: number };
    prices: { last: Price; previous: number | string | null; other: Price | null }[];
    receipts: { id: number; receipt_number: string; receipt_date: string; supplier_name_snapshot: string; issues: number; amount: number | string | null }[];
};

export default function Show({ supplier, purchases }: SupplierProps & { purchases?: Purchases }) {
    const { auth } = usePage().props;

    return (
        <ErpLayout title={`Detail Vendor: ${supplier.name}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Navigasi lokasi"
                    >
                        <AppLink
                            href={route('suppliers.index')}
                            routeName="suppliers.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar Vendor
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Detail Vendor</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            {supplier.name}
                        </h1>
                        {supplier.is_active ? (
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-small font-medium text-primary">
                                <span className="h-1.5 w-1.5 rounded-full bg-primary" />
                                Aktif
                            </span>
                        ) : (
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 text-small font-medium text-gray-600">
                                <span className="h-1.5 w-1.5 rounded-full bg-gray-400" />
                                Nonaktif
                            </span>
                        )}
                    </div>
                </div>

                <div className="flex items-center gap-3">
                    <AppLink
                        href={route('suppliers.index')}
                        routeName="suppliers.index"
                        className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                    >
                        <Icon name="arrow-left" className="h-4 w-4" />
                        Kembali ke Daftar
                    </AppLink>

                    {auth.permissions['suppliers.manage'] && (
                        <AppLink
                            href={route('suppliers.edit', supplier.id)}
                            routeName="suppliers.edit"
                            className="inline-flex items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark"
                        >
                            <svg
                                className="h-4 w-4"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                strokeWidth={2}
                                aria-hidden="true"
                            >
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"
                                />
                            </svg>
                            Ubah Vendor
                        </AppLink>
                    )}
                </div>
            </div>

            <div className="space-y-6">
                <FlashAlert />

                <Card className="w-full sm:p-8">
                    <p className="text-small text-muted">
                        Terdaftar di sistem sejak{' '}
                        <span className="font-medium text-ink">
                            {supplier.created_at_formatted ?? '-'}
                        </span>
                    </p>

                    <dl className="mt-6 grid grid-cols-1 gap-4 border-t border-line pt-6 md:grid-cols-2">
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Nomor Telepon / WhatsApp
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {supplier.phone || '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Alamat Email
                            </dt>
                            <dd className="mt-1.5 break-all text-body font-medium text-ink">
                                {supplier.email || '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                            <dt className="text-label uppercase text-muted">
                                Alamat Kantor / Gudang Vendor
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {supplier.address || '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                            <dt className="text-label uppercase text-muted">
                                Catatan Kemitraan &amp; Spesifikasi Bahan
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {supplier.notes || '-'}
                            </dd>
                        </div>
                    </dl>
                </Card>
                {purchases && <Card className="mt-5 min-w-0 space-y-4 p-4 sm:p-6">
                    <h2 className="text-lg font-semibold">Pembelian terkonfirmasi</h2>
                    <p>{purchases.summary.receipts} penerimaan ? Total harga tercatat {formatRupiah(Number(purchases.summary.total))}</p>
                    {Number(purchases.summary.unpriced) > 0 && <p>{purchases.summary.unpriced} baris tanpa harga tidak masuk total.</p>}
                    <h3 className="font-semibold">Harga terakhir per bahan</h3>
                    <p className="text-sm text-muted">Hanya bahan berkondisi baik dengan harga positif. Pembanding memakai harga terakhir terendah dari vendor lain untuk satuan yang sama.</p>
                    {!purchases.prices.length && <p>Belum ada harga yang bisa dibandingkan.</p>}
                    {purchases.prices.map(({ last, previous, other }) => {
                        const change = Number(last.price) - Number(previous);
                        return <div key={last.ingredient_id + last.unit} className="grid gap-2 border-t border-line py-3 sm:grid-cols-3">
                            <strong>{last.ingredient} / {last.unit}</strong>
                            <div>{formatRupiah(Number(last.price))} ? {formatCompactDate(last.purchased)}
                                <p className="text-sm">{previous == null ? 'Harga pertama' : change === 0 ? 'Tetap' : (change > 0 ? 'Naik ' : 'Turun ') + formatRupiah(Math.abs(change))}</p>
                            </div>
                            <div>{other ? <>{other.vendor} ? {formatRupiah(Number(other.price))} ? {formatCompactDate(other.purchased)}</> : 'Belum ada pembanding'}</div>
                        </div>;
                    })}
                    <h3 className="font-semibold">25 penerimaan terakhir</h3>
                    {purchases.receipts.map(row => <AppLink key={row.id} routeName="material-receipts.show" href={route('material-receipts.show', row.id)}
                        className="block border-t border-line py-3 text-primary hover:underline">
                        {row.receipt_number} ? {formatCompactDate(row.receipt_date)} ? {row.supplier_name_snapshot} ? {row.amount == null ? 'Tanpa harga' : formatRupiah(Number(row.amount))}
                        <span className="block text-sm text-muted">{row.issues} baris bermasalah (rusak, kedaluwarsa, atau tidak sesuai)</span>
                    </AppLink>)}
                </Card>}
            </div>
        </ErpLayout>
    );
}
