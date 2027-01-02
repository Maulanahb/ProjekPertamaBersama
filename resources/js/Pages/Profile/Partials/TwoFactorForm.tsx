import { router, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import type { TwoFactorState } from '@/types/auth';

export interface TwoFactorFormProps {
    twoFactor: TwoFactorState;
}

export default function TwoFactorForm({ twoFactor }: TwoFactorFormProps) {
    const [copied, setCopied] = useState(false);
    const [enabling, setEnabling] = useState(false);
    const [cancelling, setCancelling] = useState(false);

    const confirmForm = useForm({
        code: '',
    });

    const recoveryForm = useForm({
        current_password: '',
    });

    const disableForm = useForm({
        current_password: '',
    });

    const handleEnable = () => {
        if (enabling) {
            return;
        }
        setEnabling(true);
        router.post(
            route('profile.two-factor.enable'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setEnabling(false),
            },
        );
    };

    const handleCopySecret = () => {
        if (!twoFactor.formattedSecret) {
            return;
        }
        const raw = twoFactor.formattedSecret.replace(/\s+/g, '');
        navigator.clipboard?.writeText(raw);
        setCopied(true);
        window.setTimeout(() => setCopied(false), 2000);
    };

    const handleConfirm = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        confirmForm.post(route('profile.two-factor.confirm'), {
            errorBag: 'twoFactorConfirm',
            preserveScroll: true,
            onSuccess: () => confirmForm.reset(),
        });
    };

    const handleCancelPending = () => {
        if (cancelling) {
            return;
        }
        setCancelling(true);
        router.delete(route('profile.two-factor.destroy'), {
            preserveScroll: true,
            onFinish: () => setCancelling(false),
        });
    };

    const handleRegenerateCodes = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        recoveryForm.post(route('profile.two-factor.recovery-codes'), {
            errorBag: 'twoFactorRecovery',
            preserveScroll: true,
            onSuccess: () => recoveryForm.reset(),
        });
    };

    const handleDisable = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        disableForm.delete(route('profile.two-factor.destroy'), {
            errorBag: 'twoFactorDisable',
            preserveScroll: true,
            onSuccess: () => disableForm.reset(),
        });
    };

    return (
        <section className="space-y-5">
            <header className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-lg font-bold text-ink">
                        Autentikasi Dua Faktor (2FA)
                    </h2>
                    <p className="mt-1 text-sm text-muted">
                        Tambahkan lapisan keamanan ekstra menggunakan aplikasi
                        Authenticator (Google Authenticator, Microsoft
                        Authenticator, atau Authy) khusus untuk akun Admin dan
                        Pemilik.
                    </p>
                </div>

                {twoFactor.enabled ? (
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">
                        <span className="h-1.5 w-1.5 rounded-full bg-emerald-600" />
                        Aktif
                    </span>
                ) : twoFactor.pending ? (
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">
                        <span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
                        Menunggu Konfirmasi
                    </span>
                ) : (
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                        <span className="h-1.5 w-1.5 rounded-full bg-slate-400" />
                        Belum Aktif
                    </span>
                )}
            </header>

            {twoFactor.status && (
                <div
                    className="rounded-lg border border-emerald-200 bg-emerald-50 p-3.5 text-xs font-medium text-emerald-800"
                    role="status"
                >
                    {twoFactor.status}
                </div>
            )}

            {twoFactor.recoveryCodes.length > 0 && (
                <div className="space-y-3 rounded-xl border border-amber-300 bg-amber-50 p-4">
                    <div>
                        <div className="text-xs font-bold uppercase tracking-wide text-amber-900">
                            Kode Pemulihan Darurat (Simpan Sekarang)
                        </div>
                        <p className="mt-1 text-xs text-amber-900/90">
                            Kode di bawah hanya ditampilkan{' '}
                            <strong>satu kali</strong>. Simpan di tempat aman
                            untuk berjaga-jaga jika ponsel Authenticator Anda
                            hilang.
                        </p>
                    </div>
                    <div className="grid grid-cols-2 gap-2 rounded-lg border border-amber-200 bg-white p-3 font-mono text-xs text-ink sm:grid-cols-4">
                        {twoFactor.recoveryCodes.map((recoveryCode) => (
                            <div
                                key={recoveryCode}
                                className="rounded bg-slate-50 px-2 py-1.5 text-center font-semibold tracking-wider"
                            >
                                {recoveryCode}
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {!twoFactor.enabled && !twoFactor.pending ? (
                <div>
                    <button
                        type="button"
                        onClick={handleEnable}
                        disabled={enabling}
                        className="inline-flex h-10 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:opacity-70"
                    >
                        {enabling ? 'Memproses...' : 'Aktifkan 2FA'}
                    </button>
                </div>
            ) : twoFactor.pending ? (
                <div className="space-y-4 rounded-xl border border-border-subtle bg-mas-green-soft/60/50 p-4">
                    <div className="space-y-1">
                        <div className="text-xs font-bold uppercase tracking-wide text-mas-green-dark">
                            Langkah Pengaturan Authenticator
                        </div>
                        <ol className="list-decimal space-y-1 pl-4 text-xs text-slate-700">
                            <li>
                                Buka aplikasi{' '}
                                <strong>Google Authenticator</strong>,{' '}
                                <strong>Microsoft Authenticator</strong>, atau{' '}
                                <strong>Authy</strong> di ponsel Anda.
                            </li>
                            <li>
                                Pilih{' '}
                                <strong>
                                    Tambah Akun → Masukkan Kunci Penyiapan
                                    (Setup Key)
                                </strong>{' '}
                                berbasis waktu (TOTP), lalu salin kunci di bawah
                                ini.
                            </li>
                            <li>
                                Masukkan 6 angka yang muncul di aplikasi ke
                                kolom konfirmasi di bawah untuk menyelesaikan
                                aktivasi.
                            </li>
                        </ol>
                    </div>

                    {twoFactor.formattedSecret && (
                        <div className="space-y-2">
                            <div className="text-xs font-semibold text-ink">
                                Kunci Penyiapan (Setup Key)
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <code className="select-all rounded-lg border border-line bg-white px-3 py-2 font-mono text-xs font-semibold tracking-wider text-ink">
                                    {twoFactor.formattedSecret}
                                </code>
                                <button
                                    type="button"
                                    onClick={handleCopySecret}
                                    className="inline-flex items-center rounded-lg border border-line bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    {copied ? 'Tersalin!' : 'Salin Kunci'}
                                </button>
                                {twoFactor.provisioningUri && (
                                    <a
                                        href={twoFactor.provisioningUri}
                                        className="inline-flex items-center rounded-lg border border-border-subtle bg-white px-3 py-2 text-xs font-semibold text-mas-green hover:bg-mas-green-soft/60"
                                    >
                                        Buka di Aplikasi Authenticator
                                    </a>
                                )}
                            </div>
                        </div>
                    )}

                    <form
                        onSubmit={handleConfirm}
                        className="space-y-3 pt-1"
                    >
                        <div>
                            <label
                                htmlFor="two_factor_confirm_code"
                                className="block text-xs font-semibold text-ink"
                            >
                                Kode Verifikasi 6 Digit
                            </label>
                            <input
                                id="two_factor_confirm_code"
                                name="code"
                                type="text"
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                maxLength={10}
                                placeholder="123456"
                                value={confirmForm.data.code}
                                onChange={(event) =>
                                    confirmForm.setData(
                                        'code',
                                        event.target.value,
                                    )
                                }
                                required
                                className="mt-1 block h-11 w-full max-w-xs px-3.5 font-mono tracking-widest"
                            />
                            {confirmForm.errors.code && (
                                <p
                                    className="mt-2 text-xs font-medium text-danger-text"
                                    role="alert"
                                >
                                    {confirmForm.errors.code}
                                </p>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <button
                                type="submit"
                                disabled={confirmForm.processing}
                                className="inline-flex h-10 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:opacity-70"
                            >
                                {confirmForm.processing
                                    ? 'Memverifikasi...'
                                    : 'Konfirmasi & Aktifkan 2FA'}
                            </button>
                        </div>
                    </form>

                    <div>
                        <button
                            type="button"
                            onClick={handleCancelPending}
                            disabled={cancelling}
                            className="text-xs font-semibold text-slate-600 hover:text-danger-text hover:underline disabled:opacity-60"
                        >
                            Batalkan pengaturan 2FA
                        </button>
                    </div>
                </div>
            ) : (
                <div className="space-y-4">
                    <p className="text-xs text-muted">
                        2FA aktif sejak{' '}
                        <span className="font-semibold text-ink">
                            {twoFactor.confirmedAtFormatted} WIB
                        </span>
                        . Sisa kode pemulihan darurat:{' '}
                        <span className="font-semibold text-ink">
                            {twoFactor.remainingRecoveryCodes} kode
                        </span>
                        .
                    </p>

                    <form
                        onSubmit={handleRegenerateCodes}
                        className="space-y-3 rounded-lg border border-line bg-slate-50/70 p-4"
                    >
                        <div className="text-xs font-semibold text-ink">
                            Buat Ulang Kode Pemulihan
                        </div>
                        <p className="text-xs text-muted">
                            Kode pemulihan lama akan hangus dan diganti dengan 8
                            kode baru.
                        </p>
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="w-full max-w-xs">
                                <label
                                    htmlFor="two_factor_recovery_password"
                                    className="block text-xs font-semibold text-ink"
                                >
                                    Kata Sandi Saat Ini
                                </label>
                                <input
                                    id="two_factor_recovery_password"
                                    name="current_password"
                                    type="password"
                                    autoComplete="current-password"
                                    value={recoveryForm.data.current_password}
                                    onChange={(event) =>
                                        recoveryForm.setData(
                                            'current_password',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    className="mt-1 block h-10 w-full px-3 text-body"
                                />
                                {recoveryForm.errors.current_password && (
                                    <p
                                        className="mt-2 text-xs font-medium text-danger-text"
                                        role="alert"
                                    >
                                        {recoveryForm.errors.current_password}
                                    </p>
                                )}
                            </div>
                            <button
                                type="submit"
                                disabled={recoveryForm.processing}
                                className="inline-flex h-10 items-center justify-center rounded-lg border border-line bg-white px-4 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:opacity-70"
                            >
                                {recoveryForm.processing
                                    ? 'Memproses...'
                                    : 'Buat Ulang Kode'}
                            </button>
                        </div>
                    </form>

                    <form
                        onSubmit={handleDisable}
                        className="space-y-3 rounded-lg border border-rose-200 bg-rose-50/40 p-4"
                    >
                        <div className="text-xs font-semibold text-rose-900">
                            Nonaktifkan 2FA
                        </div>
                        <p className="text-xs text-rose-800/80">
                            Masukkan kata sandi Anda saat ini untuk menonaktifkan
                            perlindungan dua faktor.
                        </p>
                        <div className="flex flex-wrap items-end gap-3">
                            <div className="w-full max-w-xs">
                                <label
                                    htmlFor="two_factor_disable_password"
                                    className="block text-xs font-semibold text-ink"
                                >
                                    Kata Sandi Saat Ini
                                </label>
                                <input
                                    id="two_factor_disable_password"
                                    name="current_password"
                                    type="password"
                                    autoComplete="current-password"
                                    value={disableForm.data.current_password}
                                    onChange={(event) =>
                                        disableForm.setData(
                                            'current_password',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    className="mt-1 block h-10 w-full px-3 text-body"
                                />
                                {disableForm.errors.current_password && (
                                    <p
                                        className="mt-2 text-xs font-medium text-danger-text"
                                        role="alert"
                                    >
                                        {disableForm.errors.current_password}
                                    </p>
                                )}
                            </div>
                            <button
                                type="submit"
                                disabled={disableForm.processing}
                                className="inline-flex h-10 items-center justify-center rounded-lg bg-rose-600 px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-rose-700 disabled:opacity-70"
                            >
                                {disableForm.processing
                                    ? 'Memproses...'
                                    : 'Nonaktifkan 2FA'}
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </section>
    );
}
