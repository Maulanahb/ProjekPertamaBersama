import { useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import {
    FORM_INPUT_CLASS,
    FormField,
    RequiredFieldsLegend,
    TextareaInput,
    TextInput,
} from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import { useFormDraft } from '@/lib/useFormDraft';
import type { Customer } from '@/types/customer';

export interface CustomerFormProps {
    mode: 'create' | 'edit';
    customer?: Customer;
}

interface CustomerFormData {
    name: string;
    city: string;
    nota_code: string;
    preferred_intake_channel: string;
    payment_term_days: number;
    phone: string;
    email: string;
    address: string;
    notes: string;
    is_active: boolean;
}

const CHANNEL_OPTIONS = [
    { value: 'pdf', label: 'PDF / Surat PO' },
    { value: 'image', label: 'Foto / Gambar PO' },
    { value: 'text', label: 'Teks Pesan (WhatsApp)' },
    { value: 'excel', label: 'File Excel / CSV' },
    { value: 'portal', label: 'Portal Web RS' },
    { value: 'manual', label: 'Input Manual' },
];

export default function CustomerForm({ mode, customer }: CustomerFormProps) {
    const isEdit = mode === 'edit' && customer !== undefined;
    const [notaCodeTouched, setNotaCodeTouched] = useState(false);

    const initialValues: CustomerFormData = {
        name: customer?.name ?? '',
        city: customer?.city ?? '',
        nota_code: customer?.nota_code ?? '',
        preferred_intake_channel:
            customer?.preferred_intake_channel ?? 'pdf',
        payment_term_days: customer?.payment_term_days ?? 30,
        phone: customer?.phone ?? '',
        email: customer?.email ?? '',
        address: customer?.address ?? '',
        notes: customer?.notes ?? '',
        is_active: isEdit ? customer.is_active : true,
    };

    const {
        data,
        setData,
        post,
        put,
        processing,
        errors,
        clearErrors,
        isDirty,
    } = useForm<CustomerFormData>(initialValues);

    const { clearDraft, notice } = useFormDraft<CustomerFormData>({
        key: isEdit ? `customer:edit:${customer.id}` : 'customer:create',
        data,
        dirty: isDirty,
        restore: (saved) => {
            setData({
                name:
                    typeof saved.name === 'string'
                        ? saved.name
                        : initialValues.name,
                city:
                    typeof saved.city === 'string'
                        ? saved.city
                        : initialValues.city,
                nota_code:
                    typeof saved.nota_code === 'string'
                        ? saved.nota_code
                        : initialValues.nota_code,
                preferred_intake_channel:
                    typeof saved.preferred_intake_channel === 'string'
                        ? saved.preferred_intake_channel
                        : initialValues.preferred_intake_channel,
                payment_term_days:
                    typeof saved.payment_term_days === 'number' &&
                    Number.isFinite(saved.payment_term_days)
                        ? saved.payment_term_days
                        : initialValues.payment_term_days,
                phone:
                    typeof saved.phone === 'string'
                        ? saved.phone
                        : initialValues.phone,
                email:
                    typeof saved.email === 'string'
                        ? saved.email
                        : initialValues.email,
                address:
                    typeof saved.address === 'string'
                        ? saved.address
                        : initialValues.address,
                notes:
                    typeof saved.notes === 'string'
                        ? saved.notes
                        : initialValues.notes,
                is_active:
                    typeof saved.is_active === 'boolean'
                        ? saved.is_active
                        : initialValues.is_active,
            });
        },
    });

    const normalizedNotaCode = data.nota_code.trim().toUpperCase();
    const isNotaCodeValid =
        normalizedNotaCode === '' || /^[A-Z0-9]{1,20}$/.test(normalizedNotaCode);
    const clientNotaCodeError =
        notaCodeTouched && !isNotaCodeValid
            ? 'Kode nota RS hanya boleh berisi huruf kapital dan angka (A-Z, 0-9), maksimal 20 karakter.'
            : undefined;
    const activeNotaCodeError = errors.nota_code ?? clientNotaCodeError;
    const notaCodeDescribedBy = [
        'nota_code_help',
        !errors.nota_code && clientNotaCodeError
            ? 'nota_code_client_error'
            : null,
    ]
        .filter(Boolean)
        .join(' ');

    const now = new Date();
    const mm = String(now.getMonth() + 1).padStart(2, '0');
    const yy = String(now.getFullYear()).slice(-2);
    const dd = String(now.getDate()).padStart(2, '0');
    const yyyy = String(now.getFullYear());
    const poPreview =
        normalizedNotaCode === ''
            ? `PO-${yyyy}${mm}${dd}-XXXXXXXXXXXX`
            : isNotaCodeValid
              ? `PO-01${mm}${yy}-${normalizedNotaCode}`
              : null;
    const notaPreview =
        normalizedNotaCode === ''
            ? `NT-${yyyy}${mm}${dd}-0001`
            : isNotaCodeValid
              ? `01${mm}${yy}-${normalizedNotaCode}`
              : null;

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (isEdit) {
            put(route('customers.update', customer.id), {
                preserveScroll: true,
                onSuccess: () => clearDraft(),
            });
            return;
        }

        post(route('customers.store'), {
            preserveScroll: true,
            onSuccess: () => clearDraft(),
        });
    };

    const cancelHref = isEdit
        ? route('customers.show', customer.id)
        : route('customers.index');
    const cancelRouteName = isEdit ? 'customers.show' : 'customers.index';

    return (
        <div className="space-y-6">
            {notice}
            <ErrorSummary errors={errors} />
            {notice}

            <Card className="w-full">
                <form onSubmit={handleSubmit} noValidate className="space-y-6">
                    <RequiredFieldsLegend />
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
                            htmlFor="nota_code"
                            label="Kode Nota RS (Opsional)"
                            error={errors.nota_code}
                        >
                            <p
                                id="nota_code_help"
                                className="mb-1.5 text-small text-muted"
                            >
                                1-20 huruf kapital atau angka (A-Z, 0-9) tanpa
                                spasi/simbol. Kosongkan untuk format harian
                                otomatis.
                            </p>
                            <TextInput
                                id="nota_code"
                                type="text"
                                name="nota_code"
                                value={data.nota_code}
                                onChange={(event) => {
                                    setData(
                                        'nota_code',
                                        event.target.value.toUpperCase(),
                                    );
                                    if (errors.nota_code) {
                                        clearErrors('nota_code');
                                    }
                                }}
                                onBlur={() => setNotaCodeTouched(true)}
                                maxLength={20}
                                pattern="[A-Z0-9]*"
                                autoCorrect="off"
                                autoCapitalize="characters"
                                spellCheck={false}
                                aria-invalid={Boolean(activeNotaCodeError)}
                                aria-describedby={notaCodeDescribedBy}
                                placeholder="Contoh: HTKP"
                                className={`font-mono uppercase tracking-wider ${activeNotaCodeError ? 'border-danger-text' : ''}`}
                            />
                            {!errors.nota_code && clientNotaCodeError && (
                                <p
                                    id="nota_code_client_error"
                                    className="mt-1 text-small text-danger-text"
                                >
                                    {clientNotaCodeError}
                                </p>
                            )}
                        </FormField>

                        <div className="flex flex-col justify-between rounded-input border border-line bg-primary/5 p-4">
                            <p className="text-label uppercase text-muted">
                                Pratinjau Nomor PO &amp; Nota
                            </p>
                            {poPreview && notaPreview ? (
                                <dl className="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    <div>
                                        <dt className="text-xs text-muted">
                                            Contoh Nomor PO
                                        </dt>
                                        <dd className="mt-0.5 break-all font-mono text-small font-semibold tabular-nums text-ink">
                                            {poPreview}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted">
                                            Contoh Nomor Nota
                                        </dt>
                                        <dd className="mt-0.5 break-all font-mono text-small font-semibold tabular-nums text-ink">
                                            {notaPreview}
                                        </dd>
                                    </div>
                                </dl>
                            ) : (
                                <p className="mt-2 text-small text-danger-text">
                                    Pratinjau tersedia setelah kode nota RS
                                    hanya berisi A-Z dan 0-9 (maks. 20
                                    karakter).
                                </p>
                            )}
                            <p className="mt-2 text-xs text-muted">
                                {isEdit
                                    ? 'Perubahan kode hanya berlaku untuk PO dan nota baru. Nomor PO/nota historis tetap tersimpan.'
                                    : 'Nomor urut dimulai dari 01 setiap bulan untuk tiap kode nota RS.'}
                            </p>
                        </div>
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
                                {(customer?.preferred_intake_channel === 'api' ||
                                data.preferred_intake_channel === 'api'
                                    ? [
                                          ...CHANNEL_OPTIONS,
                                          {
                                              value: 'api',
                                              label: 'API Eksternal (Lama)',
                                          },
                                      ]
                                    : CHANNEL_OPTIONS
                                ).map((opt) => (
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
                            className="rounded-input border border-outline bg-white px-5 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5"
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
