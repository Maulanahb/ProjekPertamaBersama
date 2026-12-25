import { router, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { FORM_INPUT_CLASS, FormField, TextareaInput } from '@/Components/Forms/FormInputs';
import AppLink from '@/Components/Navigation/AppLink';
import FilterBar from '@/Components/Tables/FilterBar';
import Pagination from '@/Components/Tables/Pagination';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import type { AccountRequest, PasswordReset, RequestsIndexProps, RoleLabels } from '@/types/admin';
import { ActionDialog, PasswordFields } from '../Users/UserForm';

const badgeVariants = {
    diajukan: 'warning', disetujui: 'success', ditolak: 'danger',
    diproses: 'info', selesai: 'success', gagal: 'danger',
} as const;

type RequestItem = AccountRequest | PasswordReset;

export function RequestList<T extends RequestItem>({ requests, filters, statuses, pendingCount, roles, banner, actions, children }:
    RequestsIndexProps<T> & { roles?: RoleLabels; banner?: ReactNode; actions: (item: T) => ReactNode; children: ReactNode }) {
    const { errors } = usePage().props;
    const { search, status } = filters;
    const routeName = roles ? 'admin.account-requests.index' : 'admin.password-resets.index';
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
            <PageHeader eyebrow="Pengguna" title={title}
                subtitle={roles
                    ? 'Daftar permohonan pembuatan akun dari calon staf operasional untuk ditinjau dan diaktifkan Admin.'
                    : 'Tinjau permintaan pengguna untuk mengatur ulang kata sandi.'}
                actions={<>
                    {pendingCount > 0 && <Badge variant="warning">{`${pendingCount} Menunggu ${roles ? 'Persetujuan' : 'Proses'}`}</Badge>}
                    <Button variant="outline" href={route('admin.users.index')} routeName="admin.users.index">&larr; Kelola Pengguna</Button>
                </>} />
            <div className="space-y-6">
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
                                                        <span className="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700">Google Terhubung</span>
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

export function RejectDialog({ item, onClose }: { item: RequestItem; onClose: () => void }) {
    const account = 'requested_role' in item;
    return (
        <ActionDialog variant="request" danger title={account ? 'Tolak Pengajuan Akun' : 'Tolak Permintaan Pemulihan'}
            action={route(account ? 'admin.account-requests.reject' : 'admin.password-resets.reject', item.id)}
            method="patch" confirm={account ? 'Tolak Pengajuan' : 'Tolak Permintaan'} onClose={onClose}>
            <p className="mb-5 mt-1 text-small text-muted">
                Apakah Anda yakin ingin menolak permohonan {account ? 'akun ' : ''}dari <strong className="text-ink">{item.name ?? '-'}</strong> ({item.email})?
            </p>
            <FormField htmlFor="reject_notes" label={account ? 'Alasan Penolakan (Opsional)' : 'Alasan Penolakan'}>
                <TextareaInput name="notes" id="reject_notes" rows={2}
                    placeholder={account ? 'Contoh: Belum terdaftar sebagai staf operasional aktif' : 'Contoh: Email tidak valid atau permintaan dibatalkan'} />
            </FormField>
        </ActionDialog>
    );
}

function ApproveDialog({ item, roles, onClose }: { item: AccountRequest; roles: RoleLabels; onClose: () => void }) {
    const initialMode = item.email.toLowerCase().endsWith('@gmail.com') ? 'google_only' : 'hybrid';
    const [mode, setMode] = useState(initialMode);

    return (
        <ActionDialog variant="request" title="Setujui & Buat Akun Staf" action={route('admin.account-requests.approve', item.id)}
            method="put" confirm="Setujui & Aktifkan Akun" dirty={mode !== initialMode} onClose={onClose}>
            <p className="mb-5 mt-1 text-small text-muted">
                Akun baru akan dibuat untuk <strong className="text-ink">{item.name}</strong> ({item.email}).
            </p>
            <FormField htmlFor="approve_role" label="Peran (Role) Akun">
                <select name="role" id="approve_role" required defaultValue={item.requested_role} className={FORM_INPUT_CLASS}>
                    {Object.entries(roles).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
            </FormField>
            <fieldset>
                <legend className="block text-label uppercase text-muted">Metode Akses Akun</legend>
                <div className="mt-1.5 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    {Object.entries({ google_only: 'Khusus Google SSO', hybrid: 'Password + Google' }).map(([value, label]) => (
                        <label key={value} className={`flex cursor-pointer items-center gap-2 rounded-input border px-3 py-2 text-small transition ${mode === value
                            ? 'border-primary bg-primary/5 font-semibold text-ink' : 'border-line bg-white text-muted'}`}>
                            <input type="radio" name="auth_mode" value={value} checked={mode === value}
                                onChange={() => setMode(value)} className="text-primary focus:ring-primary" />
                            {label}
                        </label>
                    ))}
                </div>
            </fieldset>
            {mode === 'google_only' ? (
                <div className="rounded-input border border-blue-200 bg-blue-50 p-3 text-small text-blue-900">
                    Kata sandi manual tidak diperlukan. Setelah disetujui, staf cukup mengklik <strong>Masuk dengan Google</strong> memakai email <strong>{item.email}</strong>.
                </div>
            ) : <PasswordFields suffix=" Awal" />}
            <FormField htmlFor="approve_notes" label="Catatan Admin (Opsional)">
                <TextareaInput name="notes" id="approve_notes" rows={2} placeholder="Contoh: Akun diaktifkan dan kredensial dikirim via WhatsApp" />
            </FormField>
        </ActionDialog>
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
                ? <ApproveDialog item={dialog.item} roles={props.roles} onClose={close} />
                : <RejectDialog item={dialog.item} onClose={close} />)}
        </RequestList>
    );
}
