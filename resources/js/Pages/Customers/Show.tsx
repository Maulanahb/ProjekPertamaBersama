import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatRupiah } from '@/lib/units';
import type { CustomerShowProps } from '@/types/customer';

export default function Show({ customer, activePricePeriod = null, contractPrices = [] }: CustomerShowProps) {
    const { auth } = usePage().props;
    const [priceSearch, setPriceSearch] = useState('');

    const filteredPrices = priceSearch.trim()
        ? contractPrices.filter((row) =>
              `#${row.ingredient_id} ${row.name} ${row.unit}`.toLowerCase().includes(priceSearch.trim().toLowerCase()),
          )
        : contractPrices;

    const now = new Date();
    const mm = String(now.getMonth() + 1).padStart(2, '0');
    const yy = String(now.getFullYear()).slice(-2);
    const dd = String(now.getDate()).padStart(2, '0');
    const yyyy = String(now.getFullYear());
    const poPreview = customer.nota_code
        ? `PO-01${mm}${yy}-${customer.nota_code}`
        : `PO-${yyyy}${mm}${dd}-XXXXXXXXXXXX`;
    const notaPreview = customer.nota_code
        ? `01${mm}${yy}-${customer.nota_code}`
        : `NT-${yyyy}${mm}${dd}-0001`;

    return (
        <ErpLayout title={`Detail Rumah Sakit: ${customer.name}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Navigasi lokasi"
                    >
                        <AppLink
                            href={route('customers.index')}
                            routeName="customers.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar Rumah Sakit
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Detail Rumah Sakit</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            {customer.name}
                        </h1>
                        {customer.is_active ? (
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
                        href={route('customers.index')}
                        routeName="customers.index"
                        className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                    >
                        <Icon name="arrow-left" className="h-4 w-4" />
                        Kembali ke Daftar
                    </AppLink>

                    {auth.permissions['customers.update'] && (
                        <AppLink
                            href={route('customers.edit', customer.id)}
                            routeName="customers.edit"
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
                            Edit Rumah Sakit
                        </AppLink>
                    )}
                </div>
            </div>

            <div className="space-y-6">
                <FlashAlert />

                <Card className="w-full">
                    <p className="text-small text-muted">
                        Terdaftar di sistem sejak{' '}
                        <span className="font-medium text-ink">
                            {customer.created_at_formatted ?? '-'}
                        </span>
                    </p>

                    <dl className="mt-6 grid grid-cols-1 gap-4 border-t border-line pt-6 md:grid-cols-2">
                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Kota / Wilayah &amp; Kode Nota
                            </dt>
                            <dd className="mt-1.5 flex flex-wrap items-center gap-2 text-body font-medium text-ink">
                                <span>{customer.city || '-'}</span>
                                {customer.nota_code ? (
                                    <Badge variant="info" className="font-mono">
                                        {customer.nota_code}
                                    </Badge>
                                ) : (
                                    <span className="text-xs font-normal text-muted">
                                        Belum ada kode nota
                                    </span>
                                )}
                            </dd>
                            <dd className="mt-1.5 font-mono text-xs tabular-nums text-muted">
                                {`PO: ${poPreview} · Nota: ${notaPreview}`}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Kanal PO Utama &amp; Termin
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {`${(customer.preferred_intake_channel || 'manual').toUpperCase()} · TOP ${customer.payment_term_days ?? 30} hari`}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Nomor Telepon / WhatsApp PIC
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {customer.phone || '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Alamat Email
                            </dt>
                            <dd className="mt-1.5 break-all text-body font-medium text-ink">
                                {customer.email || '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                            <dt className="text-label uppercase text-muted">
                                Alamat Pengiriman / Loading Dock
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {customer.address || '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4 md:col-span-2">
                            <dt className="text-label uppercase text-muted">
                                Catatan Khusus Pengiriman &amp; Penerimaan
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {customer.notes ||
                                    'Tidak ada catatan khusus untuk rumah sakit ini.'}
                            </dd>
                        </div>
                    </dl>
                </Card>

                {/* Daftar Harga Kontrak Aktif per Rumah Sakit */}
                <Card className="w-full">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-base font-bold text-ink">Daftar Harga Kontrak Aktif</h2>
                                {activePricePeriod ? (
                                    <Badge variant="success">
                                        {`${formatCompactDate(activePricePeriod.starts_on)} — ${formatCompactDate(activePricePeriod.ends_on)} · ${activePricePeriod.items_count} barang`}
                                    </Badge>
                                ) : (
                                    <Badge variant="warning">Belum ada periode terbit</Badge>
                                )}
                            </div>
                            <p className="mt-1 text-xs text-muted">
                                Harga jual kontrak khusus untuk rumah sakit ini (otomatis dipakai saat Intake PO &amp; Nota).
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {activePricePeriod && (
                                <>
                                    <a
                                        href={`/admin/price-periods/${activePricePeriod.id}/export?format=xlsx`}
                                        className="inline-flex min-h-8 items-center gap-1.5 rounded-[20px] border border-line bg-white px-3.5 py-1.5 text-xs font-medium text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                    >
                                        <Icon name="table" className="h-3.5 w-3.5 text-success-text" />
                                        <span>Unduh Excel</span>
                                    </a>
                                    <a
                                        href={`/admin/price-periods/${activePricePeriod.id}/pdf`}
                                        className="inline-flex min-h-8 items-center gap-1.5 rounded-[20px] border border-line bg-white px-3.5 py-1.5 text-xs font-medium text-ink transition-colors hover:bg-[#F5F7FA] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                                    >
                                        <Icon name="file" className="h-3.5 w-3.5 text-primary" />
                                        <span>Unduh PDF</span>
                                    </a>
                                </>
                            )}
                            <Button
                                variant="outline"
                                size="sm"
                                href={route('admin.price-periods.index', {
                                    customer_id: customer.id,
                                })}
                                routeName="admin.price-periods.index"
                            >
                                <Icon name="pencil" className="h-3.5 w-3.5" />
                                <span>Kelola Periode Harga</span>
                            </Button>
                        </div>
                    </div>

                    {contractPrices.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted">
                            Belum ada daftar harga kontrak terbit untuk rumah sakit ini.
                        </p>
                    ) : (
                        <div className="mt-4 space-y-3">
                            <div className="relative max-w-sm">
                                <Icon
                                    name="search"
                                    className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"
                                />
                                <input
                                    type="search"
                                    aria-label="Cari bahan harga kontrak"
                                    placeholder={`Cari dari ${contractPrices.length} bahan kontrak...`}
                                    value={priceSearch}
                                    onChange={(e) => setPriceSearch(e.target.value)}
                                    className="h-9 w-full rounded-full border border-line bg-white pl-9 pr-4 text-xs text-ink focus:border-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                                />
                            </div>

                            <div
                                tabIndex={0}
                                role="region"
                                aria-label="Tabel harga kontrak rumah sakit"
                                className="max-h-96 overflow-auto rounded-xl border border-line"
                            >
                                <table className="w-full min-w-[520px] text-left text-sm tabular-nums">
                                    <thead className="sticky top-0 border-b border-line bg-[#F8FAFC] text-xs font-semibold uppercase tracking-wider text-muted">
                                        <tr>
                                            <th scope="col" className="px-4 py-2.5">Bahan Makanan</th>
                                            <th scope="col" className="px-3 py-2.5">Satuan</th>
                                            <th scope="col" className="px-4 py-2.5 text-right">Harga Kontrak (Rp)</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-line">
                                        {filteredPrices.length === 0 ? (
                                            <tr>
                                                <td colSpan={3} className="px-4 py-6 text-center text-xs text-muted">
                                                    Tidak ada bahan yang cocok dengan pencarian.
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredPrices.map((row) => (
                                                <tr key={row.ingredient_id} className="hover:bg-[#F8FAFC]">
                                                    <td className="px-4 py-2 font-medium text-ink">
                                                        <span className="mr-1.5 text-xs text-muted">#{row.ingredient_id}</span>
                                                        {row.name}
                                                    </td>
                                                    <td className="px-3 py-2 text-xs text-muted">{row.unit}</td>
                                                    <td className="px-4 py-2 text-right font-semibold text-ink">
                                                        {formatRupiah(row.price)}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </Card>
            </div>
        </ErpLayout>
    );
}
