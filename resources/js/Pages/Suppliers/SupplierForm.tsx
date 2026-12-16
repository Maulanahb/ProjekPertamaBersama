import { Form, useForm } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { FormField, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import type { Supplier } from '@/types/supplier';

export default function SupplierForm({ supplier }: { supplier?: Supplier }) {
    const [confirmDelete, setConfirmDelete] = useState(false);
    const deletion = useForm({});
    const title = supplier ? `Edit Supplier: ${supplier.name}` : 'Tambah Supplier';
    const backRoute = supplier ? 'suppliers.show' : 'suppliers.index';
    const backUrl = route(backRoute, supplier?.id);

    return (
        <ErpLayout title={title}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav className="flex items-center gap-2 text-small font-medium" aria-label="Breadcrumb">
                        <AppLink href={route('suppliers.index')} routeName="suppliers.index" className="text-muted transition hover:text-primary">
                            Daftar Supplier
                        </AppLink>
                        <Icon name="chevron-right" className="h-3.5 w-3.5 text-muted" />
                        <span className="text-primary">{supplier ? 'Edit' : 'Tambah'} Supplier</span>
                    </nav>
                    <h1 className="mt-2 text-2xl font-semibold text-ink">{supplier ? title : 'Tambah Supplier Baru'}</h1>
                </div>
                <AppLink href={backUrl} routeName={backRoute}
                    className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5">
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke {supplier ? 'Detail' : 'Daftar'}
                </AppLink>
            </div>

            <Card className="w-full sm:p-8">
                <Form action={supplier ? route('suppliers.update', supplier.id) : route('suppliers.store')}
                    method={supplier ? 'put' : 'post'} noValidate className="space-y-6"
                    transform={(fields) => ({ ...fields, is_active: fields.is_active ?? '0' })}>
                    {({ errors, processing }) => (
                        <>
                            {Object.keys(errors).length > 0 && (
                                <div className="space-y-2">
                                    <p className="font-semibold text-danger-text">Terdapat kesalahan pada formulir:</p>
                                    <ErrorSummary errors={errors} />
                                </div>
                            )}
                            <FormField htmlFor="name" label="Nama Supplier / PT / CV / Toko" required error={errors.name}>
                                <TextInput id="name" name="name" required defaultValue={supplier?.name}
                                    placeholder={supplier ? undefined : 'Contoh: PT Unggas Sejahtera, CV Beras Tani Makmur'} />
                            </FormField>
                            <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                                <FormField htmlFor="phone" label="Nomor Telepon / WhatsApp" error={errors.phone}>
                                    <TextInput id="phone" name="phone" defaultValue={supplier?.phone ?? ''}
                                        placeholder={supplier ? undefined : 'Contoh: 081234567890'} />
                                </FormField>
                                <FormField htmlFor="email" label="Alamat Email" error={errors.email}>
                                    <TextInput id="email" name="email" type="email" defaultValue={supplier?.email ?? ''}
                                        placeholder={supplier ? undefined : 'Contoh: kontak@supplier.id'} />
                                </FormField>
                            </div>
                            <FormField htmlFor="address" label="Alamat Lengkap Kantor / Gudang Supplier" error={errors.address}>
                                <TextareaInput id="address" name="address" rows={3} defaultValue={supplier?.address ?? ''}
                                    placeholder={supplier ? undefined : 'Ketik alamat lengkap jalan, nomor, kecamatan, kota...'} />
                            </FormField>
                            <FormField htmlFor="notes" label="Catatan Pemasokan / Spesialisasi Bahan" error={errors.notes}>
                                <TextareaInput id="notes" name="notes" rows={3} defaultValue={supplier?.notes ?? ''}
                                    placeholder={supplier ? undefined : 'Keterangan spesialisasi pasokan bahan, syarat pembayaran, jadwal pengiriman...'} />
                            </FormField>
                            <label className="inline-flex cursor-pointer items-center pt-2">
                                <input id="is_active" type="checkbox" name="is_active" value="1" defaultChecked={supplier?.is_active ?? true}
                                    className="h-4 w-4 rounded border-muted/50 text-primary focus:ring-primary/20" />
                                <span className="ms-2 text-body font-medium text-ink">Supplier Aktif Bekerjasama dalam Pengadaan</span>
                            </label>
                            <div className="flex flex-wrap items-center justify-end gap-3 border-t border-line pt-6">
                                {supplier && (
                                    <button type="button" onClick={() => setConfirmDelete(true)}
                                        className="mr-auto text-body font-medium text-danger-text transition hover:underline">
                                        Hapus Supplier
                                    </button>
                                )}
                                <Button href={backUrl} routeName={backRoute} variant="outline">Batal</Button>
                                <Button type="submit" loading={processing} loadingText="Menyimpan...">
                                    {supplier ? 'Simpan Perubahan' : 'Simpan Supplier'}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </Card>
            {supplier && (
                <ConfirmDialog open={confirmDelete} loading={deletion.processing} tone="danger"
                    eyebrow="Hapus supplier" title="Hapus supplier ini?" subjectLabel="Supplier" subject={supplier.name}
                    message="Apakah Anda yakin ingin menghapus data supplier ini?"
                    detail="Jika supplier sudah memiliki transaksi pengadaan, statusnya akan otomatis dinonaktifkan tanpa menghapus riwayat."
                    confirmLabel="Ya, Hapus Supplier"
                    onCancel={() => setConfirmDelete(false)}
                    onConfirm={() => deletion.delete(route('suppliers.destroy', supplier.id), { onFinish: () => setConfirmDelete(false) })} />
            )}
        </ErpLayout>
    );
}
