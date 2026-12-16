import { usePage } from '@inertiajs/react';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import AppLink from '@/Components/Navigation/AppLink';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import type { SupplierProps } from '@/types/supplier';

export default function Show({ supplier }: SupplierProps) {
    const { auth } = usePage().props;

    return (
        <ErpLayout title={`Detail Supplier: ${supplier.name}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Breadcrumb"
                    >
                        <AppLink
                            href={route('suppliers.index')}
                            routeName="suppliers.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar Supplier
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Detail Supplier</span>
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
                            Edit Supplier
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
                                Alamat Kantor / Gudang Supplier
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
            </div>
        </ErpLayout>
    );
}
