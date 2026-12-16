import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { FormField, TextareaInput } from '@/Components/Forms/FormInputs';
import type { GeneratedPasswordProps, PasswordReset, RequestsIndexProps } from '@/types/admin';
import { RejectDialog, RequestList } from '../AccountRequests/Index';
import { ActionDialog, PasswordFields } from '../Users/UserForm';

export function GeneratedPassword({ generatedPassword, generatedPasswordUser }: GeneratedPasswordProps) {
    const { flash } = usePage();
    const [copyLabel, setCopyLabel] = useState('Salin Kata Sandi');
    const password = generatedPassword ?? flash.generatedPassword;
    const recipient = generatedPasswordUser ?? flash.generatedPasswordUser;

    useEffect(() => {
        if (generatedPassword) {
            // Flash Inertia tidak ikut disimpan dalam riwayat navigasi.
            router.replace({
                preserveState: true,
                preserveScroll: true,
                props: (props) => ({ ...props, generatedPassword: null, generatedPasswordUser: null }),
                flash: (current) => ({ ...current, generatedPassword, generatedPasswordUser }),
            });
        }
    }, [generatedPassword, generatedPasswordUser]);

    if (typeof password !== 'string' || typeof recipient !== 'string') {
        return null;
    }

    async function copy(value: string) {
        try {
            await navigator.clipboard.writeText(value);
            setCopyLabel('Tersalin!');
        } catch {
            setCopyLabel('Salin secara manual');
        }
        window.setTimeout(() => setCopyLabel('Salin Kata Sandi'), 2000);
    }

    return (
        <div role="status" className="space-y-2 rounded-input border border-emerald-300 bg-emerald-50 p-4 text-body text-emerald-950">
            <div className="font-semibold text-emerald-900">Kata Sandi Sementara Otomatis Berhasil Dibuat</div>
            <p className="text-small text-emerald-900/90">
                Pengguna: <strong>{recipient}</strong>. Kata sandi ini hanya ditampilkan <strong>satu kali</strong> — salin dan kirimkan melalui kanal internal ke staf terkait.
            </p>
            <div className="flex flex-wrap items-center gap-2 pt-1">
                <code className="select-all rounded-lg border border-emerald-300 bg-white px-3 py-1.5 font-mono text-sm font-bold tracking-wider text-ink">{password}</code>
                <button type="button" onClick={() => copy(password)} className="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-800">
                    {copyLabel}
                </button>
            </div>
        </div>
    );
}

export function ResetDialog({ name, action, request = false, onClose }: {
    name: string; action: string; request?: boolean; onClose: () => void;
}) {
    const [mode, setMode] = useState('auto');
    return (
        <ActionDialog variant={request ? 'request' : 'reset'} title={request ? 'Buat Kata Sandi Baru' : 'Atur Ulang Kata Sandi Pengguna'}
            action={action} method="put" noValidate onClose={onClose}
            confirm={request ? 'Konfirmasi & Aktifkan Kata Sandi' : 'Simpan Kata Sandi Baru'}>
            <p className="mb-4 mt-1 text-small text-muted">
                Masukkan kata sandi baru untuk <strong className="text-ink">{name}</strong>{request && ' sesuai UC-02 Langkah 7'}.
            </p>
            <div className="grid grid-cols-2 gap-2 rounded-input bg-primary/5 p-1">
                {Object.entries({ auto: 'Otomatis Sistem', manual: 'Ketik Manual' }).map(([value, label]) => (
                    <button type="button" key={value} onClick={() => setMode(value)} aria-pressed={mode === value}
                        className={`rounded-lg px-3 py-2 text-xs font-semibold transition ${mode === value
                            ? 'bg-white text-primary shadow-sm' : 'text-muted hover:text-ink'}`}>
                        {label}
                    </button>
                ))}
            </div>
            <input type="hidden" name="mode" value={mode} />
            {mode === 'auto' ? (
                <div className="space-y-1 rounded-input border border-blue-200 bg-blue-50/70 p-3.5 text-xs text-blue-900">
                    <div className="font-semibold">Kata Sandi Sementara Dibuat Otomatis oleh Sistem</div>
                    <p className="text-blue-800/90">{request
                        ? 'Admin tidak perlu mengetik kata sandi manual. Sistem akan membuat kata sandi kuat 12 karakter (huruf besar, huruf kecil, dan angka) dan menampilkannya satu kali setelah disetujui.'
                        : 'Sistem akan membuat kata sandi kuat 12 karakter dan menampilkannya satu kali setelah disimpan.'}</p>
                </div>
            ) : <PasswordFields suffix=" Baru" directReset={!request} />}
            {request && (
                <FormField htmlFor="approve_notes" label="Catatan Admin (Opsional)">
                    <TextareaInput name="notes" id="approve_notes" rows={2} placeholder="Contoh: Kata sandi sementara telah dikirimkan via WA/Email" />
                </FormField>
            )}
        </ActionDialog>
    );
}

export default function Index(props: RequestsIndexProps<PasswordReset> & GeneratedPasswordProps) {
    const [dialog, setDialog] = useState<{ item: PasswordReset; approve: boolean } | null>(null);
    const close = () => setDialog(null);

    return (
        <RequestList {...props} banner={<GeneratedPassword {...props} />} actions={(item) => (
            <div className="flex flex-wrap items-center justify-end gap-x-3 gap-y-1">
                {item.google_connected ? (
                    <span className="cursor-not-allowed text-muted" title="Akun Google SSO tidak memerlukan reset kata sandi manual">Masuk via Google</span>
                ) : (
                    <button type="button" onClick={() => setDialog({ item, approve: true })} className="text-primary transition hover:text-primary-dark">Proses</button>
                )}
                <button type="button" onClick={() => setDialog({ item, approve: false })} className="text-danger-text transition hover:underline">Tolak</button>
            </div>
        )}>
            {dialog && (dialog.approve ? (
                <ResetDialog request name={`${dialog.item.name ?? '-'} (${dialog.item.email})`}
                    action={route('admin.password-resets.approve', dialog.item.id)} onClose={close} />
            ) : <RejectDialog item={dialog.item} onClose={close} />)}
        </RequestList>
    );
}
