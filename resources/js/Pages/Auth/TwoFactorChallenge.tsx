import { router, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import Icon from '@/Components/Ui/Icon';
import GuestLayout from '@/Layouts/GuestLayout';
import type { TwoFactorChallengeProps } from '@/types/auth';

export default function TwoFactorChallenge({
    maskedEmail,
}: TwoFactorChallengeProps) {
    const form = useForm({
        code: '',
        recovery_code: '',
    });

    const [useRecovery, setUseRecovery] = useState(
        Boolean(form.errors.recovery_code),
    );
    const [cancelling, setCancelling] = useState(false);

    const firstError =
        form.errors.code ??
        form.errors.recovery_code ??
        Object.values(form.errors)[0] ??
        null;

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) =>
            useRecovery
                ? { code: '', recovery_code: data.recovery_code }
                : { code: data.code, recovery_code: '' },
        );
        form.post(route('two-factor.verify'));
    };

    const handleCancel = () => {
        if (cancelling) {
            return;
        }
        setCancelling(true);
        router.post(
            route('two-factor.cancel'),
            {},
            {
                onFinish: () => setCancelling(false),
            },
        );
    };

    const toggleMode = () => {
        setUseRecovery((prev) => {
            const next = !prev;
            form.clearErrors();
            if (next) {
                form.setData('code', '');
            } else {
                form.setData('recovery_code', '');
            }
            return next;
        });
    };

    return (
        <GuestLayout
            title="Verifikasi Dua Faktor (2FA)"
            back={
                <button
                    type="button"
                    onClick={handleCancel}
                    disabled={cancelling}
                    className="inline-flex items-center gap-1.5 py-1 text-xs font-semibold text-slate-600 transition-colors hover:text-primary disabled:opacity-60"
                >
                    <Icon name="arrow-left" className="h-3.5 w-3.5" />
                    <span>Kembali ke Halaman Masuk</span>
                </button>
            }
            intro={
                <>
                    <div className="mb-2 inline-flex items-center gap-1.5 rounded-md bg-primary/10 px-2.5 py-0.5 text-[11px] font-bold uppercase text-mas-green">
                        <span>Verifikasi Dua Faktor (2FA)</span>
                    </div>
                    <h1 className="font-display text-2xl font-bold tracking-tight text-ink">
                        Masukkan Kode Autentikasi
                    </h1>
                    <p className="mt-1 text-sm text-muted">
                        Akun{' '}
                        <span className="font-semibold text-ink">
                            {maskedEmail}
                        </span>{' '}
                        dilindungi autentikasi dua faktor.
                    </p>
                </>
            }
        >
            {firstError && (
                <div
                    className="mb-5 flex gap-3 rounded-lg border border-danger-text/20 bg-danger-bg p-3.5 text-xs text-danger-text"
                    role="alert"
                >
                    <Icon
                        name="alert-circle"
                        className="mt-0.5 h-4 w-4 shrink-0"
                    />
                    <div>
                        <div className="font-bold">Verifikasi Gagal</div>
                        <div>{firstError}</div>
                    </div>
                </div>
            )}

            <form onSubmit={handleSubmit} className="space-y-4">
                {!useRecovery ? (
                    <div>
                        <label
                            htmlFor="code"
                            className="mb-1.5 block text-xs font-semibold text-ink"
                        >
                            Kode 6 Digit (Google / Microsoft Authenticator)
                        </label>
                        <input
                            id="code"
                            name="code"
                            type="text"
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            maxLength={10}
                            placeholder="123456"
                            autoFocus
                            value={form.data.code}
                            onChange={(event) =>
                                form.setData('code', event.target.value)
                            }
                            className="w-full rounded-lg border border-line bg-white px-3.5 py-2.5 text-center font-mono text-lg tracking-[0.35em] text-ink placeholder:tracking-normal placeholder:text-slate-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                        />
                        <p className="mt-1.5 text-xs text-muted">
                            Buka aplikasi Authenticator di ponsel Anda dan
                            masukkan 6 angka yang tampil.
                        </p>
                    </div>
                ) : (
                    <div>
                        <label
                            htmlFor="recovery_code"
                            className="mb-1.5 block text-xs font-semibold text-ink"
                        >
                            Kode Pemulihan Sekali Pakai
                        </label>
                        <input
                            id="recovery_code"
                            name="recovery_code"
                            type="text"
                            autoComplete="off"
                            placeholder="XXXXX-XXXXX"
                            autoFocus
                            value={form.data.recovery_code}
                            onChange={(event) =>
                                form.setData(
                                    'recovery_code',
                                    event.target.value,
                                )
                            }
                            className="w-full rounded-lg border border-line bg-white px-3.5 py-2.5 text-center font-mono text-base uppercase tracking-widest text-ink placeholder:text-slate-400 focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                        />
                        <p className="mt-1.5 text-xs text-muted">
                            Gunakan salah satu kode pemulihan darurat yang Anda
                            simpan saat mengaktifkan 2FA.
                        </p>
                    </div>
                )}

                <button
                    type="submit"
                    disabled={form.processing}
                    className="flex w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark focus:outline-none focus:ring-2 focus:ring-primary/30 disabled:opacity-70"
                >
                    <span>
                        {form.processing
                            ? 'Memverifikasi...'
                            : 'Verifikasi & Masuk'}
                    </span>
                </button>
            </form>

            <div className="mt-5 border-t border-line pt-4 text-center">
                <button
                    type="button"
                    onClick={toggleMode}
                    className="text-xs font-semibold text-mas-green hover:text-primary-dark hover:underline"
                >
                    {useRecovery
                        ? 'Gunakan kode 6 digit Authenticator'
                        : 'Tidak bisa mengakses Authenticator? Gunakan kode pemulihan'}
                </button>
            </div>
        </GuestLayout>
    );
}
