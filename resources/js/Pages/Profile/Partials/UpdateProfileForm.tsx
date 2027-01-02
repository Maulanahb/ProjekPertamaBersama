import { router, useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import Icon from '@/Components/Ui/Icon';
import { useFormDraft } from '@/lib/useFormDraft';
import type { ProfileUser } from '@/types/auth';

export interface UpdateProfileFormProps {
    profileUser: ProfileUser;
    status: string | null;
}

export default function UpdateProfileForm({
    profileUser,
    status,
}: UpdateProfileFormProps) {
    const form = useForm({
        name: profileUser.name,
        email: profileUser.email,
    });

    const { clearDraft, notice } = useFormDraft({
        key: 'profile:update',
        data: form.data,
        dirty: form.isDirty,
        restore: (saved) => {
            form.setData({
                name:
                    typeof saved.name === 'string'
                        ? saved.name
                        : profileUser.name,
                email:
                    typeof saved.email === 'string'
                        ? saved.email
                        : profileUser.email,
            });
        },
    });

    const [sendingVerification, setSendingVerification] = useState(false);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.patch(route('profile.update'), {
            preserveScroll: true,
            onSuccess: () => clearDraft(),
        });
    };

    const handleResendVerification = () => {
        if (sendingVerification) {
            return;
        }
        setSendingVerification(true);
        router.post(
            route('verification.send'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setSendingVerification(false),
            },
        );
    };

    return (
        <section>
            <header>
                <h2 className="text-base font-bold text-ink">
                    Informasi Profil
                </h2>
                <p className="mt-1 text-xs text-muted">
                    Perbarui nama staf dan alamat email yang digunakan untuk
                    masuk ke sistem.
                </p>
            </header>

            {notice && <div className="mt-4">{notice}</div>}

            <form onSubmit={handleSubmit} className="mt-5 space-y-4">
                {notice}
                <div>
                    <label
                        htmlFor="name"
                        className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600"
                    >
                        Nama Lengkap
                    </label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        required
                        autoFocus
                        autoComplete="name"
                        className="mt-1 block h-11 w-full px-3.5 text-body"
                    />
                    {form.errors.name && (
                        <p
                            className="mt-2 text-xs font-medium text-danger-text"
                            role="alert"
                        >
                            {form.errors.name}
                        </p>
                    )}
                </div>

                <div>
                    <label
                        htmlFor="email"
                        className="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-600"
                    >
                        Alamat Email
                    </label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        value={form.data.email}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                        required
                        autoComplete="username"
                        className="mt-1 block h-11 w-full px-3.5 text-body"
                    />
                    {form.errors.email && (
                        <p
                            className="mt-2 text-xs font-medium text-danger-text"
                            role="alert"
                        >
                            {form.errors.email}
                        </p>
                    )}

                    {profileUser.mustVerifyEmail &&
                        !profileUser.emailVerified && (
                            <div>
                                <p className="mt-2 text-xs text-slate-700">
                                    Email Anda belum diverifikasi.{' '}
                                    <button
                                        type="button"
                                        onClick={handleResendVerification}
                                        disabled={sendingVerification}
                                        className="font-medium text-primary underline hover:text-primary-dark disabled:opacity-60"
                                    >
                                        Klik di sini untuk mengirim ulang tautan
                                        verifikasi.
                                    </button>
                                </p>

                                {status === 'verification-link-sent' && (
                                    <p
                                        className="mt-2 text-xs font-medium text-emerald-600"
                                        role="status"
                                    >
                                        Tautan verifikasi baru telah dikirimkan
                                        ke alamat email Anda.
                                    </p>
                                )}
                            </div>
                        )}
                </div>

                <div className="flex items-center gap-3 pt-2">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex h-10 items-center justify-center rounded-lg bg-primary px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-dark disabled:opacity-70"
                    >
                        {form.processing ? 'Menyimpan...' : 'Simpan Profil'}
                    </button>

                    {(form.recentlySuccessful ||
                        status === 'profile-updated') && (
                        <p
                            className="flex items-center gap-1 text-xs font-semibold text-emerald-600"
                            role="status"
                        >
                            <Icon name="check" className="h-4 w-4" />
                            <span>Profil berhasil disimpan.</span>
                        </p>
                    )}
                </div>
            </form>
        </section>
    );
}
