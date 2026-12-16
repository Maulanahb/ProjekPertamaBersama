import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Icon from '@/Components/Ui/Icon';

export interface UpdatePasswordFormProps {
    status: string | null;
}

export default function UpdatePasswordForm({
    status,
}: UpdatePasswordFormProps) {
    const form = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.put(route('password.update'), {
            errorBag: 'updatePassword',
            preserveScroll: true,
            onSuccess: () => form.reset(),
            onError: () => {
                if (form.errors.password) {
                    form.reset('password', 'password_confirmation');
                }
                if (form.errors.current_password) {
                    form.reset('current_password');
                }
            },
        });
    };

    return (
        <section>
            <header>
                <h2 className="text-base font-bold text-ink">
                    Perbarui Kata Sandi
                </h2>
                <p className="mt-1 text-xs text-muted">
                    Pastikan akun Anda menggunakan kata sandi yang aman untuk
                    mencegah akses tidak sah.
                </p>
            </header>

            <form
                onSubmit={handleSubmit}
                noValidate
                className="mt-5 space-y-4"
            >
                <div>
                    <label
                        htmlFor="update_password_current_password"
                        className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600"
                    >
                        Kata Sandi Saat Ini
                    </label>
                    <input
                        id="update_password_current_password"
                        name="current_password"
                        type="password"
                        value={form.data.current_password}
                        onChange={(event) =>
                            form.setData('current_password', event.target.value)
                        }
                        autoComplete="current-password"
                        className="mt-1 block h-11 w-full px-3.5 text-body"
                    />
                    {form.errors.current_password && (
                        <p
                            className="mt-2 text-xs font-medium text-danger-text"
                            role="alert"
                        >
                            {form.errors.current_password}
                        </p>
                    )}
                </div>

                <div>
                    <label
                        htmlFor="update_password_password"
                        className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600"
                    >
                        Kata Sandi Baru
                    </label>
                    <input
                        id="update_password_password"
                        name="password"
                        type="password"
                        value={form.data.password}
                        onChange={(event) =>
                            form.setData('password', event.target.value)
                        }
                        autoComplete="new-password"
                        placeholder="Min. 10 karakter (huruf besar, kecil & angka)"
                        className="mt-1 block h-11 w-full px-3.5 text-body"
                    />
                    <p className="mt-1.5 text-xs text-muted">
                        Minimal 10 karakter, mengandung huruf besar, huruf
                        kecil, dan angka, serta tidak boleh memuat alamat email.
                    </p>
                    {form.errors.password && (
                        <p
                            className="mt-2 text-xs font-medium text-danger-text"
                            role="alert"
                        >
                            {form.errors.password}
                        </p>
                    )}
                </div>

                <div>
                    <label
                        htmlFor="update_password_password_confirmation"
                        className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600"
                    >
                        Konfirmasi Kata Sandi Baru
                    </label>
                    <input
                        id="update_password_password_confirmation"
                        name="password_confirmation"
                        type="password"
                        value={form.data.password_confirmation}
                        onChange={(event) =>
                            form.setData(
                                'password_confirmation',
                                event.target.value,
                            )
                        }
                        autoComplete="new-password"
                        className="mt-1 block h-11 w-full px-3.5 text-body"
                    />
                    {form.errors.password_confirmation && (
                        <p
                            className="mt-2 text-xs font-medium text-danger-text"
                            role="alert"
                        >
                            {form.errors.password_confirmation}
                        </p>
                    )}
                </div>

                <div className="flex items-center gap-3 pt-2">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex h-10 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:opacity-70"
                    >
                        {form.processing
                            ? 'Menyimpan...'
                            : 'Perbarui Kata Sandi'}
                    </button>

                    {(form.recentlySuccessful ||
                        status === 'password-updated') && (
                        <p
                            className="flex items-center gap-1 text-xs font-semibold text-emerald-600"
                            role="status"
                        >
                            <Icon name="check" className="h-4 w-4" />
                            <span>Kata sandi berhasil diperbarui.</span>
                        </p>
                    )}
                </div>
            </form>
        </section>
    );
}
