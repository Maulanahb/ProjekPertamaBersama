import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { FormField, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { useFormDraft } from '@/lib/useFormDraft';
import type { Supplier } from '@/types/supplier';

interface SupplierFormData {
    name: string;
    phone: string;
    email: string;
    address: string;
    notes: string;
    is_active: boolean;
}

export default function SupplierForm({ supplier }: { supplier?: Supplier }) {
    const [confirmDelete, setConfirmDelete] = useState(false);
    const deletion = useForm({});
    const initialValues: SupplierFormData = {
        name: supplier?.name ?? '',
        phone: supplier?.phone ?? '',
        email: supplier?.email ?? '',
        address: supplier?.address ?? '',
        notes: supplier?.notes ?? '',
        is_active: supplier?.is_active ?? true,
    };
    const { data, setData, post, put, processing, errors, isDirty } =
        useForm<SupplierFormData>(initialValues);
    const { clearDraft, notice } = useFormDraft<SupplierFormData>({
        key: supplier ? `supplier:edit:${supplier.id}` : 'supplier:create',
        data,
        dirty: isDirty,
        restore: (saved) => {
            setData({
                name: typeof saved.name === 'string' ? saved.name : initialValues.name,
                phone: typeof saved.phone === 'string' ? saved.phone : initialValues.phone,
                email: typeof saved.email === 'string' ? saved.email : initialValues.email,
                address: typeof saved.address === 'string' ? saved.address : initialValues.address,
                notes: typeof saved.notes === 'string' ? saved.notes : initialValues.notes,
                is_active: typeof saved.is_active === 'boolean' ? saved.is_active : initialValues.is_active,
            });
        },
    });
    const title = supplier ? `Ubah Vendor: ${supplier.name}` : 'Tambah Vendor';
    const backRoute = supplier ? 'suppliers.show' : 'suppliers.index';
    const backUrl = route(backRoute, supplier?.id);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (supplier) {
            put(route('suppliers.update', supplier.id), {
                preserveScroll: true,
                onSuccess: () => clearDraft(),
            });
            return;
        }
        post(route('suppliers.store'), {
            preserveScroll: true,
            onSuccess: () => clearDraft(),
        });
    };

    return (
        <ErpLayout title={title}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav className="flex items-center gap-2 text-small font-medium" aria-label="Navigasi lokasi">
                        <AppLink href={route('suppliers.index')} routeName="suppliers.index" className="text-muted transition hover:text-primary">
                            Daftar Vendor
                        </AppLink>
                        <Icon name="chevron-right" className="h-3.5 w-3.5 text-muted" />
                        <span className="text-primary">{`${supplier ? 'Ubah' : 'Tambah'} Vendor`}</span>
                    </nav>
                    <h1 className="mt-2 text-2xl font-semibold text-ink">{supplier ? title : 'Tambah Vendor Baru'}</h1>
                </div>
                <AppLink href={backUrl} routeName={backRoute}
                    className="inline-flex items-center gap-2 rounded-input border border-outline bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5">
                    <Icon name="arrow-left" className="h-4 w-4" />
                    {`Kembali ke ${supplier ? 'Detail' : 'Daftar'}`}
                </AppLink>
            </div>

            {notice}

            <Card className="w-full sm:p-8">
                <form onSubmit={handleSubmit} noValidate className="space-y-6">
                    <p className="text-xs text-muted">
                        <span aria-hidden="true" className="font-semibold text-danger-text">*</span> Menandakan kolom wajib diisi.
                    </p>
                    {Object.keys(errors).length > 0 && (
                        <div className="space-y-2">
                            <p className="font-semibold text-danger-text">Terdapat kesalahan pada formulir:</p>
                            <ErrorSummary errors={errors} />
                        </div>
                    )}
                    <FormField htmlFor="name" label="Nama Vendor / PT / CV / Toko" required error={errors.name}>
                        <TextInput id="name" name="name" required value={data.name}
                            onChange={(event) => setData('name', event.target.value)}
                            placeholder={supplier ? undefined : 'Contoh: PT Unggas Sejahtera, CV Beras Tani Makmur'} />
                    </FormField>
                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <FormField htmlFor="phone" label="Nomor Telepon / WhatsApp" error={errors.phone}>
                            <TextInput id="phone" name="phone" value={data.phone}
                                onChange={(event) => setData('phone', event.target.value)}
                                placeholder={supplier ? undefined : 'Contoh: 081234567890'} />
                        </FormField>
                        <FormField htmlFor="email" label="Alamat Email" error={errors.email}>
                            <TextInput id="email" name="email" type="email" value={data.email}
                                onChange={(event) => setData('email', event.target.value)}
                                placeholder={supplier ? undefined : 'Contoh: kontak@supplier.id'} />
                        </FormField>
                    </div>
                    <FormField htmlFor="address" label="Alamat Lengkap Kantor / Gudang Vendor" error={errors.address}>
                        <TextareaInput id="address" name="address" rows={3} value={data.address}
                            onChange={(event) => setData('address', event.target.value)}
                            placeholder={supplier ? undefined : 'Ketik alamat lengkap jalan, nomor, kecamatan, kota...'} />
                    </FormField>
                    <FormField htmlFor="notes" label="Catatan Pemasokan / Spesialisasi Bahan" error={errors.notes}>
                        <TextareaInput id="notes" name="notes" rows={3} value={data.notes}
                            onChange={(event) => setData('notes', event.target.value)}
                            placeholder={supplier ? undefined : 'Keterangan spesialisasi pasokan bahan, syarat pembayaran, jadwal pengiriman...'} />
                    </FormField>
                    <label className="inline-flex cursor-pointer items-center pt-2">
                        <input id="is_active" type="checkbox" name="is_active" checked={data.is_active}
                            onChange={(event) => setData('is_active', event.target.checked)}
                            className="h-4 w-4 rounded border-muted/50 text-primary focus:ring-primary/20" />
                        <span className="ms-2 text-body font-medium text-ink">Vendor Aktif Bekerjasama dalam Pengadaan</span>
                    </label>
                    <div className="flex flex-wrap items-center justify-end gap-3 border-t border-line pt-6">
                        {supplier && (
                            <button type="button" onClick={() => setConfirmDelete(true)}
                                className="mr-auto text-body font-medium text-danger-text transition hover:underline">
                                Hapus Vendor
                            </button>
                        )}
                        <Button href={backUrl} routeName={backRoute} variant="outline">Batal</Button>
                        <Button type="submit" loading={processing} loadingText="Menyimpan...">
                            {supplier ? 'Simpan Perubahan' : 'Simpan Vendor'}
                        </Button>
                    </div>
                </form>
            </Card>
            {supplier && (
                <ConfirmDialog open={confirmDelete} loading={deletion.processing} tone="danger"
                    eyebrow="Hapus vendor" title="Hapus vendor ini?" subjectLabel="Vendor" subject={supplier.name}
                    message="Apakah Anda yakin ingin menghapus data vendor ini?"
                    detail="Jika vendor sudah memiliki transaksi pengadaan, statusnya akan otomatis dinonaktifkan tanpa menghapus riwayat."
                    confirmLabel="Ya, Hapus Vendor"
                    onCancel={() => setConfirmDelete(false)}
                    onConfirm={() => deletion.delete(route('suppliers.destroy', supplier.id), {
                        onSuccess: () => clearDraft(),
                        onFinish: () => setConfirmDelete(false),
                    })} />
            )}
        </ErpLayout>
    );
}
