import { router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';
import {
    FormField,
    RequiredFieldsLegend,
    TextareaInput,
} from '@/Components/Forms/FormInputs';
import {
    clearFormDraftKeys,
    useFormDraft,
    useUnsavedChanges,
} from '@/lib/useFormDraft';
import type { GeneratedPasswordProps, PasswordReset, RequestsIndexProps } from '@/types/admin';
import {
    getRequestDraftKeys,
    getRequestHttpExceptionMessage,
    PASSWORD_RESET_ALREADY_PROCESSED_MESSAGE,
    RejectDialog,
    REQUEST_NETWORK_ERROR_MESSAGE,
    RequestDialog,
    RequestList,
} from '../AccountRequests/Index';
import {
    focusFirstInvalidField,
    PasswordFields,
    usePasswordValidation,
} from '../Users/UserForm';

type ResetMode = 'auto' | 'manual';

const resetModes: Array<[ResetMode, string]> = [
    ['auto', 'Otomatis Sistem'],
    ['manual', 'Ketik Manual'],
];

interface ResetDraftData {
    mode: ResetMode;
    notes?: string;
}

function deriveResetDraftKey(action: string): string {
    try {
        const origin = typeof window !== 'undefined' ? window.location.origin : 'http://localhost';
        const pathname = new URL(action, origin).pathname;
        const resetRequestMatch = pathname.match(/\/admin\/password-resets\/(\d+)\/approve$/);
        if (resetRequestMatch) {
            return `password-reset:approve:${resetRequestMatch[1]}`;
        }
        const userResetMatch = pathname.match(/\/admin\/users\/(\d+)\/reset-password$/);
        if (userResetMatch) {
            return `admin-user:reset-password:${userResetMatch[1]}`;
        }
        return `password-reset:action:${pathname.replace(/[^a-zA-Z0-9_-]+/g, '-')}`;
    } catch {
        return `password-reset:action:${action.replace(/[^a-zA-Z0-9_-]+/g, '-')}`;
    }
}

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

export function ResetDialog({ name, action, draftKey, request = false, requestId, onClose }: {
    name: string; action: string; draftKey?: string; request?: boolean; requestId?: number; onClose: () => void;
}) {
    const { auth } = usePage().props;
    const formRef = useRef<HTMLFormElement>(null);
    const [transportError, setTransportError] = useState<string | null>(null);
    const { data, setData, transform, put, processing, errors, reset, clearErrors } = useForm<{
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

    const passwordValidation = usePasswordValidation({
        password: data.password,
        passwordConfirmation: data.password_confirmation,
        suffix: ' Baru',
        serverErrors: errors,
        clearServerError: (field) => clearErrors(field),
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
        key: draftKey ?? deriveResetDraftKey(action),
        data: draftData,
        dirty: isSafeDirty,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            setData((current) => ({
                ...current,
                mode: saved.mode === 'auto' || saved.mode === 'manual' ? saved.mode : current.mode,
                notes: request && typeof saved.notes === 'string' ? saved.notes : current.notes,
            }));
        },
        onDiscard: () => {
            reset();
            clearErrors();
            setTransportError(null);
            passwordValidation.resetPasswordErrors();
        },
    });

    useUnsavedChanges(hasPasswordInput && !isSafeDirty);

    const clearResetRequestDrafts = () => {
        clearDraft();
        if (request && requestId != null) {
            clearFormDraftKeys(
                getRequestDraftKeys('password-reset', requestId),
                auth.user?.id,
                auth.user?.role,
            );
        }
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (processing) {
            return;
        }
        setTransportError(null);
        if (data.mode === 'manual') {
            const passwordErrors = passwordValidation.validate();
            if (Object.keys(passwordErrors).length > 0) {
                focusFirstInvalidField(
                    formRef.current,
                    ['password', 'password_confirmation'],
                    passwordErrors,
                );
                return;
            }
        }
        if (typeof navigator !== 'undefined' && navigator.onLine === false) {
            setTransportError(REQUEST_NETWORK_ERROR_MESSAGE);
            formRef.current
                ?.querySelector<HTMLElement>('[data-transport-error]')
                ?.focus();
            return;
        }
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
                    clearResetRequestDrafts();
                    passwordValidation.resetPasswordErrors();
                    reset();
                }
                onClose();
            },
            onError: (serverErrors) => {
                if (
                    request &&
                    requestId != null &&
                    serverErrors.status?.trim() ===
                        PASSWORD_RESET_ALREADY_PROCESSED_MESSAGE
                ) {
                    clearResetRequestDrafts();
                    passwordValidation.resetPasswordErrors();
                    reset();
                    onClose();
                    return;
                }
                focusFirstInvalidField(
                    formRef.current,
                    ['password', 'password_confirmation', 'notes'],
                    serverErrors,
                );
            },
            onHttpException: (response) => {
                setTransportError(getRequestHttpExceptionMessage(response?.status));
                return false;
            },
            onNetworkError: () => {
                setTransportError(REQUEST_NETWORK_ERROR_MESSAGE);
                return false;
            },
        });
    };

    return (
        <RequestDialog
            variant={request ? 'request' : 'reset'}
            title={request ? 'Buat Kata Sandi Baru' : 'Atur Ulang Kata Sandi Pengguna'}
            confirm={request ? 'Konfirmasi & Aktifkan Kata Sandi' : 'Simpan Kata Sandi Baru'}
            noValidate
            formRef={formRef}
            processing={processing}
            errors={errors}
            transportError={transportError}
            notice={notice}
            onClose={onClose}
            onSubmit={handleSubmit}
        >
            <p className="mb-4 mt-1 text-small text-muted">
                Masukkan kata sandi baru untuk <strong className="text-ink">{name}</strong>.
            </p>
            <div className="grid grid-cols-2 gap-2 rounded-input bg-primary/5 p-1">
                {resetModes.map(([value, label]) => (
                    <button
                        type="button"
                        key={value}
                        onClick={() => {
                            setData('mode', value);
                            if (transportError) {
                                setTransportError(null);
                            }
                            if (value === 'auto') {
                                passwordValidation.resetPasswordErrors();
                                clearErrors('password', 'password_confirmation');
                            }
                        }}
                        aria-pressed={data.mode === value}
                        className={`rounded-lg px-3 py-2 text-xs font-semibold transition ${data.mode === value
                            ? 'bg-white text-primary shadow-sm' : 'text-muted hover:text-ink'}`}
                    >
                        {label}
                    </button>
                ))}
            </div>
            {data.mode === 'auto' ? (
                <div className="space-y-1 rounded-input border border-blue-200 bg-blue-50/70 p-3.5 text-xs text-blue-900">
                    <div className="font-semibold">Kata Sandi Sementara Dibuat Otomatis oleh Sistem</div>
                    <p className="text-mas-green-dark/90">{request
                        ? 'Admin tidak perlu mengetik kata sandi manual. Sistem akan membuat kata sandi kuat 12 karakter (huruf besar, huruf kecil, dan angka) dan menampilkannya satu kali setelah disetujui.'
                        : 'Sistem akan membuat kata sandi kuat 12 karakter dan menampilkannya satu kali setelah disimpan.'}</p>
                </div>
            ) : (
                <>
                    <RequiredFieldsLegend />
                    <PasswordFields
                        suffix=" Baru"
                        directReset={!request}
                        errors={passwordValidation.errors}
                        password={data.password}
                        passwordConfirmation={data.password_confirmation}
                        announcement={passwordValidation.announcement}
                        onPasswordChange={(value) => {
                            if (transportError) {
                                setTransportError(null);
                            }
                            passwordValidation.onPasswordChange(value, (next) =>
                                setData('password', next),
                            );
                        }}
                        onPasswordConfirmationChange={(value) => {
                            if (transportError) {
                                setTransportError(null);
                            }
                            passwordValidation.onPasswordConfirmationChange(
                                value,
                                (next) => setData('password_confirmation', next),
                            );
                        }}
                        onPasswordBlur={passwordValidation.onPasswordBlur}
                        onPasswordConfirmationBlur={
                            passwordValidation.onPasswordConfirmationBlur
                        }
                    />
                </>
            )}
            {request && (
                <FormField htmlFor="approve_notes" label="Catatan Admin (Opsional)">
                    <TextareaInput
                        name="notes"
                        id="approve_notes"
                        rows={2}
                        value={data.notes}
                        aria-invalid={Boolean(errors.notes)}
                        aria-describedby={errors.notes ? 'approve_notes-error' : undefined}
                        className="[&[aria-invalid=true]]:border-danger-text [&[aria-invalid=true]]:focus:border-danger-text [&[aria-invalid=true]]:focus:ring-danger-text/20"
                        onChange={(event) => {
                            setData('notes', event.target.value);
                            if (transportError) {
                                setTransportError(null);
                            }
                            if (errors.notes) {
                                clearErrors('notes');
                            }
                        }}
                        placeholder="Contoh: Kata sandi sementara telah dikirimkan via WA/Email"
                    />
                    {errors.notes && (
                        <p
                            id="approve_notes-error"
                            className="mt-1 text-small text-danger-text"
                        >
                            {errors.notes}
                        </p>
                    )}
                </FormField>
            )}
        </RequestDialog>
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
                    key={`approve-${dialog.item.id}`}
                    request
                    requestId={dialog.item.id}
                    draftKey={`password-reset:approve:${dialog.item.id}`}
                    name={`${dialog.item.name ?? '-'} (${dialog.item.email})`}
                    action={route('admin.password-resets.approve', dialog.item.id)}
                    onClose={close}
                />
            ) : <RejectDialog key={`reject-${dialog.item.id}`} item={dialog.item} onClose={close} />)}
        </RequestList>
    );
}
