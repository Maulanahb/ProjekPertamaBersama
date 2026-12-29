import { router, useForm, usePage } from '@inertiajs/react';
import {
    useEffect,
    useId,
    useMemo,
    useRef,
    useState,
    type FormEvent,
    type PointerEvent,
    type ReactNode,
    type RefObject,
} from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import {
    FORM_INPUT_CLASS,
    FormField,
    RequiredFieldsLegend,
    TextareaInput,
} from '@/Components/Forms/FormInputs';
import AccountTabs from '@/Components/Navigation/AccountTabs';
import AppLink from '@/Components/Navigation/AppLink';
import FilterBar from '@/Components/Tables/FilterBar';
import Pagination from '@/Components/Tables/Pagination';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import {
    clearFormDraftKeys,
    useFormDraft,
    useUnsavedChanges,
} from '@/lib/useFormDraft';
import type { AccountRequest, PasswordReset, RequestsIndexProps, RoleLabels } from '@/types/admin';
import {
    focusFirstInvalidField,
    PasswordFields,
    usePasswordValidation,
} from '../Users/UserForm';

export const ACCOUNT_REQUEST_ALREADY_PROCESSED_MESSAGE =
    'Pengajuan akun ini sudah pernah diproses sebelumnya.';

export const PASSWORD_RESET_ALREADY_PROCESSED_MESSAGE =
    'Permintaan pemulihan ini sudah diproses.';

export const REQUEST_NETWORK_ERROR_MESSAGE =
    'Koneksi ke server terputus. Catatan Anda tetap tersimpan — periksa jaringan lalu coba kirim lagi.';

export function getRequestHttpExceptionMessage(status?: number): string {
    return status === 419
        ? 'Sesi halaman berakhir. Catatan Anda tetap tersimpan — muat ulang halaman lalu coba lagi.'
        : 'Terjadi gangguan pada server saat memproses permintaan. Catatan Anda tetap tersimpan — silakan coba lagi.';
}

export function getRequestDraftKeys(
    kind: 'account-request' | 'password-reset',
    id: number,
): [string, string] {
    return [`${kind}:approve:${id}`, `${kind}:reject:${id}`];
}

const badgeVariants = {
    diajukan: 'warning', disetujui: 'success', ditolak: 'danger',
    diproses: 'info', selesai: 'success', gagal: 'danger',
} as const;

type RequestItem = AccountRequest | PasswordReset;

