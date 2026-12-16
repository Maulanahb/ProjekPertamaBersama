import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import GuestLayout from '@/Layouts/GuestLayout';
import { performSafeLogout } from '@/lib/navigation';
import type { VerifyEmailPageProps } from '@/types/auth';

export default function VerifyEmail({ status }: VerifyEmailPageProps) {
    const form = useForm({});

    const handleResend = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(route('verification.send'));
    };

    return (
        <GuestLayout
            title="Verifikasi Alamat Email"
            hideAccountRequestFooter
            intro={
                <>
                    <h1 className="font-display text-2xl font-bold tracking-tight text-ink">
                        Verifikasi Alamat Email
                    </h1>
                    <p className="mt-1 text-sm text-muted">
                        Konfirmasi email Anda sebelum melanjutkan penggunaan
                        sistem.
                    </p>
                </>
            }
        >
            <p className="mb-4 text-sm leading-relaxed text-slate-600">
                Terima kasih telah mendaftar. Sebelum memulai, silakan
                verifikasi alamat email Anda dengan mengeklik tautan yang baru
                saja kami kirimkan. Jika Anda belum menerima email tersebut,
                kami dapat mengirimkannya kembali.
            </p>

            {status === 'verification-link-sent' && (
                <div
                    className="mb-4 rounded-lg border border-success-text/20 bg-success-bg p-3 text-xs font-medium text-success-text"
                    role="status"
                >
                    Tautan verifikasi baru telah dikirimkan ke alamat email yang
                    terdaftar pada akun Anda.
                </div>
            )}

            <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
                <form onSubmit={handleResend}>
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex h-10 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:opacity-70"
                    >
                        {form.processing
                            ? 'Mengirim...'
                            : 'Kirim Ulang Email Verifikasi'}
                    </button>
                </form>

                <button
                    type="button"
                    onClick={() => performSafeLogout(route('logout'))}
                    className="rounded-md text-sm text-slate-600 underline hover:text-ink"
                >
                    Keluar
                </button>
            </div>
        </GuestLayout>
    );
}
