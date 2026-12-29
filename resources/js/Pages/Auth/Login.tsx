import { useForm } from '@inertiajs/react';
import { type FormEvent, useEffect, useRef, useState } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';
import Icon from '@/Components/Ui/Icon';
import GuestLayout from '@/Layouts/GuestLayout';
import type { LoginPageProps } from '@/types/auth';

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export default function Login({
    canResetPassword,
    status,
    googleAlert,
    googleError,
}: LoginPageProps) {
    const form = useForm({
        email: '',
        password: '',
    });

    const emailRef = useRef<HTMLInputElement>(null);
    const passwordRef = useRef<HTMLInputElement>(null);
    const [showPassword, setShowPassword] = useState(false);
    const [clientEmailError, setClientEmailError] = useState('');
    const [clientPasswordError, setClientPasswordError] = useState('');
    const [googleModalOpen, setGoogleModalOpen] = useState(
        Boolean(googleAlert),
    );

    useEffect(() => {
        if (
            (googleAlert || googleError) &&
            window.location.search.includes('google_notice=')
        ) {
            window.history.replaceState(
                {},
                document.title,
                window.location.pathname,
            );
        }
    }, [googleAlert, googleError]);

    useEffect(() => {
        if (googleAlert) {
            setGoogleModalOpen(true);
        }
    }, [googleAlert]);

    const firstServerError =
        form.errors.email ?? form.errors.password ?? Object.values(form.errors)[0] ?? null;
    const bannerErrorMessage = googleError || firstServerError;
    const showEmailFieldError = Boolean(
        form.errors.email && form.errors.email !== bannerErrorMessage,
    );
    const showPasswordFieldError = Boolean(
        form.errors.password && form.errors.password !== bannerErrorMessage,
    );
    const emailInlineError =
        clientEmailError || (showEmailFieldError ? form.errors.email ?? '' : '');
    const passwordInlineError =
        clientPasswordError ||
        (showPasswordFieldError ? form.errors.password ?? '' : '');
    const emailInvalid = Boolean(clientEmailError || form.errors.email);
    const passwordInvalid = Boolean(clientPasswordError || form.errors.password);
    const emailDescribedBy = emailInlineError
        ? 'email-error'
        : !googleAlert &&
            form.errors.email &&
            form.errors.email === bannerErrorMessage
          ? 'login-error-banner'
          : undefined;
    const passwordDescribedBy = passwordInlineError
        ? 'password-error'
        : !googleAlert &&
            form.errors.password &&
            form.errors.password === bannerErrorMessage
          ? 'login-error-banner'
          : undefined;

    const hasPendingGoogleRequest = Boolean(googleAlert?.has_pending_request);
    const requestAccountUrl = googleAlert?.email
        ? route('account-request.create', {
              email: googleAlert.email,
              ...(googleAlert.name ? { name: googleAlert.name } : {}),
          })
        : route('account-request.create');

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setClientEmailError('');
        setClientPasswordError('');

        const trimmedEmail = form.data.email.trim();
        let nextEmailError = '';
        let nextPasswordError = '';

        if (!trimmedEmail) {
            nextEmailError = 'Alamat email wajib diisi.';
        } else if (!EMAIL_PATTERN.test(trimmedEmail)) {
            nextEmailError =
                'Format alamat email tidak valid. Contoh: nama@email.com.';
        }

        if (!form.data.password) {
            nextPasswordError = 'Kata sandi wajib diisi.';
        }

        if (nextEmailError || nextPasswordError) {
            form.clearErrors();
            setClientEmailError(nextEmailError);
            setClientPasswordError(nextPasswordError);
            if (nextEmailError) {
                emailRef.current?.focus();
            } else {
                passwordRef.current?.focus();
            }
            return;
        }

        form.post(route('login'), {
            onError: (errors) => {
                if (errors.email) {
                    emailRef.current?.focus();
                } else if (errors.password) {
                    passwordRef.current?.focus();
                }
            },
            onFinish: () => {
                form.reset('password');
            },
        });
    };

    return (
        <GuestLayout
            title="Masuk Dasbor — PT. Manggala Areta Solusindo"
            intro={
                <div>
                    <img
                        src="/images/logo-ptmas.png"
                        alt="PT. Manggala Areta Solusindo"
                        className="mb-5 h-12 w-auto object-contain object-left"
                    />
                    <h1 className="font-sans text-2xl font-bold tracking-tight text-ink">
                        Masuk Dasbor
                    </h1>
                    <p className="mt-1 text-xs text-muted">
                        Portal operasional pasokan pangan &amp; distribusi rumah sakit.
                    </p>
                </div>
            }
        >
            {status && (
                <div
                    className="mb-4 rounded-lg border border-success-text/20 bg-success-bg p-3 text-xs font-medium text-success-text"
                    role="status"
                >
                    {status}
                </div>
            )}

            {googleAlert ? (
                <div>
                    <div
                        className="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-950"
                        role="alert"
                    >
                        <div className="flex gap-3">
                            <Icon
                                name="lock"
                                className="mt-0.5 h-4 w-4 shrink-0 text-amber-700"
                            />
                            <div className="space-y-1.5">
                                <div className="font-bold text-amber-900">
                                    Akses Google Ditolak — Akun Google Belum
                                    Dibuat
                                </div>
                                <p className="leading-relaxed text-amber-900/90">
                                    {googleAlert.message}
                                </p>
                                {googleAlert.email &&
                                    !hasPendingGoogleRequest && (
                                        <div className="pt-0.5">
                                            <AppLink
                                                href={requestAccountUrl}
                                                routeName="account-request.create"
                                                className="inline-flex items-center gap-1 font-semibold text-mas-green hover:text-primary-dark hover:underline"
                                            >
                                                <span>
                                                    Ajukan Akun Staf untuk email
                                                    ini
                                                </span>
                                                <span aria-hidden="true">
                                                    &rarr;
                                                </span>
                                            </AppLink>
                                        </div>
                                    )}
                            </div>
                        </div>
                    </div>

                    <Dialog
                        open={googleModalOpen}
                        onOpenChange={setGoogleModalOpen}
                    >
                        <DialogContent
                            role="alertdialog"
                            className="max-w-md border-amber-200 p-6"
                        >
                            <div className="flex items-start gap-3.5">
                                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                                    <Icon name="alert" className="h-5 w-5" />
                                </div>
                                <div className="min-w-0 flex-1">
                                    <DialogTitle className="font-display text-lg font-bold text-ink">
                                        {hasPendingGoogleRequest
                                            ? 'Pengajuan Akun Sedang Diproses'
                                            : 'Akun Google Belum Dibuat'}
                                    </DialogTitle>
                                    {googleAlert.email && (
                                        <div className="mt-1.5 inline-flex max-w-full items-center rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700">
                                            <span className="truncate">
                                                {googleAlert.email}
                                            </span>
                                        </div>
                                    )}
                                    <DialogDescription className="mt-2.5 text-sm leading-relaxed text-slate-600">
                                        {googleAlert.message}
                                    </DialogDescription>
                                    {!hasPendingGoogleRequest && (
                                        <p className="mt-2 text-sm font-medium text-ink">
                                            Apakah Anda ingin mengajukan
                                            pembuatan akun staf ke Admin
                                            menggunakan email Google ini?
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="mt-6 flex flex-col-reverse gap-2.5 border-t border-line pt-4 sm:flex-row sm:justify-end">
                                <button
                                    type="button"
                                    onClick={() => setGoogleModalOpen(false)}
                                    className="inline-flex h-10 items-center justify-center rounded-lg border border-line bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                                >
                                    {hasPendingGoogleRequest
                                        ? 'Mengerti, Tutup'
                                        : 'Batal'}
                                </button>
                                {!hasPendingGoogleRequest && (
                                    <AppLink
                                        href={requestAccountUrl}
                                        routeName="account-request.create"
                                        className="inline-flex h-10 items-center justify-center gap-1.5 rounded-lg bg-primary px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark"
                                    >
                                        <span>Ya, Ajukan Akun Sekarang</span>
                                        <span aria-hidden="true">&rarr;</span>
                                    </AppLink>
                                )}
                            </div>
                        </DialogContent>
                    </Dialog>
                </div>
            ) : (
                bannerErrorMessage && (
                    <div
                        id="login-error-banner"
                        className="mb-5 flex gap-3 rounded-lg border border-danger-text/20 bg-danger-bg p-3.5 text-xs text-danger-text"
                        role="alert"
                    >
                        <Icon
                            name="alert"
                            className="mt-0.5 h-4 w-4 shrink-0"
                        />
                        <div>
                            <div className="font-bold">Gagal masuk</div>
                            <div>{bannerErrorMessage}</div>
                        </div>
                    </div>
                )
            )}

            <form onSubmit={handleSubmit} noValidate className="space-y-4">
                <div>
                    <label
                        htmlFor="email"
                        className="mb-1.5 block text-xs font-medium text-ink"
                    >
                        Email atau ID Pengguna
                    </label>
                    <div className="relative">
                        <input
                            ref={emailRef}
                            id="email"
                            type="email"
                            name="email"
                            value={form.data.email}
                            onChange={(event) => {
                                form.setData('email', event.target.value);
                                form.clearErrors('email');
                                setClientEmailError('');
                            }}
                            required
                            autoFocus
                            autoComplete="email"
                            aria-invalid={emailInvalid ? true : undefined}
                            aria-describedby={emailDescribedBy}
                            placeholder="nama@ptmas.co.id"
                            className={`h-11 w-full rounded-[10px] border bg-white pl-3.5 pr-11 text-sm text-ink placeholder:text-muted/80 transition-colors duration-150 focus:bg-white focus:outline-none focus:ring-2 ${
                                emailInvalid
                                    ? 'border-danger-text focus:border-danger-text focus:ring-danger-text/20'
                                    : 'border-border-subtle focus:border-secondary focus:ring-secondary/20'
                            }`}
                        />
                        <Icon
                            name="mail"
                            className="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"
                        />
                    </div>
                    {emailInlineError && (
                        <p
                            id="email-error"
                            className="mt-1.5 text-xs font-medium text-danger-text"
                            role="alert"
                        >
                            {emailInlineError}
                        </p>
                    )}
                </div>

                <div>
                    <label
                        htmlFor="password"
                        className="mb-1.5 block text-xs font-medium text-ink"
                    >
                        Kata Sandi
                    </label>
                    <div className="relative">
                        <input
                            ref={passwordRef}
                            id="password"
                            name="password"
                            type={showPassword ? 'text' : 'password'}
                            value={form.data.password}
                            onChange={(event) => {
                                form.setData('password', event.target.value);
                                form.clearErrors('password');
                                setClientPasswordError('');
                            }}
                            required
                            autoComplete="current-password"
                            aria-invalid={passwordInvalid ? true : undefined}
                            aria-describedby={passwordDescribedBy}
                            placeholder="Minimal 8 karakter"
                            className={`h-11 w-full rounded-[10px] border bg-white pl-3.5 pr-11 text-sm text-ink placeholder:text-muted/80 transition-colors duration-150 focus:bg-white focus:outline-none focus:ring-2 ${
                                passwordInvalid
                                    ? 'border-danger-text focus:border-danger-text focus:ring-danger-text/20'
                                    : 'border-border-subtle focus:border-secondary focus:ring-secondary/20'
                            }`}
                        />
                        <button
                            type="button"
                            onClick={() => setShowPassword((prev) => !prev)}
                            className="absolute right-0 top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-r-[10px] text-muted hover:text-ink"
                            aria-label={
                                showPassword
                                    ? 'Sembunyikan kata sandi'
                                    : 'Tampilkan kata sandi'
                            }
                        >
                            <Icon
                                name={showPassword ? 'eye-off' : 'eye'}
                                className="h-4 w-4"
                            />
                        </button>
                    </div>
                    {passwordInlineError && (
                        <p
                            id="password-error"
                            className="mt-1.5 text-xs font-medium text-danger-text"
                            role="alert"
                        >
                            {passwordInlineError}
                        </p>
                    )}
                </div>

                <div className="flex items-center justify-between pt-2">
                    {canResetPassword ? (
                        <AppLink
                            href={route('password.request')}
                            routeName="password.request"
                            className="inline-flex min-h-[44px] items-center text-xs font-medium text-muted hover:text-mas-green hover:underline"
                        >
                            Lupa Kata Sandi?
                        </AppLink>
                    ) : (
                        <span />
                    )}

                    <button
                        type="submit"
                        disabled={form.processing}
                        aria-label={form.processing ? 'Memproses Masuk...' : 'Masuk ke Sistem'}
                        className={`flex h-11 w-12 items-center justify-center rounded-[10px] bg-mas-red text-white shadow-sm transition-colors duration-150 hover:bg-mas-red-dark active:scale-[0.98] ${
                            form.processing
                                ? 'pointer-events-none cursor-wait opacity-75'
                                : ''
                        }`}
                    >
                        {form.processing ? (
                            <Icon
                                name="loader"
                                className="h-4 w-4 shrink-0 animate-spin text-white"
                            />
                        ) : (
                            <Icon name="arrow" className="h-4 w-4" />
                        )}
                    </button>
                </div>

                <div className="relative my-4 flex items-center justify-center">
                    <div className="w-full border-t border-line" />
                    <span className="absolute bg-white px-3 text-[10px] font-bold uppercase tracking-wider text-slate-600">
                        atau
                    </span>
                </div>

                {/* Tombol Google Socialite SSO: wajib full browser navigation (<a>) */}
                <a
                    href={route('auth.google')}
                    className="flex h-11 w-full items-center justify-center gap-2.5 rounded-full border border-outline bg-white text-sm font-medium text-ink transition-colors duration-150 hover:bg-[#F5F7FA] active:scale-[0.99]"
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
                <p className="text-center text-[11px] text-muted">
                    Khusus akun Google yang sudah didaftarkan oleh Admin PT MAS.
                </p>
            </form>
        </GuestLayout>
    );
}