export function RequestList<T extends RequestItem>({ requests, filters, statuses, pendingCount, roles, banner, actions, children }:
    RequestsIndexProps<T> & { roles?: RoleLabels; banner?: ReactNode; actions: (item: T) => ReactNode; children: ReactNode }) {
    const { auth, errors } = usePage().props;
    const { search, status } = filters;
    const draftKind = roles ? 'account-request' : 'password-reset';
    const routeName = roles ? 'admin.account-requests.index' : 'admin.password-resets.index';

    useEffect(() => {
        const completedKeys = requests.data
            .filter((item) => !item.is_pending)
            .flatMap((item) => getRequestDraftKeys(draftKind, item.id));
        clearFormDraftKeys(completedKeys, auth.user?.id, auth.user?.role);
    }, [requests.data, draftKind, auth.user?.id, auth.user?.role]);

    const title = roles ? 'Permintaan Akun Staf Operasional' : 'Permintaan Pemulihan Kata Sandi';
    const columns = roles
        ? ['Pemohon & Kontak', 'Peran Diminta', 'Waktu Diajukan', 'Status', 'Keterangan / Diproses Oleh', 'Aksi']
        : ['Pengguna & Email', 'Waktu Diajukan', 'Status', 'Keterangan / Diproses Oleh', 'Aksi'];
    const padding = roles ? 'px-6' : 'px-4 xl:px-6';
    const tabs = Object.entries({ '': 'Semua', ...statuses }).map(([value, label]) => ({
        label,
        routeName,
        href: route(routeName, { search: search || undefined, status: value || undefined }),
        active: status === value,
        count: status === value ? requests.total : null,
    }));

    return (
        <ErpLayout title={title}>
            <PageHeader eyebrow="Kelola Akun" title={title}
                subtitle={roles
                    ? 'Daftar permohonan pembuatan akun dari calon staf operasional untuk ditinjau dan diaktifkan Admin.'
                    : 'Tinjau permintaan pengguna untuk mengatur ulang kata sandi.'}
                actions={pendingCount > 0 && <Badge variant="warning">{`${pendingCount} Menunggu ${roles ? 'Persetujuan' : 'Proses'}`}</Badge>} />
            <div className="space-y-6">
                <AccountTabs current={routeName} />
                <FlashAlert />
                {banner}
                {!roles && Object.keys(errors).length > 0 && (
                    <p className="font-semibold text-danger-text">Permintaan atur ulang kata sandi tidak dapat diproses:</p>
                )}
                <ErrorSummary errors={errors} />
                <div className="overflow-x-auto">
                    <FilterBar search={search} tabs={tabs}
                        placeholder={roles ? 'Cari nama, email, atau no. telepon...' : 'Cari email atau nama pengguna...'}
                        onSearchSubmit={(value) => router.get(route(routeName), { search: value.trim() || undefined, status: status || undefined })}>
                        {(search || status) && (
                            <AppLink href={route(routeName)} routeName={routeName} className="text-small font-medium text-primary hover:text-primary-dark">
                                Atur Ulang Filter
                            </AppLink>
                        )}
                    </FilterBar>
                </div>
                <Card padding={false} className="overflow-hidden">
                    <div className="overflow-x-auto" role="region" aria-label={title} tabIndex={0}>
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    {columns.map((column) => (
                                        <th key={column} scope="col" className={`${padding} py-3.5 text-label uppercase text-muted ${column === 'Aksi' ? 'text-right' : 'text-left'} ${!roles && column === 'Keterangan / Diproses Oleh' ? 'hidden xl:table-cell' : ''}`}>
                                            {column}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {requests.data.map((item) => (
                                    <tr key={item.id} className="transition hover:bg-primary/5">
                                        {'requested_role' in item ? (
                                            <>
                                                <td className="whitespace-nowrap px-6 py-4">
                                                    <div className="font-medium text-ink">{item.name}</div>
                                                    <div className="text-small text-muted">{item.email}</div>
                                                    {item.phone && <div className="mt-0.5 text-small text-muted">WA/Telp: {item.phone}</div>}
                                                </td>
                                                <td className="px-6 py-4 text-small">
                                                    <div className="font-medium text-ink">{roles?.[item.requested_role]}</div>
                                                    {item.notes && <div className="mt-1 max-w-xs text-muted">"{item.notes}"</div>}
                                                </td>
                                            </>
                                        ) : (
                                            <td className="px-4 py-4 xl:px-6">
                                                <div className="font-medium text-ink">{item.name ?? 'User Tidak Ditemukan'}</div>
                                                <div className="break-all text-small text-muted">{item.email}</div>
                                                <div className="mt-0.5 flex flex-wrap items-center gap-1.5 text-small text-muted">
                                                    <span>Role: {item.role_label ?? '-'}</span>
                                                    {item.google_connected ? (
                                                        <span className="inline-flex items-center rounded-full border border-border-subtle bg-mas-green-soft/60 px-2 py-0.5 text-[11px] font-semibold text-mas-green">Google Terhubung</span>
                                                    ) : (
                                                        <span className="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">Email &amp; Kata Sandi</span>
                                                    )}
                                                </div>
                                            </td>
                                        )}
                                        <td className={`${padding} whitespace-nowrap py-4 text-small text-ink`}>
                                            {item.created_at_formatted}
                                            <div className="text-small text-muted">{item.created_at_relative}</div>
                                        </td>
                                        <td className={`${padding} whitespace-nowrap py-4`}>
                                            <Badge variant={badgeVariants[item.status]}>{statuses[item.status]}</Badge>
                                        </td>
                                        <td className={`${padding} py-4 text-small text-muted ${roles ? '' : 'hidden xl:table-cell'}`}>
                                            {item.processor_name && <>
                                                <div className="font-medium text-ink">Oleh: {item.processor_name}</div>
                                                <div>{item.processed_at_formatted}</div>
                                            </>}
                                            {item.admin_notes ? <div className="mt-1 italic">"{item.admin_notes}"</div> : (!roles || !item.processor_name) && '-'}
                                        </td>
                                        <td className={`${padding} whitespace-nowrap py-4 text-right text-small font-medium`}>
                                            {item.is_pending ? actions(item) : <span className="italic text-muted">Sudah Diproses</span>}
                                        </td>
                                    </tr>
                                ))}
                                {!requests.data.length && (
                                    <tr>
                                        <td colSpan={columns.length} className="px-6 py-12 text-center text-muted">
                                            <Icon name={roles ? 'user-plus' : 'key'} className="mx-auto mb-3 h-10 w-10 text-muted/50" />
                                            <p className="font-medium text-ink">{roles ? 'Belum ada pengajuan akun staf operasional.' : 'Belum ada permohonan pemulihan kata sandi.'}</p>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <Pagination paginated={requests} />
                </Card>
                {children}
            </div>
        </ErpLayout>
    );
}

type AuthMode = 'google_only' | 'hybrid';

const authModes: Array<[AuthMode, string]> = [
    ['google_only', 'Khusus Google SSO'],
    ['hybrid', 'Password + Google'],
];

export function RequestDialog({
    title,
    confirm,
    danger,
    variant = 'request',
    noValidate,
    formRef,
    processing,
    errors,
    transportError,
    notice,
    onClose,
    onSubmit,
    children,
}: {
    title: string;
    confirm: string;
    danger?: boolean;
    variant?: 'request' | 'reset';
    noValidate?: boolean;
    formRef?: RefObject<HTMLFormElement | null>;
    processing: boolean;
    errors: Record<string, string>;
    transportError?: string | null;
    notice?: ReactNode;
    onClose: () => void;
    onSubmit: (event: FormEvent<HTMLFormElement>) => void;
    children: ReactNode;
}) {
    const dialogRef = useRef<HTMLDialogElement>(null);
    const transportErrorRef = useRef<HTMLDivElement>(null);
    const pressedOutsideRef = useRef(false);
    const titleId = useId();
    const request = variant === 'request';

    useEffect(() => {
        const dialog = dialogRef.current;
        if (!dialog) {
            return;
        }
        dialog.showModal();
        return () => {
            if (dialog.open) {
                dialog.close();
            }
        };
    }, []);

    useEffect(() => {
        if (transportError) {
            transportErrorRef.current?.focus();
        }
    }, [transportError]);

    const isOutsideDialog = (event: PointerEvent<HTMLDialogElement>) => {
        const rect = event.currentTarget.getBoundingClientRect();
        return (
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom
        );
    };

    return (
        <dialog
            ref={dialogRef}
            aria-labelledby={titleId}
            onCancel={(event) => {
                event.preventDefault();
                if (!processing) {
                    onClose();
                }
            }}
            onPointerDown={(event) => {
                pressedOutsideRef.current = isOutsideDialog(event);
            }}
            onPointerUp={(event) => {
                const shouldClose =
                    !processing &&
                    pressedOutsideRef.current &&
                    isOutsideDialog(event);
                pressedOutsideRef.current = false;
                if (shouldClose) {
                    onClose();
                }
            }}
            className={`m-auto w-[calc(100%-2rem)] max-h-[calc(100dvh-2rem)] overflow-y-auto overscroll-contain backdrop:overflow-hidden backdrop:overscroll-contain bg-white p-0 ${request
                ? 'max-w-md rounded-3xl shadow-card backdrop:bg-ink/40 backdrop:backdrop-blur-sm'
                : 'max-w-md rounded-2xl shadow-xl backdrop:bg-black/50'}`}
        >
            <div className={request ? 'p-7' : 'p-6'}>
                <h3
                    id={titleId}
                    className={request
                        ? `font-display text-h2 ${danger ? 'text-danger-text' : 'text-ink'}`
                        : 'text-lg font-semibold text-ink'}
                >
                    {title}
                </h3>
                {notice && <div className="mt-3">{notice}</div>}
                <form ref={formRef} onSubmit={onSubmit} noValidate={noValidate}>
                    <div className="space-y-4">
                        {children}
                        {transportError && (
                            <div
                                ref={transportErrorRef}
                                data-transport-error=""
                                tabIndex={-1}
                                role="alert"
                                aria-live="assertive"
                                className="rounded-input border border-danger-text bg-danger-bg p-3.5 text-small text-danger-text focus:outline-none focus:ring-2 focus:ring-danger-text/30"
                            >
                                {transportError}
                            </div>
                        )}
                        <ErrorSummary errors={errors} />
                        <div className="flex flex-wrap items-center justify-end gap-3 border-t border-line pt-4">
                            <Button variant="outline" disabled={processing} onClick={onClose}>
                                Batal
                            </Button>
                            <Button type="submit" variant={danger ? 'danger' : 'primary'} loading={processing}>
                                {confirm}
                            </Button>
                        </div>
                    </div>
                </form>
            </div>
        </dialog>
    );
}

export function RejectDialog({ item, onClose }: { item: RequestItem; onClose: () => void }) {
    const { auth } = usePage().props;
    const formRef = useRef<HTMLFormElement>(null);
    const [transportError, setTransportError] = useState<string | null>(null);
    const account = 'requested_role' in item;
    const draftKind = account ? 'account-request' : 'password-reset';
    const { data, setData, patch, processing, errors, reset, clearErrors } = useForm<{ notes: string }>({
        notes: '',
    });

    const { clearDraft, notice } = useFormDraft<{ notes: string }>({
        key: `${draftKind}:reject:${item.id}`,
        data,
        dirty: data.notes !== '',
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            if (typeof saved.notes === 'string') {
                setData('notes', saved.notes);
            }
        },
        onDiscard: () => {
            reset();
            clearErrors();
            setTransportError(null);
        },
    });

    const clearItemDrafts = () => {
        clearDraft();
        clearFormDraftKeys(
            getRequestDraftKeys(draftKind, item.id),
            auth.user?.id,
            auth.user?.role,
        );
        reset();
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (processing) {
            return;
        }
        setTransportError(null);
        if (typeof navigator !== 'undefined' && navigator.onLine === false) {
            setTransportError(REQUEST_NETWORK_ERROR_MESSAGE);
            formRef.current
                ?.querySelector<HTMLElement>('[data-transport-error]')
                ?.focus();
            return;
        }
        patch(route(account ? 'admin.account-requests.reject' : 'admin.password-resets.reject', item.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = (page.props as { flash?: { error?: string } }).flash;
                const alreadyProcessed =
                    account &&
                    flash?.error?.trim() === ACCOUNT_REQUEST_ALREADY_PROCESSED_MESSAGE;
                if (!flash?.error || alreadyProcessed) {
                    clearItemDrafts();
                }
                onClose();
            },
            onError: (serverErrors) => {
                if (
                    !account &&
                    serverErrors.status?.trim() ===
                        PASSWORD_RESET_ALREADY_PROCESSED_MESSAGE
                ) {
                    clearItemDrafts();
                    onClose();
                    return;
                }
                focusFirstInvalidField(formRef.current, ['notes'], serverErrors);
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
            variant="request"
            danger
            title={account ? 'Tolak Pengajuan Akun' : 'Tolak Permintaan Pemulihan'}
            confirm={account ? 'Tolak Pengajuan' : 'Tolak Permintaan'}
            formRef={formRef}
            processing={processing}
            errors={errors}
            transportError={transportError}
            notice={notice}
            onClose={onClose}
            onSubmit={handleSubmit}
        >
            <p className="mb-5 mt-1 text-small text-muted">
                Apakah Anda yakin ingin menolak permohonan {account ? 'akun ' : ''}dari <strong className="text-ink">{item.name ?? '-'}</strong> ({item.email})?
            </p>
            <FormField htmlFor="reject_notes" label="Alasan Penolakan (Opsional)">
                <TextareaInput
                    name="notes"
                    id="reject_notes"
                    rows={2}
                    value={data.notes}
                    aria-invalid={Boolean(errors.notes)}
                    aria-describedby={errors.notes ? 'reject_notes-error' : undefined}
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
                    placeholder={account ? 'Contoh: Belum terdaftar sebagai staf operasional aktif' : 'Contoh: Email tidak valid atau permintaan dibatalkan'}
                />
                {errors.notes && (
                    <p
                        id="reject_notes-error"
                        className="mt-1 text-small text-danger-text"
                    >
                        {errors.notes}
                    </p>
                )}
            </FormField>
        </RequestDialog>
    );
}

interface ApproveDraftData {
    role: string;
    auth_mode: AuthMode;
    notes: string;
}

function ApproveDialog({ item, roles, onClose }: { item: AccountRequest; roles: RoleLabels; onClose: () => void }) {
    const { auth } = usePage().props;
    const formRef = useRef<HTMLFormElement>(null);
    const [roleError, setRoleError] = useState<string | undefined>(undefined);
    const [transportError, setTransportError] = useState<string | null>(null);
    const initialMode: AuthMode = item.email.toLowerCase().endsWith('@gmail.com') ? 'google_only' : 'hybrid';
    const { data, setData, transform, put, processing, errors, reset, clearErrors } = useForm<
        ApproveDraftData & { password: string; password_confirmation: string }
    >({
        role: item.requested_role,
        auth_mode: initialMode,
        password: '',
        password_confirmation: '',
        notes: '',
    });

    const passwordValidation = usePasswordValidation({
        password: data.password,
        passwordConfirmation: data.password_confirmation,
        suffix: ' Awal',
        serverErrors: errors,
        clearServerError: (field) => clearErrors(field),
    });

    const draftData = useMemo<ApproveDraftData>(
        () => ({
            role: data.role,
            auth_mode: data.auth_mode,
            notes: data.notes,
        }),
        [data.role, data.auth_mode, data.notes],
    );
    const isSafeDirty =
        data.role !== item.requested_role ||
        data.auth_mode !== initialMode ||
        data.notes !== '';
    const hasPasswordInput =
        data.auth_mode === 'hybrid' &&
        (data.password !== '' || data.password_confirmation !== '');

    const { clearDraft, notice } = useFormDraft<ApproveDraftData>({
        key: `account-request:approve:${item.id}`,
        data: draftData,
        dirty: isSafeDirty,
        restore: (saved) => {
            if (!saved || typeof saved !== 'object') {
                return;
            }
            setData((current) => ({
                ...current,
                role:
                    typeof saved.role === 'string' && saved.role in roles
                        ? saved.role
                        : current.role,
                auth_mode:
                    saved.auth_mode === 'google_only' || saved.auth_mode === 'hybrid'
                        ? saved.auth_mode
                        : current.auth_mode,
                notes: typeof saved.notes === 'string' ? saved.notes : current.notes,
            }));
        },
        onDiscard: () => {
            reset();
            clearErrors();
            setRoleError(undefined);
            setTransportError(null);
            passwordValidation.resetPasswordErrors();
        },
    });

    useUnsavedChanges(hasPasswordInput && !isSafeDirty);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (processing) {
            return;
        }
        setTransportError(null);
        const fieldErrors: Record<string, string | undefined> = {};
        if (!data.role) {
            fieldErrors.role = 'Peran (role) akun wajib dipilih.';
            setRoleError(fieldErrors.role);
        }
        if (data.auth_mode === 'hybrid') {
            Object.assign(fieldErrors, passwordValidation.validate());
        }
        if (Object.keys(fieldErrors).length > 0) {
            focusFirstInvalidField(
                formRef.current,
                ['role', 'password', 'password_confirmation'],
                fieldErrors,
            );
            return;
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
                role: values.role,
                auth_mode: values.auth_mode,
                notes: values.notes,
            };
            if (values.auth_mode === 'hybrid') {
                payload.password = values.password;
                payload.password_confirmation = values.password_confirmation;
            }
            return payload;
        });
        put(route('admin.account-requests.approve', item.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = (page.props as { flash?: { error?: string } }).flash;
                const alreadyProcessed =
                    flash?.error?.trim() === ACCOUNT_REQUEST_ALREADY_PROCESSED_MESSAGE;
                if (!flash?.error || alreadyProcessed) {
                    clearDraft();
                    clearFormDraftKeys(
                        getRequestDraftKeys('account-request', item.id),
                        auth.user?.id,
                        auth.user?.role,
                    );
                    passwordValidation.resetPasswordErrors();
                    reset();
                }
                onClose();
            },
            onError: (serverErrors) => {
                focusFirstInvalidField(
                    formRef.current,
                    ['role', 'password', 'password_confirmation', 'notes'],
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

    const resolvedRoleError = roleError ?? errors.role;

    return (
        <RequestDialog
            variant="request"
            title="Setujui & Buat Akun Staf"
            confirm="Setujui & Aktifkan Akun"
            noValidate
            formRef={formRef}
            processing={processing}
            errors={errors}
            transportError={transportError}
            notice={notice}
            onClose={onClose}
            onSubmit={handleSubmit}
        >
            <p className="mb-5 mt-1 text-small text-muted">
                Akun baru akan dibuat untuk <strong className="text-ink">{item.name}</strong> ({item.email}).
            </p>
            <RequiredFieldsLegend />
            <FormField htmlFor="approve_role" label="Peran (Role) Akun" required>
                <select
                    name="role"
                    id="approve_role"
                    required
                    aria-required="true"
                    value={data.role}
                    aria-invalid={Boolean(resolvedRoleError)}
                    aria-describedby={
                        resolvedRoleError ? 'approve_role-error' : undefined
                    }
                    onChange={(event) => {
                        setData('role', event.target.value);
                        setRoleError(undefined);
                        if (transportError) {
                            setTransportError(null);
                        }
                        if (errors.role) {
                            clearErrors('role');
                        }
                    }}
                    className={`${FORM_INPUT_CLASS} [&[aria-invalid=true]]:border-danger-text [&[aria-invalid=true]]:focus:border-danger-text [&[aria-invalid=true]]:focus:ring-danger-text/20`}
                >
                    {Object.entries(roles).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
                {resolvedRoleError && (
                    <p
                        id="approve_role-error"
                        className="mt-1 text-small text-danger-text"
                    >
                        {resolvedRoleError}
                    </p>
                )}
            </FormField>
            <fieldset>
                <legend className="block text-label uppercase text-muted">Metode Akses Akun</legend>
                <div className="mt-1.5 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    {authModes.map(([value, label]) => (
                        <label key={value} className={`flex cursor-pointer items-center gap-2 rounded-input border px-3 py-2 text-small transition ${data.auth_mode === value
                            ? 'border-primary bg-primary/5 font-semibold text-ink' : 'border-outline bg-white text-muted'}`}>
                            <input
                                type="radio"
                                name="auth_mode"
                                value={value}
                                checked={data.auth_mode === value}
                                onChange={() => {
                                    setData('auth_mode', value);
                                    if (transportError) {
                                        setTransportError(null);
                                    }
                                    if (value === 'google_only') {
                                        passwordValidation.resetPasswordErrors();
                                        clearErrors('password', 'password_confirmation');
                                    }
                                }}
                                className="text-primary focus:ring-primary"
                            />
                            {label}
                        </label>
                    ))}
                </div>
            </fieldset>
            {data.auth_mode === 'google_only' ? (
                <div className="rounded-input border border-blue-200 bg-blue-50 p-3 text-small text-blue-900">
                    Kata sandi manual tidak diperlukan. Setelah disetujui, staf cukup mengklik <strong>Masuk dengan Google</strong> memakai email <strong>{item.email}</strong>.
                </div>
            ) : (
                <PasswordFields
                    suffix=" Awal"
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
            )}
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
                    placeholder="Contoh: Akun diaktifkan dan kredensial dikirim via WhatsApp"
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
        </RequestDialog>
    );
}

export default function Index(props: RequestsIndexProps<AccountRequest> & { roles: RoleLabels }) {
    const [dialog, setDialog] = useState<{ item: AccountRequest; approve: boolean } | null>(null);
    const close = () => setDialog(null);

    return (
        <RequestList {...props} actions={(item) => (
            <div className="flex items-center justify-end gap-3">
                <button type="button" onClick={() => setDialog({ item, approve: true })} className="text-primary transition hover:text-primary-dark">Setujui &amp; Buat Akun</button>
                <button type="button" onClick={() => setDialog({ item, approve: false })} className="text-danger-text transition hover:underline">Tolak</button>
            </div>
        )}>
            {dialog && (dialog.approve
                ? <ApproveDialog key={`approve-${dialog.item.id}`} item={dialog.item} roles={props.roles} onClose={close} />
                : <RejectDialog key={`reject-${dialog.item.id}`} item={dialog.item} onClose={close} />)}
        </RequestList>
    );
}
