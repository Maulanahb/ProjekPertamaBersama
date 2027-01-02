import { useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import GuestLayout from '@/Layouts/GuestLayout';
import type { ForgotPasswordPageProps } from '@/types/auth';

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export default function ForgotPassword({ status }: ForgotPasswordPageProps) {
    const form = useForm({
        website: '',
        email: '',
    });

    const [clientEmailError, setClientEmailError] = useState('');

    const hasError = Boolean(clientEmailError || form.errors.email);
    const activeError = clientEmailError || form.errors.email || '';

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setClientEmailError('');

        const trimmedEmail = form.data.email.trim();
        if (!trimmedEmail) {
            setClientEmailError('Alamat email wajib diisi.');
            return;
        }
        if (!EMAIL_PATTERN.test(trimmedEmail)) {
            setClientEmailError('Format alamat email tidak valid.');
            return;
        }

        form.post(route('password.email'));
    };

    return (
        <GuestLayout
            title="Lupa Kata Sandi"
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
        >
            <div
                className={`flex h-11 w-11 items-center justify-center rounded-input ${
                    hasError
                        ? 'bg-danger-bg text-danger-text'
                        : 'bg-info-bg text-primary'
                }`}
            >
                <Icon
                    name={hasError ? 'alert-circle' : 'lock'}
                    className="h-5 w-5"
                />
            </div>

            <h1 className="mt-5 font-display text-h2 text-ink">
                {hasError ? 'Periksa Alamat Email' : 'Lupa Kata Sandi?'}
            </h1>
            <p className="mt-1 text-body text-muted">
                {hasError
                    ? 'Pastikan format alamat email yang dimasukkan sudah benar.'
                    : 'Masukkan email terdaftar. Permintaan akan diteruskan ke Admin.'}
            </p>

            <div className="mt-4 rounded-input border border-border-subtle bg-mas-green-soft/60/70 p-3 text-xs text-mas-green-dark">
                Khusus akun <strong>Email &amp; Kata Sandi</strong>. Jika Anda
                biasa masuk melalui <strong>Akun Google</strong>, Anda tidak
                perlu mengajukan atur ulang kata sandi — silakan langsung masuk
                menggunakan tombol Google.
            </div>

            {status && (
                <div
                    className="mt-4 rounded-input border border-success-text/20 bg-success-bg p-3 text-small text-success-text"
                    role="status"
                >
                    {status}
                </div>
            )}

            <form onSubmit={handleSubmit} noValidate className="mt-5 space-y-4">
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

                <div>
                    <label
                        htmlFor="email"
                        className="mb-1.5 block text-label uppercase text-muted"
                    >
                        Email Akun Pegawai
                    </label>
                    <div className="relative">
                        <Icon
                            name="mail"
                            className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"
                        />
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value={form.data.email}
                            onChange={(event) => {
                                form.setData('email', event.target.value);
                                setClientEmailError('');
                            }}
                            required
                            autoFocus
                            autoComplete="email"
                            placeholder="nama@email.com"
                            className={`h-11 w-full rounded-input border bg-white pl-10 pr-10 text-body text-ink placeholder:text-muted/60 focus:ring-2 ${
                                hasError
                                    ? 'border-danger-text focus:border-danger-text focus:ring-danger-text/20'
                                    : 'border-line focus:border-primary focus:ring-primary/20'
                            }`}
                        />
                        {hasError && (
                            <Icon
                                name="alert-circle"
                                className="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-danger-text"
                            />
                        )}
                    </div>

                    {hasError ? (
                        <p
                            className="mt-1.5 flex items-center gap-1.5 text-small text-danger-text"
                            role="alert"
                        >
                            <Icon
                                name="alert-circle"
                                className="h-3.5 w-3.5 shrink-0"
                            />
                            <span>{activeError}</span>
                        </p>
                    ) : (
                        <p className="mt-2 flex items-start gap-1.5 text-small text-muted">
                            <Icon
                                name="info"
                                className="mt-0.5 h-3.5 w-3.5 shrink-0"
                            />
                            <span>
                                Pastikan email terdaftar sebagai akun Admin,
                                Gudang, atau Portal Rumah Sakit PT MAS.
                            </span>
                        </p>
                    )}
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
                            <span>Mengirim Permintaan...</span>
                        </>
                    ) : (
                        <>
                            <span>Kirim Permintaan</span>
                            <Icon name="send" className="h-4 w-4" />
                        </>
                    )}
                </button>

                <div className="relative my-4 flex items-center justify-center">
                    <div className="w-full border-t border-line" />
                    <span className="absolute bg-white px-3 text-[10px] font-bold uppercase tracking-wider text-slate-600">
                        atau masuk instan
                    </span>
                </div>

                <a
                    href={route('auth.google')}
                    className="flex h-11 w-full items-center justify-center gap-2.5 rounded-lg border border-line bg-white text-sm font-medium text-ink shadow-sm transition hover:bg-slate-50 active:scale-[0.99]"
                >
                    <svg
                        aria-hidden="true"
                        className="h-4 w-4"
                        viewBox="0 0 24 24"
                    >
                        <path
                            fill="#4285F4"
                            d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"
                        />
                        <path
                            fill="#34A853"
                            d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"
                        />
                        <path
                            fill="#FBBC05"
                            d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"
                        />
                        <path
                            fill="#EA4335"
                            d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"
                        />
                    </svg>
                    <span>Masuk dengan Akun Google</span>
                </a>
            </form>
        </GuestLayout>
    );
}
