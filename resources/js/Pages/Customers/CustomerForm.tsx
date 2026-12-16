import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import {
    FormField,
    TextareaInput,
    TextInput,
} from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import type { Customer } from '@/types/customer';

export interface CustomerFormProps {
    mode: 'create' | 'edit';
    customer?: Customer;
}

interface CustomerFormData {
    name: string;
    phone: string;
    email: string;
    address: string;
    notes: string;
    is_active: boolean;
}

export default function CustomerForm({ mode, customer }: CustomerFormProps) {
    const isEdit = mode === 'edit' && customer !== undefined;

    const { data, setData, post, put, processing, errors } =
        useForm<CustomerFormData>({
            name: customer?.name ?? '',
            phone: customer?.phone ?? '',
            email: customer?.email ?? '',
            address: customer?.address ?? '',
            notes: customer?.notes ?? '',
            is_active: isEdit ? customer.is_active : true,
        });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (isEdit) {
            put(route('customers.update', customer.id), {
                preserveScroll: true,
            });
            return;
        }

        post(route('customers.store'), {
            preserveScroll: true,
        });
    };

    const cancelHref = isEdit
        ? route('customers.show', customer.id)
        : route('customers.index');
    const cancelRouteName = isEdit ? 'customers.show' : 'customers.index';

    return (
        <div className="space-y-6">
            <ErrorSummary errors={errors} />

            <Card className="w-full">
                <form onSubmit={handleSubmit} noValidate className="space-y-6">
                    <FormField
                        htmlFor="name"
                        label="Nama Pelanggan / Sekolah / Instansi"
                        required
                        error={errors.name}
                    >
                        <TextInput
                            id="name"
                            type="text"
                            name="name"
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            required
                            placeholder="Contoh: SDIT Insan Mandiri, PT Citra Perkasa"
                        />
                    </FormField>

                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <FormField
                            htmlFor="phone"
                            label="Nomor Telepon / WhatsApp PIC"
                            error={errors.phone}
                        >
                            <TextInput
                                id="phone"
                                type="text"
                                name="phone"
                                value={data.phone}
                                onChange={(event) =>
                                    setData('phone', event.target.value)
                                }
                                placeholder="Contoh: 082112345678"
                            />
                        </FormField>

                        <FormField
                            htmlFor="email"
                            label="Alamat Email"
                            error={errors.email}
                        >
                            <TextInput
                                id="email"
                                type="email"
                                name="email"
                                value={data.email}
                                onChange={(event) =>
                                    setData('email', event.target.value)
                                }
                                placeholder="Contoh: kontak@sekolah.sch.id"
                            />
                        </FormField>
                    </div>

                    <FormField
                        htmlFor="address"
                        label="Alamat Penerimaan / Acara Katering"
                        error={errors.address}
                    >
                        <TextareaInput
                            id="address"
                            name="address"
                            rows={3}
                            value={data.address}
                            onChange={(event) =>
                                setData('address', event.target.value)
                            }
                            placeholder="Ketik alamat lengkap gedung, jalan, nomor, lantai, patokan penerimaan..."
                        />
                    </FormField>

                    <FormField
                        htmlFor="notes"
                        label="Catatan Khusus / Preferensi Menu / Pantangan Alergi"
                        error={errors.notes}
                    >
                        <TextareaInput
                            id="notes"
                            name="notes"
                            rows={3}
                            value={data.notes}
                            onChange={(event) =>
                                setData('notes', event.target.value)
                            }
                            placeholder="Contoh: Menu tanpa santan, preferensi sayur dipisah, pengantaran maksimal pukul 11:00 WIB..."
                        />
                    </FormField>

                    <div>
                        <label
                            htmlFor="is_active"
                            className="inline-flex cursor-pointer items-center gap-2.5 text-body text-ink"
                        >
                            <input
                                id="is_active"
                                type="checkbox"
                                name="is_active"
                                checked={data.is_active}
                                onChange={(event) =>
                                    setData('is_active', event.target.checked)
                                }
                                className="h-4 w-4 rounded border-line text-primary focus:ring-primary"
                            />
                            <span>Pelanggan Aktif Memesan Katering</span>
                        </label>
                    </div>

                    <div className="flex items-center justify-end gap-3 border-t border-line pt-6">
                        <AppLink
                            href={cancelHref}
                            routeName={cancelRouteName}
                            className="rounded-input border border-line bg-white px-5 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
                        >
                            Batal
                        </AppLink>
                        <Button
                            type="submit"
                            loading={processing}
                            loadingText="Menyimpan..."
                        >
                            {isEdit ? 'Simpan Perubahan' : 'Simpan Pelanggan'}
                        </Button>
                    </div>
                </form>
            </Card>
        </div>
    );
}
