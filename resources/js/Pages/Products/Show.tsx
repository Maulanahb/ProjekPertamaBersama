import { usePage } from '@inertiajs/react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatRupiah } from '@/lib/units';
import type { ProductShowProps } from '@/types/product';

function trimQty(value: number): string {
    return value
        .toLocaleString('id-ID', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 3,
        })
        .replace(/,000$/, '');
}

export default function Show({ product, hppBreakdown }: ProductShowProps) {
    const { auth } = usePage().props;
    const canManage = Boolean(auth.permissions['products.manage']);
    const unitLabel = product.unit || 'porsi';
    const recipeItems = product.recipe_items ?? [];
    const hasRecipe = recipeItems.length > 0;
    const isLoss =
        hasRecipe && hppBreakdown.has_selling_price && hppBreakdown.margin < 0;

    return (
        <ErpLayout title={`Detail Menu: ${product.name}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
                    >
                        <AppLink
                            href={route('products.index')}
                            routeName="products.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar Menu
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Detail Menu</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            {product.name}
                        </h1>
                        {product.is_active ? (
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
                        href={route('products.index')}
                        routeName="products.index"
                        className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                    >
                        <Icon name="arrow-left" className="h-4 w-4" />
                        Kembali ke Daftar
                    </AppLink>

                    {canManage && (
                        <AppLink
                            href={route('products.edit', product.id)}
                            routeName="products.edit"
                            className="inline-flex items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark"
                        >
                            Edit Menu
                        </AppLink>
                    )}
                </div>
            </div>

            <div className="space-y-6">
                <FlashAlert />

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="w-full sm:p-8 lg:col-span-2">
                        <p className="text-small text-muted">
                            Terdaftar di sistem sejak{' '}
                            <span className="font-medium text-ink">
                                {product.created_at_formatted ?? '-'}
                            </span>
                        </p>

                        <dl className="mt-6 grid grid-cols-1 gap-4 border-t border-line pt-6 md:grid-cols-2">
                            <div className="rounded-input border border-line bg-primary/5 p-4">
                                <dt className="text-label uppercase text-muted">
                                    Harga Jual Menu
                                </dt>
                                <dd className="mt-1.5 text-body font-medium text-ink">
                                    {product.formatted_price} / {unitLabel}
                                </dd>
                            </div>

                            <div className="rounded-input border border-line bg-primary/5 p-4">
                                <dt className="text-label uppercase text-muted">
                                    Satuan Penyajian
                                </dt>
                                <dd className="mt-1.5 text-body font-medium capitalize text-ink">
                                    {unitLabel}
                                </dd>
                            </div>

                            <div className="rounded-input border border-line bg-primary/5 p-4">
                                <dt className="text-label uppercase text-muted">
                                    Estimasi HPP / {unitLabel}
                                </dt>
                                <dd className="mt-1.5 flex flex-wrap items-center gap-2 text-body font-semibold text-ink">
                                    {!hasRecipe ? (
                                        <span className="text-muted">
                                            Belum ada resep
                                        </span>
                                    ) : (
                                        <>
                                            <span>
                                                {formatRupiah(hppBreakdown.hpp)}
                                            </span>
                                            {hppBreakdown.missing_price_count >
                                                0 && (
                                                <span className="rounded-full bg-warning-bg px-2 py-0.5 text-[11px] font-medium text-warning-text">
                                                    {
                                                        hppBreakdown.missing_price_count
                                                    }{' '}
                                                    bahan belum ada harga
                                                </span>
                                            )}
                                        </>
                                    )}
                                </dd>
                            </div>

                            <div
                                className={`rounded-input border p-4 ${
                                    isLoss
                                        ? 'border-danger-text/30 bg-danger-bg/60'
                                        : 'border-line bg-primary/5'
                                }`}
                            >
                                <dt className="text-label uppercase text-muted">
                                    Estimasi Margin Kotor Bahan
                                </dt>
                                <dd
                                    className={`mt-1.5 text-body font-semibold ${
                                        !hppBreakdown.has_selling_price
                                            ? 'text-muted'
                                            : hppBreakdown.margin >= 0
                                              ? 'text-success-text'
                                              : 'text-danger-text'
                                    }`}
                                >
                                    {!hasRecipe ? (
                                        <span className="font-medium text-muted">
                                            -
                                        </span>
                                    ) : !hppBreakdown.has_selling_price ? (
                                        <span className="font-medium text-muted">
                                            Harga jual belum diatur
                                        </span>
                                    ) : (
                                        <>
                                            {formatRupiah(hppBreakdown.margin)}{' '}
                                            <span className="text-small font-medium">
                                                (
                                                {hppBreakdown.margin_percent.toLocaleString(
                                                    'id-ID',
                                                    {
                                                        minimumFractionDigits: 1,
                                                        maximumFractionDigits: 1,
                                                    },
                                                )}
                                                %)
                                            </span>
                                        </>
                                    )}
                                </dd>
                                <p className="mt-1 text-[11px] text-muted">
                                    HPP bahan baku saja — belum termasuk tenaga
                                    kerja &amp; overhead.
                                </p>
                                {isLoss && (
                                    <div
                                        className="mt-2.5 flex items-start gap-2 rounded-lg border border-danger-text/20 bg-danger-bg px-3 py-2 text-xs font-medium text-danger-text"
                                        role="alert"
                                    >
                                        <Icon
                                            name="alert"
                                            className="mt-0.5 h-3.5 w-3.5 shrink-0"
                                        />
                                        <span>
                                            Peringatan: Estimasi HPP bahan
                                            melebihi harga jual (potensi rugi{' '}
                                            {formatRupiah(
                                                Math.abs(hppBreakdown.margin),
                                            )}{' '}
                                            per {unitLabel}). Evaluasi takaran
                                            resep atau harga jual.
                                        </span>
                                    </div>
                                )}
                            </div>

                            <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                                <dt className="text-label uppercase text-muted">
                                    Deskripsi Menu &amp; Saran Penyajian
                                </dt>
                                <dd className="mt-1.5 text-body font-medium text-ink">
                                    {product.description ||
                                        'Tidak ada deskripsi atau catatan khusus untuk menu ini.'}
                                </dd>
                            </div>

                            <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                                <dt className="text-label uppercase text-muted">
                                    Terakhir Diubah
                                </dt>
                                <dd className="mt-1.5 text-body font-medium text-ink">
                                    {product.updated_at_formatted ?? '-'}
                                </dd>
                            </div>
                        </dl>
                    </Card>

                    <Card className="w-full sm:p-8">
                        <div className="border-b border-line pb-4">
                            <h2 className="text-lg font-semibold text-ink">
                                Informasi Nilai Gizi
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Per 1 {unitLabel} &middot; dikelola Ahli Gizi
                            </p>
                        </div>

                        <dl className="divide-y divide-line text-body">
                            <div className="flex items-center justify-between py-3">
                                <dt className="text-muted">Energi Kalori</dt>
                                <dd className="font-medium text-ink">
                                    {Math.round(product.calories).toLocaleString(
                                        'en-US',
                                    )}{' '}
                                    kkal
                                </dd>
                            </div>
                            <div className="flex items-center justify-between py-3">
                                <dt className="text-muted">Protein</dt>
                                <dd className="font-medium text-ink">
                                    {product.protein.toFixed(1)} g
                                </dd>
                            </div>
                            <div className="flex items-center justify-between py-3">
                                <dt className="text-muted">Lemak Total</dt>
                                <dd className="font-medium text-ink">
                                    {product.fat.toFixed(1)} g
                                </dd>
                            </div>
                            <div className="flex items-center justify-between py-3">
                                <dt className="text-muted">
                                    Karbohidrat Total
                                </dt>
                                <dd className="font-medium text-ink">
                                    {product.carbohydrates.toFixed(1)} g
                                </dd>
                            </div>
                            <div className="flex items-center justify-between py-3">
                                <dt className="text-muted">Serat Pangan</dt>
                                <dd className="font-medium text-ink">
                                    {product.dietary_fiber.toFixed(1)} g
                                </dd>
                            </div>
                        </dl>
                    </Card>
                </div>

                <Card padding={false} className="overflow-hidden">
                    <div className="flex flex-col gap-4 border-b border-line px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="text-lg font-semibold text-ink">
                                Komposisi Resep Bahan Baku
                            </h2>
                            <p className="mt-0.5 text-small text-muted">
                                Rincian takaran bahan mentah untuk memproduksi 1{' '}
                                {unitLabel} hidangan ini.
                            </p>
                        </div>

                        {canManage && (
                            <AppLink
                                href={route('products.recipe.edit', product.id)}
                                routeName="products.recipe.edit"
                                className="inline-flex shrink-0 items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark"
                            >
                                Kelola Resep
                            </AppLink>
                        )}
                    </div>

                    {hasRecipe ? (
                        <>
                            <div className="table-region">
                                <table className="min-w-full text-body">
                                    <thead className="bg-primary/5">
                                        <tr>
                                            <th className="w-12 px-6 py-3.5 text-center text-label uppercase text-muted">
                                                #
                                            </th>
                                            <th className="px-6 py-3.5 text-left text-label uppercase text-muted">
                                                Nama Bahan Baku
                                            </th>
                                            <th className="px-6 py-3.5 text-left text-label uppercase text-muted">
                                                Takaran / 1 {unitLabel}
                                            </th>
                                            <th className="px-6 py-3.5 text-left text-label uppercase text-muted">
                                                Satuan Resep
                                            </th>
                                            <th className="px-6 py-3.5 text-left text-label uppercase text-muted">
                                                Satuan Baku Gudang
                                            </th>
                                            <th className="px-6 py-3.5 text-right text-label uppercase text-muted">
                                                Harga Satuan
                                            </th>
                                            <th className="px-6 py-3.5 text-right text-label uppercase text-muted">
                                                Biaya / 1 {unitLabel}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line bg-white">
                                        {recipeItems.map((item, index) => {
                                            const costInfo =
                                                hppBreakdown.item_costs[
                                                    item.id
                                                ] ?? {
                                                    unit_cost: 0,
                                                    line_cost: 0,
                                                    has_price: false,
                                                };

                                            return (
                                                <tr
                                                    key={item.id}
                                                    className="transition hover:bg-primary/5"
                                                >
                                                    <td className="px-6 py-4 text-center text-small text-muted">
                                                        {index + 1}
                                                    </td>
                                                    <td className="whitespace-nowrap px-6 py-4">
                                                        {item.ingredient ? (
                                                            <>
                                                                <AppLink
                                                                    href={route(
                                                                        'ingredients.show',
                                                                        item
                                                                            .ingredient
                                                                            .id,
                                                                    )}
                                                                    routeName="ingredients.show"
                                                                    className="font-medium text-ink transition hover:text-primary"
                                                                >
                                                                    {
                                                                        item
                                                                            .ingredient
                                                                            .name
                                                                    }
                                                                </AppLink>
                                                                {item.ingredient
                                                                    .category && (
                                                                    <div className="text-small text-muted">
                                                                        {
                                                                            item
                                                                                .ingredient
                                                                                .category
                                                                        }
                                                                    </div>
                                                                )}
                                                            </>
                                                        ) : (
                                                            <span className="text-muted">
                                                                -
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="whitespace-nowrap px-6 py-4 font-medium text-ink">
                                                        {trimQty(
                                                            item.quantity_per_unit,
                                                        )}
                                                    </td>
                                                    <td className="whitespace-nowrap px-6 py-4 text-ink">
                                                        {item.unit}
                                                    </td>
                                                    <td className="whitespace-nowrap px-6 py-4 text-muted">
                                                        {item.ingredient
                                                            ?.unit ?? '-'}
                                                    </td>
                                                    <td className="whitespace-nowrap px-6 py-4 text-right text-muted">
                                                        {costInfo.has_price ? (
                                                            `${formatRupiah(costInfo.unit_cost)} / ${item.ingredient?.unit ?? ''}`
                                                        ) : (
                                                            <span className="italic text-warning-text">
                                                                Harga belum
                                                                diatur
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="whitespace-nowrap px-6 py-4 text-right font-medium text-ink">
                                                        {costInfo.has_price ? (
                                                            formatRupiah(
                                                                costInfo.line_cost,
                                                            )
                                                        ) : (
                                                            <span className="text-muted">
                                                                -
                                                            </span>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            <div className="flex flex-col gap-2 border-t border-line bg-primary/5 px-6 py-4 text-small text-muted sm:flex-row sm:items-center sm:justify-between">
                                <span>
                                    Total:{' '}
                                    <span className="font-medium text-ink">
                                        {recipeItems.length}
                                    </span>{' '}
                                    jenis bahan baku mentah terdaftar.
                                </span>
                                <span className="font-medium text-ink">
                                    Estimasi Total HPP / {unitLabel}:{' '}
                                    <span className="font-semibold text-primary">
                                        {formatRupiah(hppBreakdown.hpp)}
                                    </span>
                                </span>
                            </div>
                        </>
                    ) : (
                        <div className="px-6 py-12 text-center">
                            <p className="font-medium text-ink">
                                Menu ini belum memiliki komposisi resep bahan
                                baku.
                            </p>
                            <p className="mx-auto mt-1 max-w-md text-small text-muted">
                                Tentukan takaran bahan baku mentah agar sistem
                                dapat menghitung kebutuhan logistik secara
                                otomatis pada rencana produksi.
                            </p>
                            {canManage && (
                                <div className="mt-4">
                                    <AppLink
                                        href={route(
                                            'products.recipe.edit',
                                            product.id,
                                        )}
                                        routeName="products.recipe.edit"
                                        className="inline-flex items-center gap-2 rounded-input bg-primary px-4 py-2.5 text-label uppercase text-white transition hover:bg-primary-dark"
                                    >
                                        Susun Resep Sekarang
                                    </AppLink>
                                </div>
                            )}
                        </div>
                    )}
                </Card>
            </div>
        </ErpLayout>
    );
}
