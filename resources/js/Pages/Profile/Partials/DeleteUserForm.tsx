import { useForm } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/Components/Ui/Dialog';

export default function DeleteUserForm() {
    const [open, setOpen] = useState(false);

    const form = useForm({
        password: '',
    });

    const handleClose = () => {
        if (form.processing) {
            return;
        }
        setOpen(false);
        form.clearErrors();
        form.reset();
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.delete(route('profile.destroy'), {
            errorBag: 'userDeletion',
            preserveScroll: true,
            onSuccess: () => handleClose(),
            onFinish: () => form.reset('password'),
        });
    };

    return (
        <section className="space-y-4">
            <header>
                <h2 className="text-base font-bold text-rose-700">
                    Hapus Akun Administrator
                </h2>
                <p className="mt-1 text-xs text-muted">
                    Tindakan ini akan menghapus akun administrator Anda secara
                    permanen. Mohon berhati-hati sebelum melanjutkan.
                </p>
            </header>

            <button
                type="button"
                onClick={() => setOpen(true)}
                className="inline-flex h-10 items-center justify-center rounded-lg bg-rose-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-700"
            >
                Hapus Akun Ini
            </button>

            <Dialog
                open={open}
                onOpenChange={(nextOpen) => {
                    if (!nextOpen) {
                        handleClose();
                    }
                }}
            >
                <DialogContent className="max-w-lg p-6">
                    <form onSubmit={handleSubmit}>
                        <DialogTitle className="text-base font-bold text-ink">
                            Apakah Anda yakin ingin menghapus akun ini?
                        </DialogTitle>
                        <DialogDescription className="mt-1 text-xs text-muted">
                            Setelah akun dihapus, sesi Anda akan segera berakhir
                            dan akun tidak dapat diakses kembali. Masukkan kata
                            sandi akun Anda untuk konfirmasi.
                        </DialogDescription>

                        <div className="mt-4">
                            <label
                                htmlFor="delete_account_password"
                                className="sr-only"
                            >
                                Kata Sandi
                            </label>
                            <input
                                id="delete_account_password"
                                name="password"
                                type="password"
                                value={form.data.password}
                                onChange={(event) =>
                                    form.setData('password', event.target.value)
                                }
                                placeholder="Masukkan kata sandi untuk konfirmasi"
                                autoComplete="current-password"
                                className="mt-1 block h-11 w-full px-3.5 text-body sm:w-3/4"
                            />
                            {form.errors.password && (
                                <p
                                    className="mt-2 text-xs font-medium text-danger-text"
                                    role="alert"
                                >
                                    {form.errors.password}
                                </p>
                            )}
                        </div>

                        <div className="mt-6 flex justify-end gap-2.5">
                            <button
                                type="button"
                                onClick={handleClose}
                                disabled={form.processing}
                                className="inline-flex h-10 items-center justify-center rounded-lg border border-line bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="inline-flex h-10 items-center justify-center rounded-lg bg-rose-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-700 disabled:opacity-60"
                            >
                                {form.processing
                                    ? 'Menghapus...'
                                    : 'Ya, Hapus Akun'}
                            </button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </section>
    );
}
