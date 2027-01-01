import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { FormField, TextareaInput } from '@/Components/Forms/FormInputs';
import {
    clearFormDraftKeys,
    useFormDraft,
    useUnsavedChanges,
} from '@/lib/useFormDraft';
import type { GeneratedPasswordProps, PasswordReset, RequestsIndexProps } from '@/types/admin';
import {
    DraftActionDialog,
    getRequestDraftKeys,
    RejectDialog,
    RequestList,
} from '../AccountRequests/Index';
import { PasswordFields } from '../Users/UserForm';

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

type ResetMode = 'auto' | 'manual';

interface ResetDraftData {
    mode: ResetMode;
    notes?: string;
}

export function ResetDialog({
    name,
    action,
    draftKey,
    request = false,
    requestId,
    onClose,
}: {
    name: string;
    action: string;
    draftKey?: string;
    request?: boolean;
    requestId?: number;
    onClose: () => void;
}) {
    const { auth } = usePage().props;
    const { data, setData, transform, put, processing, errors, reset } = useForm<{
        mode: ResetMode;
        password: string;
        password_confirmation: string;
        notes: string;
    }>({
        mode: 'auto',
        password: '',
        password_confirmation: '',
        notes: '',
    });

    const draftData = useMemo<ResetDraftData>(
        () => (request ? { mode: data.mode, notes: data.notes } : { mode: data.mode }),
        [request, data.mode, data.notes],
    );
    const isSafeDirty = data.mode !== 'auto' || (request && data.notes !== '');
    const hasPasswordInput =
        data.mode === 'manual' &&
        (data.password !== '' || data.password_confirmation !== '');

    const { clearDraft, notice } = useFormDraft<ResetDraftData>({
        key: draftKey ?? (requestId != null ? `password-reset:approve:${requestId}` : 'password-reset:direct'),
        enabled: Boolean(draftKey || requestId != null),
        data: draftData,
        dirty: isSafeDirty,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            setData((current) => ({
                ...current,
                mode: saved.mode === 'manual' || saved.mode === 'auto' ? saved.mode : current.mode,
                notes: request && typeof saved.notes === 'string' ? saved.notes : current.notes,
            }));
        },
        onDiscard: () => reset(),
    });

    useUnsavedChanges(hasPasswordInput && !isSafeDirty);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        transform((values) => {
            const payload: Record<string, string> = {
                mode: values.mode,
            };
            if (request) {
                payload.notes = values.notes;
            }
            if (values.mode === 'manual') {
                payload.password = values.password;
                payload.password_confirmation = values.password_confirmation;
            }
            return payload;
        });
        put(action, {
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = (page.props as { flash?: { error?: string } }).flash;
                if (!flash?.error) {
                    clearDraft();
                    if (request && requestId != null) {
                        clearFormDraftKeys(
                            getRequestDraftKeys('password-reset', requestId),
                            auth.user?.id,
                            auth.user?.role,
                        );
                    }
                    reset();
                }
                onClose();
            },
        });
    };

    return (
        <DraftActionDialog variant={request ? 'request' : 'reset'} title={request ? 'Buat Kata Sandi Baru' : 'Atur Ulang Kata Sandi Pengguna'}
            noValidate onClose={onClose} processing={processing} errors={errors} notice={notice} onSubmit={handleSubmit}
            confirm={request ? 'Konfirmasi & Aktifkan Kata Sandi' : 'Simpan Kata Sandi Baru'}>
            <p className="mb-4 mt-1 text-small text-muted">
                Masukkan kata sandi baru untuk <strong className="text-ink">{name}</strong>.
            </p>
            <div className="grid grid-cols-2 gap-2 rounded-input bg-primary/5 p-1">
                {Object.entries({ auto: 'Otomatis Sistem', manual: 'Ketik Manual' }).map(([value, label]) => (
                    <button type="button" key={value} onClick={() => setData('mode', value as ResetMode)} aria-pressed={data.mode === value}
                        className={`rounded-lg px-3 py-2 text-xs font-semibold transition ${data.mode === value
                            ? 'bg-white text-primary shadow-sm' : 'text-muted hover:text-ink'}`}>
                        {label}
                    </button>
                ))}
            </div>
            <input type="hidden" name="mode" value={data.mode} />
            {data.mode === 'auto' ? (
                <div className="space-y-1 rounded-input border border-blue-200 bg-blue-50/70 p-3.5 text-xs text-blue-900">
                    <div className="font-semibold">Kata Sandi Sementara Dibuat Otomatis oleh Sistem</div>
                    <p className="text-blue-800/90">{request
                        ? 'Admin tidak perlu mengetik kata sandi manual. Sistem akan membuat kata sandi kuat 12 karakter (huruf besar, huruf kecil, dan angka) dan menampilkannya satu kali setelah disetujui.'
                        : 'Sistem akan membuat kata sandi kuat 12 karakter dan menampilkannya satu kali setelah disimpan.'}</p>
                </div>
            ) : (
                <PasswordFields
                    suffix=" Baru"
                    directReset={!request}
                    password={data.password}
                    passwordConfirmation={data.password_confirmation}
                    onPasswordChange={(value) => setData('password', value)}
                    onPasswordConfirmationChange={(value) => setData('password_confirmation', value)}
                />
            )}
            {request && (
                <FormField htmlFor="approve_notes" label="Catatan Admin (Opsional)">
                    <TextareaInput name="notes" id="approve_notes" rows={2} value={data.notes}
                        onChange={(event) => setData('notes', event.target.value)}
                        placeholder="Contoh: Kata sandi sementara telah dikirimkan via WA/Email" />
                </FormField>
            )}
        </DraftActionDialog>
    );
}

export default function Index(props: RequestsIndexProps<PasswordReset> & GeneratedPasswordProps) {
    const [dialog, setDialog] = useState<{ item: PasswordReset; approve: boolean } | null>(null);
    const close = () => setDialog(null);

    return (
        <RequestList {...props} banner={<GeneratedPassword {...props} />} actions={(item) => (
            <div className="flex flex-wrap items-center justify-end gap-x-3 gap-y-1">
                {item.google_connected ? (
                    <span className="cursor-not-allowed text-muted" title="Akun Google SSO tidak perlu mengatur ulang kata sandi secara manual">Masuk via Google</span>
                ) : (
                    <button type="button" onClick={() => setDialog({ item, approve: true })} className="text-primary transition hover:text-primary-dark">Proses</button>
                )}
                <button type="button" onClick={() => setDialog({ item, approve: false })} className="text-danger-text transition hover:underline">Tolak</button>
            </div>
        )}>
            {dialog && (dialog.approve ? (
                <ResetDialog
                    request
                    requestId={dialog.item.id}
                    draftKey={`password-reset:approve:${dialog.item.id}`}
                    name={`${dialog.item.name ?? '-'} (${dialog.item.email})`}
                    action={route('admin.password-resets.approve', dialog.item.id)}
                    onClose={close}
                />
            ) : <RejectDialog item={dialog.item} onClose={close} />)}
        </RequestList>
    );
}
