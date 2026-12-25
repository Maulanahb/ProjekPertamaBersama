import { useForm } from '@inertiajs/react';
import { type FormEvent, useMemo, useState } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import GuestLayout from '@/Layouts/GuestLayout';
import { useFormDraft } from '@/lib/useFormDraft';
import type { AccountRequestPageProps } from '@/types/auth';

const NAME_PATTERN = /^[\p{L}\s.'-]+$/u;
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const PHONE_PATTERN = /^(\+62|62|0)[0-9\s-]{7,16}$/;

interface ClientErrors {
    name: string;
    email: string;
    requested_role: string;
    phone: string;
}

const EMPTY_CLIENT_ERRORS: ClientErrors = {
    name: '',
    email: '',
    requested_role: '',
    phone: '',
};

export default function AccountRequest({
    prefilledName,
    prefilledEmail,
    roles,
    status,
}: AccountRequestPageProps) {
    const initialDraft = {
        name: prefilledName ?? '',
        email: prefilledEmail ?? '',
        requested_role: '',
        phone: '',
        notes: '',
    };

    const form = useForm({
        website: '',
        ...initialDraft,
    });

    const draftData = useMemo(
        () => ({
            name: form.data.name,
            email: form.data.email,
            requested_role: form.data.requested_role,
            phone: form.data.phone,
            notes: form.data.notes,
        }),
        [
            form.data.name,
            form.data.email,
            form.data.requested_role,
            form.data.phone,
            form.data.notes,
        ],
    );

    const isDraftDirty =
        draftData.name !== initialDraft.name ||
        draftData.email !== initialDraft.email ||
        draftData.requested_role !== initialDraft.requested_role ||
        draftData.phone !== initialDraft.phone ||
        draftData.notes !== initialDraft.notes;

    const { clearDraft, notice } = useFormDraft({
        key: 'guest:account-request',
        data: draftData,
        dirty: isDraftDirty,
        restore: (saved) => {
            form.setData((current) => ({
                ...current,
                name:
                    typeof saved.name === 'string'
                        ? saved.name
                        : initialDraft.name,
                email:
                    typeof saved.email === 'string'
                        ? saved.email
                        : initialDraft.email,
                requested_role:
                    typeof saved.requested_role === 'string'
                        ? saved.requested_role
                        : initialDraft.requested_role,
                phone:
                    typeof saved.phone === 'string'
                        ? saved.phone
                        : initialDraft.phone,
                notes:
                    typeof saved.notes === 'string'
                        ? saved.notes
                        : initialDraft.notes,
            }));
        },
    });

    const [clientErrors, setClientErrors] =
        useState<ClientErrors>(EMPTY_CLIENT_ERRORS);

    const firstServerError = Object.values(form.errors)[0] ?? null;

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const nextErrors: ClientErrors = { ...EMPTY_CLIENT_ERRORS };
        let valid = true;

        const trimmedName = form.data.name.trim();
        if (!trimmedName) {
            nextErrors.name = 'Nama lengkap wajib diisi.';
            valid = false;
        } else if (trimmedName.length < 3) {
            nextErrors.name = 'Nama lengkap minimal 3 karakter.';
            valid = false;
        } else if (!NAME_PATTERN.test(trimmedName)) {
            nextErrors.name =
                'Nama lengkap hanya boleh berisi huruf dan spasi.';
            valid = false;
        }

        const trimmedEmail = form.data.email.trim();
        if (!trimmedEmail) {
            nextErrors.email = 'Alamat email wajib diisi.';
            valid = false;
        } else if (!EMAIL_PATTERN.test(trimmedEmail)) {
            nextErrors.email = 'Format alamat email tidak valid.';
            valid = false;
        }

        if (!form.data.requested_role) {
            nextErrors.requested_role =
                'Pilih departemen kerja terlebih dahulu.';
            valid = false;
        }

        const trimmedPhone = form.data.phone.trim();
        if (trimmedPhone && !PHONE_PATTERN.test(trimmedPhone)) {
            nextErrors.phone =
                'Format nomor telepon tidak valid. Gunakan angka diawali 0, 62, atau +62.';
            valid = false;
        }

        setClientErrors(nextErrors);
        if (!valid) {
            return;
        }

        form.post(route('account-request.store'), {
            onSuccess: () => {
                clearDraft();
                form.reset('name', 'email', 'requested_role', 'phone', 'notes');
            },
        });
    };

    return (
        <GuestLayout
            title="Ajukan Akun Staf"
            hideAccountRequestFooter
            back={
                <AppLink
                    href={route('login')}
                    routeName="login"
                    className="inline-flex items-center gap-1.5 py-1 text-xs font-semibold text-slate-600 transition-colors hover:text-primary"
                >
                    <Icon name="arrow-left" className="h-3.5 w-3.5" />
                    <span>Kembali ke Halaman Masuk</span>
                </AppLink>
            }
            intro={
                <>
                    <div className="mb-2 inline-flex items-center gap-1.5 rounded-md bg-primary/10 px-2.5 py-0.5 text-[11px] font-bold uppercase text-blue-700">
                        <span>Pengajuan Akun Internal</span>
                    </div>
                    <h1 className="font-display text-2xl font-bold tracking-tight text-ink">
                        Ajukan Akun Staf
                    </h1>
                    <p className="mt-1 text-sm text-muted">
                        Lengkapi data berikut. Admin PT MAS akan meninjau
                        permohonan sebelum mengaktifkan akses Anda.
                    </p>
                </>
            }
        >
            {status && (
                <div
                    className="mb-5 flex gap-3 rounded-lg border border-success-text/20 bg-success-bg p-3.5 text-xs text-success-text"
                    role="status"
                >
                    <Icon name="check" className="mt-0.5 h-4 w-4 shrink-0" />
                    <div className="space-y-1">
                        <div className="font-bold">Pengajuan Terkirim</div>
                        <p>{status}</p>
                        <AppLink
                            href={route('login')}
                            routeName="login"
                            className="inline-flex items-center gap-1 font-semibold underline hover:no-underline"
                        >
                            Kembali ke halaman masuk &rarr;
                        </AppLink>
                    </div>
                </div>
            )}

            {firstServerError && (
                <div
                    className="mb-5 flex gap-3 rounded-lg border border-danger-text/20 bg-danger-bg p-3.5 text-xs text-danger-text"
                    role="alert"
                >
                    <Icon
                        name="alert-circle"
                        className="mt-0.5 h-4 w-4 shrink-0"
                    />
                    <div>
                        <div className="font-bold">
                            Periksa kembali isian Anda
                        </div>
                        <div>{firstServerError}</div>
                    </div>
                </div>
            )}

            {notice}

            <form onSubmit={handleSubmit} noValidate className="space-y-4">
                <p className="text-xs text-muted">
                    <span
                        aria-hidden="true"
                        className="font-semibold text-danger-text"
                    >
                        *
                    </span>{' '}
                    Menandakan kolom wajib diisi.
                </p>
                <div className="hidden" aria-hidden="true">
                    <label htmlFor="hp_website">Website</label>
                    <input
                        id="hp_website"
                        type="text"
                        name="website"
                        value={form.data.website}
                        onChange={(event) =>
                            form.setData('website', event.target.value)
                        }
                        tabIndex={-1}
                        autoComplete="off"
                    />
                </div>

                {/* Nama Lengkap */}
                <div>
                    <label
                        htmlFor="name"
                        className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600"
                    >
                        Nama Lengkap{' '}
                        <span
                            aria-hidden="true"
                            className="font-semibold text-danger-text"
                        >
                            *
                        </span>
                    </label>
                    <div className="relative">
                        <Icon
                            name="user"
                            className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            id="name"
                            type="text"
                            name="name"
                            value={form.data.name}
                            onChange={(event) => {
                                form.setData('name', event.target.value);
                                setClientErrors((prev) => ({
                                    ...prev,
                                    name: '',
                                }));
                            }}
                            required
                            autoFocus
                            autoComplete="name"
                            placeholder="Contoh: Rina Wijaya"
                            className={`h-11 w-full rounded-lg border bg-white pl-10 pr-4 text-sm text-ink placeholder:text-muted/60 focus:ring-2 ${
                                clientErrors.name || form.errors.name
                                    ? 'border-danger-text focus:border-danger-text focus:ring-danger-text/20'
                                    : 'border-line focus:border-primary focus:ring-primary/20'
                            }`}
                        />
                    </div>
                    {(clientErrors.name || form.errors.name) && (
                        <p
                            className="mt-1 text-xs text-danger-text"
                            role="alert"
                        >
                            {clientErrors.name || form.errors.name}
                        </p>
                    )}
                </div>

                {/* Alamat Email */}
                <div>
                    <label
                        htmlFor="email"
                        className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600"
                    >
                        Alamat Email{' '}
                        <span
                            aria-hidden="true"
                            className="font-semibold text-danger-text"
                        >
                            *
                        </span>
                    </label>
                    <div className="relative">
                        <Icon
                            name="mail"
                            className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        />
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value={form.data.email}
                            onChange={(event) => {
                                form.setData('email', event.target.value);
                                setClientErrors((prev) => ({
                                    ...prev,
                                    email: '',
                                }));
                            }}
                            required
                            autoComplete="email"
                            placeholder="nama@email.com"
                            className={`h-11 w-full rounded-lg border bg-white pl-10 pr-4 text-sm text-ink placeholder:text-muted/60 focus:ring-2 ${
                                clientErrors.email || form.errors.email
                                    ? 'border-danger-text focus:border-danger-text focus:ring-danger-text/20'
                                    : 'border-line focus:border-primary focus:ring-primary/20'
                            }`}
                        />
                    </div>
                    {(clientErrors.email || form.errors.email) && (
                        <p
                            className="mt-1 text-xs text-danger-text"
                            role="alert"
                        >
                            {clientErrors.email || form.errors.email}
                        </p>
                    )}
                    <p className="mt-1.5 flex items-start gap-1.5 text-xs text-muted">
                        <Icon name="info" className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                        <span>
                            Gunakan email Google Anda jika ingin masuk
                            menggunakan tombol Masuk dengan Google setelah
                            disetujui.
                        </span>
                    </p>
                </div>

                {/* Peran / Departemen */}
                <div>
                    <label
                        htmlFor="requested_role"
                        className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600"
                    >
                        Departemen / Peran{' '}
                        <span
                            aria-hidden="true"
                            className="font-semibold text-danger-text"
                        >
                            *
                        </span>
                    </label>
                    <select
                        id="requested_role"
                        name="requested_role"
                        value={form.data.requested_role}
                        onChange={(event) => {
                            form.setData('requested_role', event.target.value);
                            setClientErrors((prev) => ({
                                ...prev,
                                requested_role: '',
                            }));
                        }}
                        required
                        className={`h-11 w-full rounded-lg border bg-white px-3.5 text-sm text-ink focus:ring-2 ${
                            clientErrors.requested_role ||
                            form.errors.requested_role
                                ? 'border-danger-text focus:border-danger-text focus:ring-danger-text/20'
                                : 'border-line focus:border-primary focus:ring-primary/20'
                        }`}
                    >
                        <option value="" disabled>
                            Pilih departemen kerja...
                        </option>
                        {roles.map((role) => (
                            <option key={role.value} value={role.value}>
                                {role.label}
                            </option>
                        ))}
                    </select>
                    {(clientErrors.requested_role ||
                        form.errors.requested_role) && (
                        <p
                            className="mt-1 text-xs text-danger-text"
                            role="alert"
                        >
                            {clientErrors.requested_role ||
                                form.errors.requested_role}
                        </p>
                    )}
                    <p className="mt-1.5 text-xs text-muted">
                        Akun Admin Sistem dan Pemilik / Manajemen didaftarkan
                        langsung oleh Administrator internal.
                    </p>
                </div>

                {/* No. Telepon / WhatsApp */}
                <div>
                    <label
                        htmlFor="phone"
                        className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600"
                    >
                        No. WhatsApp / Telepon{' '}
                        <span className="font-normal normal-case text-muted">
                            (Opsional)
                        </span>
                    </label>
                    <input
                        id="phone"
                        type="tel"
                        name="phone"
                        value={form.data.phone}
                        onChange={(event) => {
                            form.setData('phone', event.target.value);
                            setClientErrors((prev) => ({ ...prev, phone: '' }));
                        }}
                        autoComplete="tel"
                        placeholder="0812xxxxxxxx"
                        className={`h-11 w-full rounded-lg border bg-white px-3.5 text-sm text-ink placeholder:text-muted/60 focus:ring-2 ${
                            clientErrors.phone || form.errors.phone
                                ? 'border-danger-text focus:border-danger-text focus:ring-danger-text/20'
                                : 'border-line focus:border-primary focus:ring-primary/20'
                        }`}
                    />
                    {(clientErrors.phone || form.errors.phone) && (
                        <p
                            className="mt-1 text-xs text-danger-text"
                            role="alert"
                        >
                            {clientErrors.phone || form.errors.phone}
                        </p>
                    )}
                </div>

                {/* Catatan */}
                <div>
                    <label
                        htmlFor="notes"
                        className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600"
                    >
                        Catatan / Keterangan{' '}
                        <span className="font-normal normal-case text-muted">
                            (Opsional)
                        </span>
                    </label>
                    <textarea
                        id="notes"
                        name="notes"
                        rows={2}
                        maxLength={500}
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                        placeholder="Contoh: Staf gudang shift pagi atau pengiriman rumah sakit"
                        className="w-full rounded-lg border border-line bg-white px-3.5 py-2.5 text-sm text-ink placeholder:text-muted/60 focus:border-primary focus:ring-2 focus:ring-primary/20"
                    />
                </div>

                <button
                    type="submit"
                    disabled={form.processing}
                    className={`flex h-11 w-full items-center justify-center gap-2 rounded-lg bg-primary text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark active:scale-[0.99] ${
                        form.processing
                            ? 'pointer-events-none cursor-wait opacity-75'
                            : ''
                    }`}
                >
                    {form.processing ? (
                        <>
                            <Icon
                                name="loader"
                                className="h-4 w-4 shrink-0 animate-spin text-white"
                            />
                            <span>Mengirim Pengajuan...</span>
                        </>
                    ) : (
                        <>
                            <span>Kirim Pengajuan Akun</span>
                            <Icon name="send" className="h-4 w-4" />
                        </>
                    )}
                </button>
            </form>
        </GuestLayout>
    );
}
