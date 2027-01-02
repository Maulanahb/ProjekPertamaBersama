import { Form, useForm, usePage } from '@inertiajs/react';
import {
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
    type FormEvent,
    type ReactNode,
} from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import { FORM_INPUT_CLASS, FormField, RequiredFieldsLegend, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import { useFormDraft, useUnsavedChanges } from '@/lib/useFormDraft';
import type { ManagedUser, UserFormProps } from '@/types/admin';

function UnsavedChangesGuard({ dirty }: { dirty: boolean }) {
    useUnsavedChanges(dirty);
    return null;
}

interface DialogProps {
    title: string;
    action: string;
    method: 'put' | 'patch' | 'delete';
    confirm: string;
    danger?: boolean;
    variant?: 'account' | 'request' | 'reset';
    noValidate?: boolean;
    dirty?: boolean;
    onClose: () => void;
    children: ReactNode;
}

export function ActionDialog({ title, action, method, confirm, danger, variant = 'account', noValidate, dirty = false, onClose, children }: DialogProps) {
    const dialog = useRef<HTMLDialogElement>(null);
    const request = variant === 'request';
    useEffect(() => {
        dialog.current?.showModal();
    }, []);

    return (
        <dialog ref={dialog} aria-labelledby="action-title" onCancel={onClose}
            onClick={(event) => { if (event.target === event.currentTarget) onClose(); }}
            className={`m-auto w-[calc(100%-2rem)] max-h-[calc(100dvh-2rem)] overflow-y-auto overscroll-contain backdrop:overflow-hidden backdrop:overscroll-contain bg-white p-0 ${request
                ? 'max-w-md rounded-3xl shadow-card backdrop:bg-ink/40 backdrop:backdrop-blur-sm'
                : 'rounded-2xl shadow-xl backdrop:bg-black/50 ' + (variant === 'reset' ? 'max-w-md' : 'max-w-lg')}`}>
            <div className={request ? 'p-7' : 'p-6'}>
                <h3 id="action-title" className={request
                    ? `font-display text-h2 ${danger ? 'text-danger-text' : 'text-ink'}`
                    : 'text-lg font-semibold text-ink'}>{title}</h3>
                <Form action={action} method={method} noValidate={noValidate} resetOnSuccess onSuccess={onClose} disableWhileProcessing>
                    {({ errors, processing, isDirty }) => (
                        <div className="space-y-4">
                            <UnsavedChangesGuard dirty={Boolean(dirty || isDirty)} />
                            {children}
                            <ErrorSummary errors={errors} />
                            <div className="flex flex-wrap items-center justify-end gap-3 border-t border-line pt-4">
                                <Button variant="outline" onClick={onClose}>Batal</Button>
                                <Button type="submit" variant={danger ? 'danger' : 'primary'} loading={processing}>{confirm}</Button>
                            </div>
                        </div>
                    )}
                </Form>
            </div>
        </dialog>
    );
}

export function GoogleBadge({ status, compact }: { status: ManagedUser['google_sso']; compact?: boolean }) {
    const colors = {
        connected: 'border-border-subtle bg-mas-green-soft/60 text-mas-green',
        ready: 'border-emerald-200 bg-emerald-50 text-emerald-700',
        unlinked: 'border-line bg-slate-50 text-muted',
    };
    return (
        <span className={`inline-flex items-center rounded-full border py-0.5 ${colors[status.code]} ${compact
            ? 'px-2 text-[11px] font-medium' : 'px-2.5 text-xs font-semibold'}`}>
            {status.label}
        </span>
    );
}

export function ArchiveDialog({ user, role, editing, onClose }: {
    user: ManagedUser; role: string; editing?: boolean; onClose: () => void;
}) {
    return (
        <ActionDialog title="Arsipkan Akun Staf?" action={route('admin.users.archive', user.id)} method="delete"
            confirm="Ya, Arsipkan Akun" danger onClose={onClose}>
            <div className="mt-3 space-y-1.5 rounded-input border border-danger-text/20 bg-danger-bg p-3.5 text-small text-danger-text">
                <p className="font-semibold">Periksa detail akun yang akan diarsipkan:</p>
                <ul className="list-inside list-disc space-y-1 text-xs">
                    <li>Nama: <strong>{user.name}</strong></li>
                    <li>Email: <strong className="font-mono">{user.email}</strong></li>
                    <li>Peran: <strong>{role}</strong></li>
                    {editing ? (
                        <li>Akun tidak dapat login, seluruh sesi/token dicabut, riwayat tetap disimpan, dan hanya dapat dipulihkan dari tab <strong>Terarsip</strong>.</li>
                    ) : (
                        <>
                            <li>Akun yang diarsipkan <strong>tidak dapat login</strong> (kata sandi maupun Google SSO) dan seluruh sesi/token aktif akan dicabut.</li>
                            <li><strong>Riwayat transaksi &amp; audit tetap disimpan</strong> (pengarsipan aman). Akun hanya dapat dipulihkan melalui tab <strong>Terarsip</strong>.</li>
                        </>
                    )}
                </ul>
            </div>
            <FormField htmlFor="archive_reason" label="Alasan Pengarsipan (Opsional)">
                <TextareaInput name="archive_reason" id="archive_reason" rows={2} maxLength={500}
                    placeholder={editing ? 'Contoh: Staf sudah tidak bertugas...' : 'Contoh: Staf sudah tidak bertugas / akun uji sudah selesai digunakan...'} />
            </FormField>
        </ActionDialog>
    );
}

export type PasswordFieldErrors = {
    password?: string;
    password_confirmation?: string;
};

const INVALID_INPUT_CLASS =
    '[&[aria-invalid=true]]:border-danger-text [&[aria-invalid=true]]:focus:border-danger-text [&[aria-invalid=true]]:focus:ring-danger-text/20';

export function validatePasswordValue(
    password: string,
    suffix = '',
): string | undefined {
    const label = `Kata sandi${suffix.toLowerCase()}`;
    if (password === '') {
        return `${label} wajib diisi.`;
    }
    if (password.length < 10) {
        return `${label} minimal harus terdiri dari 10 karakter.`;
    }
    if (!/[a-z]/.test(password) || !/[A-Z]/.test(password)) {
        return `${label} harus mengandung huruf besar dan huruf kecil.`;
    }
    if (!/[0-9]/.test(password)) {
        return `${label} harus mengandung setidaknya satu angka.`;
    }
    return undefined;
}

export function validatePasswordConfirmationValue(
    password: string,
    passwordConfirmation: string,
    suffix = '',
): string | undefined {
    const label = `Konfirmasi kata sandi${suffix.toLowerCase()}`;
    if (passwordConfirmation === '') {
        return `${label} wajib diisi.`;
    }
    if (passwordConfirmation !== password) {
        return `${label} tidak cocok.`;
    }
    return undefined;
}

export function validatePasswordFields(
    password: string,
    passwordConfirmation: string,
    suffix = '',
): PasswordFieldErrors {
    const next: PasswordFieldErrors = {};
    const passwordError = validatePasswordValue(password, suffix);
    const confirmationError = validatePasswordConfirmationValue(
        password,
        passwordConfirmation,
        suffix,
    );
    if (passwordError) {
        next.password = passwordError;
    }
    if (confirmationError) {
        next.password_confirmation = confirmationError;
    }
    return next;
}

export function focusFirstInvalidField(
    form: HTMLFormElement | null,
    fieldOrder: readonly string[],
    errorMap: Record<string, string | undefined>,
): void {
    const firstKey = fieldOrder.find((key) => Boolean(errorMap[key]));
    if (!firstKey || !form) {
        return;
    }
    const control = form.elements.namedItem(firstKey);
    if (control instanceof HTMLElement) {
        control.focus();
    }
}

export function usePasswordValidation({
    password,
    passwordConfirmation,
    suffix = '',
    serverErrors,
    clearServerError,
}: {
    password: string;
    passwordConfirmation: string;
    suffix?: string;
    serverErrors: Record<string, string | undefined>;
    clearServerError: (field: 'password' | 'password_confirmation') => void;
}) {
    const [clientErrors, setClientErrors] = useState<PasswordFieldErrors>({});
    const [announcement, setAnnouncement] = useState('');
    const editedRef = useRef({ password: false, password_confirmation: false });
    const announceTimerRef = useRef<number | null>(null);

    const clearAnnouncement = useCallback(() => {
        if (announceTimerRef.current !== null) {
            window.clearTimeout(announceTimerRef.current);
            announceTimerRef.current = null;
        }
        setAnnouncement('');
    }, []);

    useEffect(() => clearAnnouncement, [clearAnnouncement]);

    const scheduleAnnouncement = useCallback(
        (fieldLabel: string, message: string) => {
            clearAnnouncement();
            announceTimerRef.current = window.setTimeout(() => {
                setAnnouncement(`${fieldLabel}: ${message}`);
            }, 500);
        },
        [clearAnnouncement],
    );

    const onPasswordChange = useCallback(
        (next: string, update: (value: string) => void) => {
            editedRef.current.password = true;
            update(next);
            setClientErrors((prev) =>
                prev.password ? { ...prev, password: undefined } : prev,
            );
            if (serverErrors.password) {
                clearServerError('password');
            }
            clearAnnouncement();
        },
        [serverErrors.password, clearServerError, clearAnnouncement],
    );

    const onPasswordConfirmationChange = useCallback(
        (next: string, update: (value: string) => void) => {
            editedRef.current.password_confirmation = true;
            update(next);
            setClientErrors((prev) =>
                prev.password_confirmation
                    ? { ...prev, password_confirmation: undefined }
                    : prev,
            );
            if (serverErrors.password_confirmation) {
                clearServerError('password_confirmation');
            }
            clearAnnouncement();
        },
        [serverErrors.password_confirmation, clearServerError, clearAnnouncement],
    );

    const onPasswordBlur = useCallback(
        (currentValue: string) => {
            if (!editedRef.current.password) {
                return;
            }
            const message = validatePasswordValue(currentValue, suffix);
            setClientErrors((prev) => ({ ...prev, password: message }));
            if (message) {
                scheduleAnnouncement(`Kata Sandi${suffix}`, message);
            } else {
                clearAnnouncement();
            }
        },
        [suffix, scheduleAnnouncement, clearAnnouncement],
    );

    const onPasswordConfirmationBlur = useCallback(
        (currentValue: string) => {
            if (!editedRef.current.password_confirmation) {
                return;
            }
            const message = validatePasswordConfirmationValue(
                password,
                currentValue,
                suffix,
            );
            setClientErrors((prev) => ({
                ...prev,
                password_confirmation: message,
            }));
            if (message) {
                scheduleAnnouncement(`Konfirmasi Kata Sandi${suffix}`, message);
            } else {
                clearAnnouncement();
            }
        },
        [password, suffix, scheduleAnnouncement, clearAnnouncement],
    );

    const validate = useCallback((): PasswordFieldErrors => {
        clearAnnouncement();
        editedRef.current = { password: true, password_confirmation: true };
        const next = validatePasswordFields(
            password,
            passwordConfirmation,
            suffix,
        );
        setClientErrors(next);
        return next;
    }, [password, passwordConfirmation, suffix, clearAnnouncement]);

    const resetPasswordErrors = useCallback(() => {
        clearAnnouncement();
        editedRef.current = { password: false, password_confirmation: false };
        setClientErrors({});
    }, [clearAnnouncement]);

    const errors = useMemo<PasswordFieldErrors>(
        () => ({
            password: clientErrors.password ?? serverErrors.password,
            password_confirmation:
                clientErrors.password_confirmation ??
                serverErrors.password_confirmation,
        }),
        [
            clientErrors.password,
            clientErrors.password_confirmation,
            serverErrors.password,
            serverErrors.password_confirmation,
        ],
    );

    return {
        errors,
        announcement,
        onPasswordChange,
        onPasswordConfirmationChange,
        onPasswordBlur,
        onPasswordConfirmationBlur,
        validate,
        resetPasswordErrors,
    };
}

export function PasswordFields({
    suffix = '',
    errors = {},
    directReset = false,
    password,
    passwordConfirmation,
    announcement = '',
    onPasswordChange,
    onPasswordConfirmationChange,
    onPasswordBlur,
    onPasswordConfirmationBlur,
}: {
    suffix?: string;
    errors?: Record<string, string | undefined>;
    directReset?: boolean;
    password?: string;
    passwordConfirmation?: string;
    announcement?: string;
    onPasswordChange?: (value: string) => void;
    onPasswordConfirmationChange?: (value: string) => void;
    onPasswordBlur?: (value: string) => void;
    onPasswordConfirmationBlur?: (value: string) => void;
}) {
    const controlled = password !== undefined;
    const passwordError = errors.password;
    const confirmationError = errors.password_confirmation;
    const passwordHintId = 'password-hint';
    const passwordErrorId = 'password-error';
    const confirmationErrorId = 'password_confirmation-error';

    return (
        <>
            <FormField htmlFor="password" label={`Kata Sandi${suffix}`} required>
                <div className="sr-only" aria-live="polite">
                    {announcement}
                </div>
                <p
                    id={passwordHintId}
                    className={suffix ? 'mb-1.5 text-xs text-muted' : 'mb-1.5 text-small text-muted'}
                >
                    {directReset
                        ? 'Minimal 10 karakter, mengandung huruf besar, huruf kecil, dan angka, serta tidak memuat alamat email.'
                        : 'Minimal 10 karakter, terdiri dari huruf besar, huruf kecil, dan angka, serta tidak mengandung alamat email.'}
                </p>
                <TextInput
                    type="password"
                    name="password"
                    id="password"
                    required
                    minLength={10}
                    autoComplete="new-password"
                    aria-invalid={Boolean(passwordError)}
                    aria-describedby={
                        passwordError
                            ? `${passwordHintId} ${passwordErrorId}`
                            : passwordHintId
                    }
                    className={INVALID_INPUT_CLASS}
                    {...(controlled
                        ? {
                              value: password,
                              onChange: (event) =>
                                  onPasswordChange?.(event.target.value),
                          }
                        : {})}
                    onBlur={(event) => onPasswordBlur?.(event.currentTarget.value)}
                    placeholder="Min. 10 karakter (huruf besar, kecil & angka)"
                />
                {passwordError && (
                    <p
                        id={passwordErrorId}
                        className="mt-1 text-small text-danger-text"
                    >
                        {passwordError}
                    </p>
                )}
            </FormField>
            <FormField
                htmlFor="password_confirmation"
                label={`Konfirmasi Kata Sandi${suffix}`}
                required
            >
                <TextInput
                    type="password"
                    name="password_confirmation"
                    id="password_confirmation"
                    required
                    minLength={10}
                    aria-invalid={Boolean(confirmationError)}
                    aria-describedby={
                        confirmationError ? confirmationErrorId : undefined
                    }
                    className={INVALID_INPUT_CLASS}
                    {...(controlled
                        ? {
                              value: passwordConfirmation ?? '',
                              onChange: (event) =>
                                  onPasswordConfirmationChange?.(
                                      event.target.value,
                                  ),
                          }
                        : {})}
                    onBlur={(event) =>
                        onPasswordConfirmationBlur?.(event.currentTarget.value)
                    }
                    autoComplete="new-password"
                    placeholder={
                        directReset ? 'Ulangi kata sandi baru' : 'Ulangi kata sandi'
                    }
                />
                {confirmationError && (
                    <p
                        id={confirmationErrorId}
                        className="mt-1 text-small text-danger-text"
                    >
                        {confirmationError}
                    </p>
                )}
            </FormField>
        </>
    );
}

const accessModes = [
    ['hybrid', 'Email & Kata Sandi + Google SSO (Hybrid)', 'Admin menetapkan kata sandi awal. Jika email adalah akun Google, staf juga bisa masuk lewat Google.'],
    ['google_only', 'Khusus Google SSO (Tanpa Kata Sandi Manual)', 'Cukup daftarkan alamat email Google staf. Tautan Google otomatis terkunci saat masuk pertama kali.'],
] as const;

interface UserDraftData {
    auth_mode: 'hybrid' | 'google_only';
    name: string;
    email: string;
    role: string;
    customer_id: string;
    status: string;
}

interface UserFormData extends UserDraftData {
    password: string;
    password_confirmation: string;
}

export default function UserForm({ roles, statuses, customers = [], user, children }: UserFormProps & { user?: ManagedUser; children?: ReactNode }) {
    const { auth } = usePage().props;
    const formRef = useRef<HTMLFormElement>(null);
    const initialDraft: UserDraftData = {
        auth_mode: 'hybrid',
        name: user?.name ?? '',
        email: user?.email ?? '',
        role: user?.role ?? '',
        customer_id: user?.customer_id != null ? String(user.customer_id) : '',
        status: user?.status ?? 'aktif',
    };
    const { data, setData, post, put, transform, processing, errors, reset, clearErrors } =
        useForm<UserFormData>({
            ...initialDraft,
            password: '',
            password_confirmation: '',
        });

    const passwordValidation = usePasswordValidation({
        password: data.password,
        passwordConfirmation: data.password_confirmation,
        serverErrors: errors,
        clearServerError: (field) => clearErrors(field),
    });

    const draftData = useMemo<UserDraftData>(
        () => ({
            auth_mode: data.auth_mode,
            name: data.name,
            email: data.email,
            role: data.role,
            customer_id: data.customer_id,
            status: data.status,
        }),
        [data.auth_mode, data.name, data.email, data.role, data.customer_id, data.status],
    );

    const isNonSecretDirty =
        draftData.name !== initialDraft.name ||
        draftData.email !== initialDraft.email ||
        draftData.role !== initialDraft.role ||
        draftData.customer_id !== initialDraft.customer_id ||
        draftData.status !== initialDraft.status ||
        (!user && draftData.auth_mode !== initialDraft.auth_mode);

    const hasPasswordInput =
        !user &&
        data.auth_mode === 'hybrid' &&
        (data.password !== '' || data.password_confirmation !== '');

    const { clearDraft, notice } = useFormDraft<UserDraftData>({
        key: user ? `admin-user:edit:${user.id}` : 'admin-user:create',
        data: draftData,
        dirty: isNonSecretDirty,
        restore: (saved) => {
            setData((current) => ({
                ...current,
                auth_mode:
                    !user && (saved.auth_mode === 'hybrid' || saved.auth_mode === 'google_only')
                        ? saved.auth_mode
                        : initialDraft.auth_mode,
                name: typeof saved.name === 'string' ? saved.name : initialDraft.name,
                email: typeof saved.email === 'string' ? saved.email : initialDraft.email,
                role: typeof saved.role === 'string' ? saved.role : initialDraft.role,
                customer_id:
                    typeof saved.customer_id === 'string'
                        ? saved.customer_id
                        : initialDraft.customer_id,
                status: typeof saved.status === 'string' ? saved.status : initialDraft.status,
            }));
        },
    });

    useUnsavedChanges(hasPasswordInput);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!user && data.auth_mode === 'hybrid') {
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
        transform((values) => {
            const payload: Record<string, string> = {
                name: values.name,
                email: values.email,
                role: values.role,
                status: values.status,
            };
            if (values.role === 'customer') {
                payload.customer_id = values.customer_id;
            }
            if (!user) {
                payload.auth_mode = values.auth_mode;
                if (values.auth_mode === 'hybrid') {
                    payload.password = values.password;
                    payload.password_confirmation = values.password_confirmation;
                }
            }
            return payload;
        });

        const fieldOrder = [
            'name',
            'email',
            'role',
            'customer_id',
            'status',
            'password',
            'password_confirmation',
        ];

        if (user) {
            put(route('admin.users.update', user.id), {
                preserveScroll: true,
                onSuccess: () => clearDraft(),
                onError: (serverErrors) =>
                    focusFirstInvalidField(
                        formRef.current,
                        fieldOrder,
                        serverErrors,
                    ),
            });
            return;
        }

        post(route('admin.users.store'), {
            preserveScroll: true,
            onSuccess: () => {
                clearDraft();
                passwordValidation.resetPasswordErrors();
                reset('password', 'password_confirmation');
            },
            onError: (serverErrors) =>
                focusFirstInvalidField(
                    formRef.current,
                    fieldOrder,
                    serverErrors,
                ),
        });
    };

    const title = user ? `Edit Pengguna: ${user.name}` : 'Tambah Pengguna Baru';

    return (
        <ErpLayout title={title}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav className="flex items-center gap-2 text-small font-medium" aria-label="Navigasi lokasi">
                        <AppLink href={route('admin.users.index')} routeName="admin.users.index" className="text-muted transition hover:text-primary">
                            Daftar Pengguna
                        </AppLink>
                        <Icon name="chevron-right" className="h-3.5 w-3.5 text-muted" />
                        <span className="text-primary">{user ? 'Edit' : 'Tambah'} Pengguna</span>
                    </nav>
                    <h1 className="mt-2 text-2xl font-semibold text-ink">{user ? title : 'Pendaftaran Akun Pengguna Baru'}</h1>
                    <p className="mt-1 text-small text-muted">{user
                        ? 'Kelola data akun, perbarui peran, atau atur status akun.'
                        : 'Registrasi akun internal oleh Admin.'}</p>
                </div>
                <AppLink href={route('admin.users.index')} routeName="admin.users.index"
                    className="inline-flex items-center gap-2 rounded-input border border-outline bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5">
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke Daftar
                </AppLink>
            </div>
            <div className="space-y-6">
                {notice}
                <Card className="w-full sm:p-8">
                    <form ref={formRef} onSubmit={handleSubmit} noValidate={!user} className="space-y-6">
                        <RequiredFieldsLegend />
                        {Object.keys(errors).length > 0 && (
                            <div className="space-y-2">
                                <p className="font-semibold text-danger-text">Terdapat kesalahan pada formulir:</p>
                                <ErrorSummary errors={errors} />
                            </div>
                        )}
                        {!user && (
                            <fieldset className="rounded-input border border-line bg-primary/5 p-4">
                                <legend className="sr-only">Metode Akses Masuk</legend>
                                <span className="block text-label uppercase text-muted">Metode Akses Masuk</span>
                                <p className="mt-1 text-small text-muted">Pilih apakah staf masuk dengan kata sandi manual atau langsung menggunakan akun Google (SSO).</p>
                                <div className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-2">
                                    {accessModes.map(([value, label, description]) => (
                                        <label key={value} className={`flex cursor-pointer items-start gap-3 rounded-input border bg-white p-3.5 transition ${data.auth_mode === value
                                            ? 'border-primary ring-1 ring-primary' : 'border-line hover:border-primary/40'}`}>
                                            <input type="radio" name="auth_mode" value={value} checked={data.auth_mode === value}
                                                onChange={() => {
                                                    setData('auth_mode', value);
                                                    if (value === 'google_only') {
                                                        passwordValidation.resetPasswordErrors();
                                                        clearErrors('password', 'password_confirmation');
                                                    }
                                                }} className="mt-1 text-primary focus:ring-primary" />
                                            <span>
                                                <span className="block font-semibold text-ink">{label}</span>
                                                <span className="mt-0.5 block text-small text-muted">{description}</span>
                                            </span>
                                        </label>
                                    ))}
                                </div>
                                {errors.auth_mode && <p className="mt-2 text-small text-danger-text">{errors.auth_mode}</p>}
                            </fieldset>
                        )}
                        <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                            <FormField htmlFor="name" label="Nama Lengkap" required error={errors.name}>
                                <TextInput id="name" name="name" value={data.name}
                                    onChange={(event) => setData('name', event.target.value)} required autoFocus
                                    placeholder={user ? undefined : 'Contoh: Budi Santoso'} />
                            </FormField>
                            <FormField htmlFor="email" label={user ? 'Alamat Email' : 'Alamat Email (atau Email Google)'} required error={errors.email}>
                                <TextInput id="email" name="email" type="email" value={data.email}
                                    onChange={(event) => setData('email', event.target.value)} required
                                    placeholder={user ? undefined : 'staf.gudang@ptmas.test'} />
                                <p className="mt-1 text-small text-muted">{user
                                    ? 'Jika alamat email diubah pada akun yang sudah tertaut ke Google, tautan Google SSO lama akan dilepas otomatis demi keamanan.'
                                    : 'Gunakan alamat Gmail/Google Workspace aktif staf agar langsung dapat masuk memakai tombol Masuk dengan Google.'}</p>
                            </FormField>
                            <FormField htmlFor="role" label="Peran (Role)" required error={errors.role}>
                                <Combobox
                                    id="role"
                                    name="role"
                                    required
                                    clearable={!user}
                                    value={data.role}
                                    options={Object.entries(roles).map(([value, label]) => ({
                                        value,
                                        label,
                                        keywords: `${value} ${label}`,
                                    }))}
                                    onValueChange={(nextRole) => setData('role', nextRole)}
                                    placeholder="Cari & pilih peran pengguna..."
                                    emptyText="Peran tidak ditemukan."
                                    className="py-2 text-body"
                                />
                                {!user && <p className="mt-1 text-small text-muted">Peran menentukan hak akses dashboard dan menu operasional PT MAS.</p>}
                            </FormField>
                            {data.role === 'customer' && (
                                <FormField htmlFor="customer_id" label="Rumah Sakit / Klien (Portal RS)" required error={errors.customer_id}>
                                    <Combobox
                                        id="customer_id"
                                        name="customer_id"
                                        required
                                        clearable
                                        value={data.customer_id}
                                        options={customers.map((c) => ({
                                            value: String(c.id),
                                            label: `${c.name}${c.city ? ` (${c.city})` : ''}`,
                                            keywords: `${c.name} ${c.city ?? ''}`,
                                        }))}
                                        onValueChange={(nextId) => setData('customer_id', nextId)}
                                        placeholder="Cari & pilih rumah sakit..."
                                        emptyText="Rumah sakit tidak ditemukan."
                                        className="py-2 text-body"
                                    />
                                    <p className="mt-1 text-small text-muted">Akun portal ini hanya dapat mengakses data pesanan, kontrak harga, nota, dan invoice milik RS yang dipilih.</p>
                                </FormField>
                            )}
                            <FormField htmlFor="status" label={user ? 'Status Akun' : 'Status Awal Akun'} required={!!user} error={errors.status}>
                                <select id="status" name="status" required={!!user} aria-required={!!user || undefined} value={data.status}
                                    onChange={(e) => setData('status', e.target.value)} className={FORM_INPUT_CLASS}>
                                    {Object.entries(statuses).map(([value, label]) => (
                                        <option key={value} value={value} disabled={!!user && user.id === auth.user?.id && value === 'tidak_aktif'}>{label}</option>
                                    ))}
                                </select>
                                {user && <p className="mt-1 text-small text-muted">Jika status disetel ke Tidak Aktif, pengguna tidak akan dapat login ke sistem.</p>}
                            </FormField>
                            {!user && (data.auth_mode === 'hybrid' ? (
                                <PasswordFields
                                    errors={passwordValidation.errors}
                                    password={data.password}
                                    passwordConfirmation={data.password_confirmation}
                                    announcement={passwordValidation.announcement}
                                    onPasswordChange={(value) =>
                                        passwordValidation.onPasswordChange(value, (next) =>
                                            setData('password', next),
                                        )
                                    }
                                    onPasswordConfirmationChange={(value) =>
                                        passwordValidation.onPasswordConfirmationChange(
                                            value,
                                            (next) =>
                                                setData('password_confirmation', next),
                                        )
                                    }
                                    onPasswordBlur={passwordValidation.onPasswordBlur}
                                    onPasswordConfirmationBlur={
                                        passwordValidation.onPasswordConfirmationBlur
                                    }
                                />
                            ) : (
                                <div className="rounded-input border border-blue-200 bg-blue-50 p-4 text-small text-blue-900 md:col-span-2">
                                    <p className="font-semibold">Mode Khusus Google SSO Aktif</p>
                                    <p className="mt-1 text-blue-800">Anda tidak perlu membuat kata sandi manual. Sistem akan mengisi kata sandi acak internal, dan staf cukup mengklik <strong>Masuk dengan Google</strong> menggunakan email di atas. Jika suatu saat layanan Google terkendala, Admin tetap dapat menyetel kata sandi darurat melalui menu <strong>Atur Ulang Kata Sandi</strong>.</p>
                                </div>
                            ))}
                        </div>
                        <div className="flex items-center justify-end gap-3 border-t border-line pt-6">
                            <Button variant="outline" href={route('admin.users.index')} routeName="admin.users.index">Batal</Button>
                            <Button type="submit" loading={processing}>{user ? 'Simpan Perubahan' : 'Daftarkan Akun'}</Button>
                        </div>
                    </form>
                </Card>
                {children}
            </div>
        </ErpLayout>
    );
}
