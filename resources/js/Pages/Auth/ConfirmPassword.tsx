import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import GuestLayout from '@/Layouts/GuestLayout';

export default function ConfirmPassword() {
    const form = useForm({
        password: '',
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(route('password.confirm'), {
            onFinish: () => form.reset('password'),
        });
    };

    return (
        <GuestLayout
            title="Konfirmasi Kata Sandi"
            hideAccountRequestFooter
            intro={
                <>
                    <h1 className="font-display text-2xl font-bold tracking-tight text-ink">
                        Konfirmasi Kata Sandi
                    </h1>
                    <p className="mt-1 text-sm text-muted">
                        Area ini dilindungi keamanan tambahan. Masukkan kata
                        sandi Anda untuk melanjutkan.
                    </p>
                </>
            }
        >
            <form onSubmit={handleSubmit} className="space-y-4">
                <div>
                    <label
                        htmlFor="password"
                        className="mb-1.5 block text-label uppercase text-muted"
                    >
                        Kata Sandi
                    </label>
                    <input
                        id="password"
                        type="password"
                        name="password"
                        value={form.data.password}
                        onChange={(event) =>
                            form.setData('password', event.target.value)
                        }
                        required
                        autoFocus
                        autoComplete="current-password"
                        className="h-11 w-full px-3.5 text-body"
                    />
                    {form.errors.password && (
                        <p
                            className="mt-1.5 text-xs font-medium text-danger-text"
                            role="alert"
                        >
                            {form.errors.password}
                        </p>
                    )}
                </div>

                <div className="flex justify-end pt-2">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex h-10 items-center justify-center rounded-lg bg-primary px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:opacity-70"
                    >
                        {form.processing ? 'Memverifikasi...' : 'Konfirmasi'}
                    </button>
                </div>
            </form>
        </GuestLayout>
    );
}
