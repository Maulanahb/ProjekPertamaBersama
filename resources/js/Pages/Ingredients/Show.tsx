import { usePage } from '@inertiajs/react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatDecimal, formatRupiah } from '@/lib/units';
import type { IngredientShowProps } from '@/types/ingredient';

export default function Show({ ingredient }: IngredientShowProps) {
    const { auth } = usePage().props;
    const canManage = Boolean(auth.permissions['ingredients.manage']);
    const canViewStock = Boolean(auth.permissions['ingredients.stock.view']);
    const canViewBuyPrice = Boolean(auth.permissions['ingredients.buy_price.view']);

    return (
        <ErpLayout title={`Detail Bahan Baku: ${ingredient.name}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Navigasi lokasi"
                    >
                        <AppLink
                            href={route('ingredients.index')}
                            routeName="ingredients.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar Bahan Baku
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Detail Bahan Baku</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            {ingredient.name}
                        </h1>
                        {ingredient.is_active ? (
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
                        href={route('ingredients.index')}
                        routeName="ingredients.index"
                        className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                    >
                        <Icon name="arrow-left" className="h-4 w-4" />
                        Kembali ke Daftar
                    </AppLink>

                    {canManage && (
                        <AppLink
                            href={route('ingredients.edit', ingredient.id)}
                            routeName="ingredients.edit"
                            className="min-h-8 min-w-8 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 inline-flex items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark"
                        >
                            Edit Bahan Baku
                        </AppLink>
                    )}
                </div>
            </div>

            <div className="space-y-6">
                <FlashAlert />

                {canViewStock &&
                    (ingredient.is_out_of_stock ? (
                        <div
                            className="rounded-input border border-danger-text/20 bg-danger-bg p-4 text-body text-danger-text"
                            role="alert"
                        >
                            <p className="font-semibold">
                                Peringatan: stok bahan baku habis
                            </p>
                            <p className="mt-1 text-small">
                                Persediaan saat ini 0,00 {ingredient.unit},
                                sementara batas stok minimum adalah{' '}
                                {formatDecimal(ingredient.minimum_stock ?? 0, 2, 2)}{' '}
                                {ingredient.unit}. Segera lakukan pengadaan atau
                                pemesanan ke supplier.
                            </p>
                        </div>
                    ) : ingredient.is_low_stock ? (
                        <div
                            className="rounded-input border border-amber-200 bg-amber-50 p-4 text-body text-amber-800"
                            role="alert"
                        >
                            <p className="font-semibold">
                                Peringatan: batas minimum stok
                            </p>
                            <p className="mt-1 text-small">
                                Persediaan saat ini (
                                {formatDecimal(ingredient.current_stock ?? 0, 2, 2)}{' '}
                                {ingredient.unit}) berada di bawah atau menyentuh
                                batas minimum (
                                {formatDecimal(ingredient.minimum_stock ?? 0, 2, 2)}{' '}
                                {ingredient.unit}). Dibutuhkan restock minimal{' '}
                                {formatDecimal(ingredient.stock_deficit ?? 0, 2, 2)}{' '}
                                {ingredient.unit}.
                            </p>
                        </div>
                    ) : null)}

                <Card className="w-full sm:p-8">
                    <p className="text-small text-muted">
                        Terdaftar di sistem sejak{' '}
                        <span className="font-medium text-ink">
                            {formatCompactDate(ingredient.created_at_formatted)}
                        </span>
                    </p>

                    <dl className="mt-6 grid grid-cols-1 gap-4 border-t border-line pt-6 md:grid-cols-2 lg:grid-cols-3">
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Kategori Bahan
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {ingredient.category_label}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Satuan Baku
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {ingredient.unit}
                            </dd>
                        </div>

                        {canViewStock && (
                            <>
                                <div className="rounded-input border border-line bg-primary/5 p-4">
                                    <dt className="text-label uppercase text-muted">
                                        Kondisi Stok
                                    </dt>
                                    <dd className="mt-1.5">
                                        {ingredient.is_out_of_stock ? (
                                            <span className="inline-flex items-center rounded-full bg-danger-bg px-2.5 py-1 text-small font-medium text-danger-text">
                                                Stok Habis
                                            </span>
                                        ) : ingredient.is_low_stock ? (
                                            <span className="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-1 text-small font-medium text-amber-800">
                                                Stok Menipis
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-center rounded-full bg-primary/10 px-2.5 py-1 text-small font-medium text-primary">
                                                Stok Aman
                                            </span>
                                        )}
                                    </dd>
                                </div>

                                <div className="rounded-input border border-line bg-primary/5 p-4">
                                    <dt className="text-label uppercase text-muted">
                                        Stok Saat Ini
                                    </dt>
                                    <dd className="mt-1.5 text-body font-medium text-ink">
                                        {formatDecimal(ingredient.current_stock ?? 0, 2, 2)}{' '}
                                        {ingredient.unit}
                                    </dd>
                                </div>

                                <div className="rounded-input border border-line bg-primary/5 p-4">
                                    <dt className="text-label uppercase text-muted">
                                        Batas Minimum
                                    </dt>
                                    <dd className="mt-1.5 text-body font-medium text-ink">
                                        {formatDecimal(ingredient.minimum_stock ?? 0, 2, 2)}{' '}
                                        {ingredient.unit}
                                    </dd>
                                </div>
                            </>
                        )}

                        {canViewBuyPrice && (
                            <div className="rounded-input border border-line bg-primary/5 p-4">
                                <dt className="text-label uppercase text-muted">
                                    Estimasi Harga Satuan
                                </dt>
                                <dd className="mt-1.5 text-body font-medium text-ink">
                                    {(ingredient.standard_price ?? 0) > 0 ? (
                                        `${formatRupiah(ingredient.standard_price ?? 0)} / ${ingredient.unit}`
                                    ) : (
                                        <span className="text-muted">
                                            Belum ditetapkan (mengikuti PO)
                                        </span>
                                    )}
                                </dd>
                            </div>
                        )}

                        <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2 lg:col-span-3">
                            <dt className="text-label uppercase text-muted">
                                Catatan Spesifikasi &amp; Penanganan
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {ingredient.notes ||
                                    'Tidak ada catatan spesifikasi khusus untuk bahan baku ini.'}
                            </dd>
                        </div>
                    </dl>
                </Card>
            </div>
        </ErpLayout>
    );
}
