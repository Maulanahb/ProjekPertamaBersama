import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import CustomerForm from '@/Pages/Customers/CustomerForm';
import type { CustomerEditProps } from '@/types/customer';

export default function Edit({ customer }: CustomerEditProps) {
    return (
        <ErpLayout title={`Edit Rumah Sakit: ${customer.name}`}>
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
                        <span className="text-primary">Edit Rumah Sakit</span>
                    </nav>

                    <h1 className="mt-2 text-2xl font-semibold text-ink">
                        Edit Rumah Sakit: {customer.name}
                    </h1>
                    <p className="mt-1 text-small text-muted">
                        Perbarui data kontak, kanal PO, termin pembayaran, atau
                        alamat pengiriman rumah sakit.
                    </p>
                </div>

                <AppLink
                    href={route('customers.show', customer.id)}
                    routeName="customers.show"
                    className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke Detail
                </AppLink>
            </div>

            <CustomerForm mode="edit" customer={customer} />
        </ErpLayout>
    );
}
