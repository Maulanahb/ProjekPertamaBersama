import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import GuestLayout from '@/Layouts/GuestLayout';
import type { ResetPasswordPageProps } from '@/types/auth';

export default function ResetPassword({ token, email }: ResetPasswordPageProps) {
    const form = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(route('password.store'), {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    };

    return (
        <GuestLayout
            title="Atur Ulang Kata Sandi"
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
                    <h1 className="font-display text-2xl font-bold tracking-tight text-ink">
                        Atur Ulang Kata Sandi
                    </h1>
                    <p className="mt-1 text-sm text-muted">
                        Masukkan kata sandi baru untuk mengakses kembali akun
                        staf Anda.
                    </p>
                </>
            }
        >
            <form onSubmit={handleSubmit} className="space-y-4">
                <div>
                    <label
                        htmlFor="email"
                        className="mb-1.5 block text-label uppercase text-muted"
                    >
                        Email
                    </label>
                    <input
                        id="email"
                        type="email"
                        name="email"
                        value={form.data.email}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                        required
                        autoFocus
                        autoComplete="username"
                        className="h-11 w-full px-3.5 text-body"
                    />
                    {form.errors.email && (
                        <p
                            className="mt-1.5 text-xs font-medium text-danger-text"
                            role="alert"
                        >
                            {form.errors.email}
                        </p>
                    )}
                </div>

                <div>
                    <label
                        htmlFor="password"
                        className="mb-1.5 block text-label uppercase text-muted"
                    >
                        Kata Sandi Baru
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
                        autoComplete="new-password"
                        placeholder="Min. 10 karakter (huruf besar, kecil & angka)"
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

                <div>
                    <label
                        htmlFor="password_confirmation"
                        className="mb-1.5 block text-label uppercase text-muted"
                    >
                        Konfirmasi Kata Sandi
                    </label>
                    <input
                        id="password_confirmation"
                        type="password"
                        name="password_confirmation"
                        value={form.data.password_confirmation}
                        onChange={(event) =>
                            form.setData(
                                'password_confirmation',
                                event.target.value,
                            )
                        }
                        required
                        autoComplete="new-password"
                        className="h-11 w-full px-3.5 text-body"
                    />
                    {form.errors.password_confirmation && (
                        <p
                            className="mt-1.5 text-xs font-medium text-danger-text"
                            role="alert"
                        >
                            {form.errors.password_confirmation}
                        </p>
                    )}
                </div>

                <div className="flex items-center justify-end pt-2">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex h-11 items-center justify-center rounded-lg bg-primary px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:opacity-70"
                    >
                        {form.processing
                            ? 'Menyimpan...'
                            : 'Atur Ulang Kata Sandi'}
                    </button>
                </div>
            </form>
        </GuestLayout>
    );
}
