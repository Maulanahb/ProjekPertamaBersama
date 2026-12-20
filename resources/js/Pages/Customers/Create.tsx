import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import CustomerForm from '@/Pages/Customers/CustomerForm';

export default function Create() {
    return (
        <ErpLayout title="Tambah Rumah Sakit / Klien">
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
                        <span className="text-primary">Tambah Rumah Sakit</span>
                    </nav>

                    <h1 className="mt-2 text-2xl font-semibold text-ink">
                        Tambah Rumah Sakit / Klien Baru
                    </h1>
                </div>

                <AppLink
                    href={route('customers.index')}
                    routeName="customers.index"
                    className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke Daftar
                </AppLink>
            </div>

            <CustomerForm mode="create" />
        </ErpLayout>
    );
}
