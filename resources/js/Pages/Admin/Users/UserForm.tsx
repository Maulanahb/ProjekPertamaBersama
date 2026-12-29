import { Form, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { FORM_INPUT_CLASS, FormField, TextareaInput, TextInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import type { ManagedUser, UserFormProps } from '@/types/admin';

interface DialogProps {
    title: string;
    action: string;
    method: 'put' | 'patch' | 'delete';
    confirm: string;
    danger?: boolean;
    variant?: 'account' | 'request' | 'reset';
    noValidate?: boolean;
    onClose: () => void;
    children: ReactNode;
}

export function ActionDialog({ title, action, method, confirm, danger, variant = 'account', noValidate, onClose, children }: DialogProps) {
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
                <Form action={action} method={method} noValidate={noValidate} onSuccess={onClose} disableWhileProcessing>
                    {({ errors, processing }) => (
                        <div className="space-y-4">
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

export function PasswordFields({ suffix = '', errors = {}, directReset = false }: {
    suffix?: string; errors?: Record<string, string>; directReset?: boolean;
}) {
    return (
        <>
            <FormField htmlFor="password" label={`Kata Sandi${suffix}`} error={errors.password}>
                <TextInput type="password" name="password" id="password" required minLength={10} autoComplete="new-password"
                    placeholder="Min. 10 karakter (huruf besar, kecil & angka)" />
                <p className={suffix ? 'mt-1 text-xs text-muted' : 'mt-1 text-small text-muted'}>
                    {directReset
                        ? 'Minimal 10 karakter, mengandung huruf besar, huruf kecil, dan angka, serta tidak memuat alamat email.'
                        : 'Minimal 10 karakter, terdiri dari huruf besar, huruf kecil, dan angka, serta tidak mengandung alamat email.'}
                </p>
            </FormField>
            <FormField htmlFor="password_confirmation" label={`Konfirmasi Kata Sandi${suffix}`} error={errors.password_confirmation}>
                <TextInput type="password" name="password_confirmation" id="password_confirmation" required minLength={10}
                    autoComplete="new-password" placeholder={directReset ? 'Ulangi kata sandi baru' : 'Ulangi kata sandi'} />
            </FormField>
        </>
    );
}

const accessModes = [
    ['hybrid', 'Email & Kata Sandi + Google SSO (Hybrid)', 'Admin menetapkan kata sandi awal. Jika email adalah akun Google, staf juga bisa masuk lewat Google.'],
    ['google_only', 'Khusus Google SSO (Tanpa Kata Sandi Manual)', 'Cukup daftarkan alamat email Google staf. Tautan Google otomatis terkunci saat masuk pertama kali.'],
];

export default function UserForm({ roles, statuses, customers = [], user, children }: UserFormProps & { user?: ManagedUser; children?: ReactNode }) {
    const { auth } = usePage().props;
    const [mode, setMode] = useState('hybrid');
    const [selectedRole, setSelectedRole] = useState<string>(user?.role ?? '');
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
                    className="inline-flex items-center gap-2 rounded-input border border-line bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5">
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke Daftar
                </AppLink>
            </div>
            <div className="space-y-6">
                {user && <FlashAlert />}
                <Card className="w-full sm:p-8">
                    <Form action={user ? route('admin.users.update', user.id) : route('admin.users.store')}
                        method={user ? 'put' : 'post'} noValidate={!user} className="space-y-6">
                        {({ processing, errors }) => (
                            <>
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
                                                <label key={value} className={`flex cursor-pointer items-start gap-3 rounded-input border bg-white p-3.5 transition ${mode === value
                                                    ? 'border-primary ring-1 ring-primary' : 'border-line hover:border-primary/40'}`}>
                                                    <input type="radio" name="auth_mode" value={value} checked={mode === value}
                                                        onChange={() => setMode(value)} className="mt-1 text-primary focus:ring-primary" />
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
                                    <FormField htmlFor="name" label="Nama Lengkap" error={errors.name}>
                                        <TextInput id="name" name="name" defaultValue={user?.name} required autoFocus
                                            placeholder={user ? undefined : 'Contoh: Budi Santoso'} />
                                    </FormField>
                                    <FormField htmlFor="email" label={user ? 'Alamat Email' : 'Alamat Email (atau Email Google)'} error={errors.email}>
                                        <TextInput id="email" name="email" type="email" defaultValue={user?.email} required
                                            placeholder={user ? undefined : 'staf.gudang@ptmas.test'} />
                                        <p className="mt-1 text-small text-muted">{user
                                            ? 'Jika alamat email diubah pada akun yang sudah tertaut ke Google, tautan Google SSO lama akan dilepas otomatis demi keamanan.'
                                            : 'Gunakan alamat Gmail/Google Workspace aktif staf agar langsung dapat masuk memakai tombol Masuk dengan Google.'}</p>
                                    </FormField>
                                    <FormField htmlFor="role" label="Peran (Role)" error={errors.role}>
                                        <select
                                            id="role"
                                            name="role"
                                            required
                                            value={selectedRole}
                                            onChange={(e) => setSelectedRole(e.target.value)}
                                            className={FORM_INPUT_CLASS}
                                        >
                                            {!user && <option value="">-- Pilih Peran Pengguna --</option>}
                                            {Object.entries(roles).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                        </select>
                                        {!user && <p className="mt-1 text-small text-muted">Peran menentukan hak akses dashboard dan menu operasional PT MAS.</p>}
                                    </FormField>
                                    {selectedRole === 'customer' && (
                                        <FormField htmlFor="customer_id" label="Rumah Sakit / Klien (Portal RS)" required error={errors.customer_id}>
                                            <select
                                                id="customer_id"
                                                name="customer_id"
                                                required
                                                defaultValue={user?.customer_id ?? ''}
                                                className={FORM_INPUT_CLASS}
                                            >
                                                <option value="">-- Pilih Rumah Sakit --</option>
                                                {customers.map((c) => (
                                                    <option key={c.id} value={c.id}>
                                                        {c.name}{c.city ? ` (${c.city})` : ''}
                                                    </option>
                                                ))}
                                            </select>
                                            <p className="mt-1 text-small text-muted">Akun portal ini hanya dapat mengakses data pesanan, kontrak harga, nota, dan invoice milik RS yang dipilih.</p>
                                        </FormField>
                                    )}
                                    <FormField htmlFor="status" label={user ? 'Status Akun' : 'Status Awal Akun'} error={errors.status}>
                                        <select id="status" name="status" required={!!user} defaultValue={user?.status ?? 'aktif'} className={FORM_INPUT_CLASS}>
                                            {Object.entries(statuses).map(([value, label]) => (
                                                <option key={value} value={value} disabled={!!user && user.id === auth.user?.id && value === 'tidak_aktif'}>{label}</option>
                                            ))}
                                        </select>
                                        {user && <p className="mt-1 text-small text-muted">Jika status disetel ke Tidak Aktif, pengguna tidak akan dapat login ke sistem.</p>}
                                    </FormField>
                                    {!user && (mode === 'hybrid' ? <PasswordFields errors={errors} /> : (
                                        <div className="rounded-input border border-blue-200 bg-blue-50 p-4 text-small text-blue-900 md:col-span-2">
                                            <p className="font-semibold">Mode Khusus Google SSO Aktif</p>
                                            <p className="mt-1 text-blue-800">Anda tidak perlu membuat kata sandi manual. Sistem akan mengisi kata sandi acak internal, dan staf cukup mengklik <strong>Masuk dengan Google</strong> menggunakan email di atas. Jika suatu saat layanan Google terkendala, Admin tetap dapat menyetel kata sandi darurat melalui menu <strong>Atur Ulang Kata Sandi</strong>.</p>
                                        </div>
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
                                <select
                                    id="role"
                                    name="role"
                                    required
                                    aria-required="true"
                                    value={data.role}
                                    onChange={(e) => setData('role', e.target.value)}
                                    className={FORM_INPUT_CLASS}
                                >
                                    {!user && <option value="">-- Pilih Peran Pengguna --</option>}
                                    {Object.entries(roles).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                </select>
                                {!user && <p className="mt-1 text-small text-muted">Peran menentukan hak akses dashboard dan menu operasional PT MAS.</p>}
                            </FormField>
                            {data.role === 'customer' && (
                                <FormField htmlFor="customer_id" label="Rumah Sakit / Klien (Portal RS)" required error={errors.customer_id}>
                                    <select
                                        id="customer_id"
                                        name="customer_id"
                                        required
                                        aria-required="true"
                                        value={data.customer_id}
                                        onChange={(e) => setData('customer_id', e.target.value)}
                                        className={FORM_INPUT_CLASS}
                                    >
                                        <option value="">-- Pilih Rumah Sakit --</option>
                                        {customers.map((c) => (
                                            <option key={c.id} value={String(c.id)}>
                                                {c.name}{c.city ? ` (${c.city})` : ''}
                                            </option>
                                        ))}
                                    </select>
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
                                <div className="rounded-input border border-border-subtle bg-mas-green-soft/60 p-4 text-small text-mas-green-dark md:col-span-2">
                                    <p className="font-semibold">Mode Khusus Google SSO Aktif</p>
                                    <p className="mt-1 text-mas-green-dark">Anda tidak perlu membuat kata sandi manual. Sistem akan mengisi kata sandi acak internal, dan staf cukup mengklik <strong>Masuk dengan Google</strong> menggunakan email di atas. Jika suatu saat layanan Google terkendala, Admin tetap dapat menyetel kata sandi darurat melalui menu <strong>Atur Ulang Kata Sandi</strong>.</p>
                                </div>
                            </>
                        )}
                    </Form>
                </Card>
                {children}
            </div>
        </ErpLayout>
    );
}
