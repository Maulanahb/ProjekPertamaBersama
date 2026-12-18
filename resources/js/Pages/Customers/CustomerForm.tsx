import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import {
    FORM_INPUT_CLASS,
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
    city: string;
    preferred_intake_channel: string;
    payment_term_days: number;
    phone: string;
    email: string;
    address: string;
    notes: string;
    is_active: boolean;
}

const CHANNEL_OPTIONS = [
    { value: 'pdf', label: 'PDF (SIMRS / Surat PO)' },
    { value: 'image', label: 'Foto / Gambar PO' },
    { value: 'text', label: 'Teks Pesan (WhatsApp)' },
    { value: 'excel', label: 'File Excel / CSV' },
    { value: 'portal', label: 'Portal Web RS' },
    { value: 'api', label: 'Integrasi API SIMRS' },
    { value: 'manual', label: 'Input Manual' },
];

export default function CustomerForm({ mode, customer }: CustomerFormProps) {
    const isEdit = mode === 'edit' && customer !== undefined;

    const { data, setData, post, put, processing, errors } =
        useForm<CustomerFormData>({
            name: customer?.name ?? '',
            city: customer?.city ?? '',
            preferred_intake_channel:
                customer?.preferred_intake_channel ?? 'pdf',
            payment_term_days: customer?.payment_term_days ?? 30,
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
                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <FormField
                            htmlFor="name"
                            label="Nama Rumah Sakit / Klien"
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
                                placeholder="Contoh: RSUD Kanjuruhan, RS Panti Nirmala Malang"
                            />
                        </FormField>

                        <FormField
                            htmlFor="city"
                            label="Kota / Wilayah"
                            error={errors.city}
                        >
                            <TextInput
                                id="city"
                                type="text"
                                name="city"
                                value={data.city}
                                onChange={(event) =>
                                    setData('city', event.target.value)
                                }
                                placeholder="Contoh: Malang, Kepanjen, Pasuruan, Denpasar"
                            />
                        </FormField>
                    </div>

                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <FormField
                            htmlFor="preferred_intake_channel"
                            label="Kanal Pengiriman PO Utama"
                            error={errors.preferred_intake_channel}
                        >
                            <select
                                id="preferred_intake_channel"
                                name="preferred_intake_channel"
                                value={data.preferred_intake_channel}
                                onChange={(event) =>
                                    setData(
                                        'preferred_intake_channel',
                                        event.target.value,
                                    )
                                }
                                className={FORM_INPUT_CLASS}
                            >
                                {CHANNEL_OPTIONS.map((opt) => (
                                    <option key={opt.value} value={opt.value}>
                                        {opt.label}
                                    </option>
                                ))}
                            </select>
                        </FormField>

                        <FormField
                            htmlFor="payment_term_days"
                            label="Termin Pembayaran / TOP (Hari)"
                            error={errors.payment_term_days}
                        >
                            <TextInput
                                id="payment_term_days"
                                type="number"
                                name="payment_term_days"
                                min={0}
                                max={180}
                                value={data.payment_term_days}
                                onChange={(event) =>
                                    setData(
                                        'payment_term_days',
                                        Number(event.target.value || 0),
                                    )
                                }
                            />
                        </FormField>
                    </div>

                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                        <FormField
                            htmlFor="phone"
                            label="Nomor Telepon / WhatsApp PIC Instalasi Gizi"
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
                            label="Alamat Email Procurement / Finance RS"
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
                                placeholder="Contoh: logistik@rumahsakit.id"
                            />
                        </FormField>
                    </div>

                    <FormField
                        htmlFor="address"
                        label="Alamat Pengiriman / Loading Dock Rumah Sakit"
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
                            placeholder="Ketik alamat lengkap rumah sakit, pintu penerimaan logistik / instalasi gizi..."
                        />
                    </FormField>

                    <FormField
                        htmlFor="notes"
                        label="Catatan Khusus Pengiriman / Standar Penerimaan"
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
                            placeholder="Contoh: Kirim bahan segar pukul 05:30 WIB, wajib sertakan Nota cetak 2 rangkap..."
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
                            <span>Rumah Sakit / Klien Aktif Berkontrak</span>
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
                            {isEdit
                                ? 'Simpan Perubahan'
                                : 'Simpan Rumah Sakit'}
                        </Button>
                    </div>
                </form>
            </Card>
        </div>
    );
}
