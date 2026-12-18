import { usePage } from '@inertiajs/react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import type { CustomerShowProps } from '@/types/customer';

export default function Show({ customer }: CustomerShowProps) {
    const { auth } = usePage().props;

    return (
        <ErpLayout title={`Detail Rumah Sakit: ${customer.name}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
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
                                Kota / Wilayah
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {customer.city || '-'}
                            </dd>
                        </div>

                        <div className="rounded-input border border-line bg-primary/5 p-4">
                            <dt className="text-label uppercase text-muted">
                                Kanal PO Utama &amp; Termin
                            </dt>
                            <dd className="mt-1.5 text-body font-medium text-ink">
                                {(customer.preferred_intake_channel || 'manual').toUpperCase()}{' '}
                                &middot; TOP {customer.payment_term_days ?? 30}{' '}
                                hari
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
            </div>
        </ErpLayout>
    );
}
