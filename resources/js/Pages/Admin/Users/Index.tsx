import { Form, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import { FormField, TextInput } from '@/Components/Forms/FormInputs';
import AccountCustomerTabs from '@/Components/Navigation/AccountCustomerTabs';
import AppLink from '@/Components/Navigation/AppLink';
import Pagination from '@/Components/Tables/Pagination';
import RowActionButton from '@/Components/Tables/RowActionButton';
import SortableHeader from '@/Components/Tables/SortableHeader';
import type { SortDirection } from '@/Components/Tables/SortableHeader';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate } from '@/lib/units';
import type { ManagedUser, UsersIndexProps } from '@/types/admin';
import { GeneratedPassword, ResetDialog } from '../PasswordResets/Index';
import { ActionDialog, ArchiveDialog, GoogleBadge } from './UserForm';

const tabs = [
    ['aktif', 'Aktif'],
    ['tidak_aktif', 'Nonaktif'],
    ['archived', 'Terarsip'],
    ['all', 'Semua'],
] as const;

function RestoreDialog({ user, role, onClose }: { user: ManagedUser; role: string; onClose: () => void }) {
    const [archiveDate, archiveTime] = user.archived_at_formatted?.split(' ') ?? [];

    return (
        <ActionDialog title="Pulihkan Akun Terarsip?" action={route('admin.users.restore', user.id)} method="patch"
            confirm="Ya, Pulihkan sebagai Nonaktif" onClose={onClose}>
            <div className="mt-3 space-y-1.5 rounded-input border border-amber-200 bg-amber-50 p-3.5 text-small text-amber-950">
                <p className="font-semibold">Peringatan Pemulihan Akun Arsip:</p>
                <ul className="list-inside list-disc space-y-1 text-xs">
                    <li>Akun ini berstatus <strong>Terarsip</strong> ({formatCompactDate(archiveDate)}{archiveTime && ` ${archiveTime}`}).</li>
                    <li>Email saat ini: <strong className="font-mono">{user.email}</strong></li>
                    <li>Peran yang akan dipulihkan: <strong>{role}</strong></li>
                    <li>Setelah dipulihkan, akun akan berstatus <strong>Nonaktif</strong> terlebih dahulu. Pastikan Anda memeriksa <strong>email, tautan Google SSO, dan 2FA</strong> sebelum mengaktifkan akun secara terpisah.</li>
                </ul>
            </div>
            {user.has_invalid_email && (
                <FormField htmlFor="restore_email" label="Alamat Email Baru (Wajib untuk Email .invalid)" required>
                    <TextInput type="email" name="email" id="restore_email" required placeholder="nama.staf@contoh.id" />
                    <p className="mt-1 text-xs text-muted">Email baru harus valid, unik (termasuk terhadap akun terarsip), dan tidak boleh berakhiran .invalid.</p>
                </FormField>
            )}
        </ActionDialog>
    );
}

function UserStatus({ user }: { user: ManagedUser }) {
    if (user.is_archived) {
        return (
            <>
                <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-small font-medium text-amber-800">
                    <span className="h-1.5 w-1.5 rounded-full bg-amber-500" /> Terarsip
                </span>
                {user.archived_at_formatted && <div className="mt-1 text-[11px] text-muted">Diarsipkan: {formatCompactDate(user.archived_at_formatted.split(' ')[0])}</div>}
            </>
        );
    }
    return user.status === 'aktif' ? (
        <span className="inline-flex items-center gap-1.5 rounded-full bg-primary/10 px-2.5 py-1 text-small font-medium text-primary">
            <span className="h-1.5 w-1.5 rounded-full bg-primary" /> Aktif
        </span>
    ) : (
        <span className="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 text-small font-medium text-gray-600">
            <span className="h-1.5 w-1.5 rounded-full bg-gray-400" /> Nonaktif
        </span>
    );
}

export default function Index(props: UsersIndexProps) {
    const { users, filters, activeTab, tabCounts, roles } = props;
    const { auth, errors } = usePage().props;
    const [dialog, setDialog] = useState<{ action: 'toggle' | 'archive' | 'restore' | 'reset'; user: ManagedUser } | null>(null);
    const toggle = useForm({});
    const close = () => setDialog(null);
    const roleLabel = (user: ManagedUser) => user.role ? roles[user.role] : 'Tanpa Role';
    const indexUrl = route('admin.users.index');
    const title = 'Kelola Data Pengguna & Hak Akses';
    const sort = filters.sort ?? 'created_at';
    const dir: SortDirection = filters.dir === 'asc' ? 'asc' : 'desc';
    const isCustomSort = sort !== 'created_at' || dir !== 'desc';

    const handleSort = (column: string, nextDir: SortDirection) => {
        router.get(
            indexUrl,
            {
                search: filters.search || undefined,
                role: filters.role || undefined,
                status: activeTab,
                sort: column,
                dir: nextDir,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const resetFilter = (filters.search || filters.role || activeTab !== 'aktif' || isCustomSort) && (
        <AppLink href={indexUrl} routeName="admin.users.index" className="inline-flex min-h-8 items-center text-small font-medium text-primary hover:text-primary-dark">
            Atur Ulang Filter
        </AppLink>
    );

    function actions(user: ManagedUser) {
        if (user.is_archived) {
            return (
                <RowActionButton
                    className="min-h-8 min-w-8"
                    icon="rotate-ccw"
                    label={`Pulihkan ${user.name}`}
                    tone="warning"
                    onClick={() => setDialog({ action: 'restore', user })}
                />
            );
        }
        const active = user.status === 'aktif';
        return (
            <>
                <RowActionButton
                    className="min-h-8 min-w-8"
                    icon="pencil"
                    label={`Edit ${user.name}`}
                    tone="primary"
                    href={route('admin.users.edit', user.id)}
                    routeName="admin.users.edit"
                />
                {user.google_sso.code === 'connected' ? (
                    <span className="cursor-not-allowed rounded-lg border border-line bg-slate-50 px-2 py-1 text-xs text-muted" title="Akun ini terhubung dengan Google SSO; gunakan Masuk dengan Google atau putuskan tautan Google pada halaman Edit.">Google SSO</span>
                ) : (
                    <RowActionButton
                        className="min-h-8 min-w-8"
                        icon="key"
                        label={`Atur Ulang Sandi ${user.name}`}
                        tone="primary"
                        onClick={() => setDialog({ action: 'reset', user })}
                    />
                )}
                {user.id === auth.user?.id ? <span className="text-xs text-muted">(Akun Anda)</span> : (
                    <span className="ml-1 inline-flex items-center gap-1.5 border-l border-line pl-2">
                        <RowActionButton
                            className="min-h-8 min-w-8"
                            icon={active ? 'power-off' : 'power'}
                            label={active ? `Nonaktifkan ${user.name}` : `Aktifkan ${user.name}`}
                            tone={active ? 'danger' : 'success'}
                            onClick={() => setDialog({ action: 'toggle', user })}
                        />
                        {!active && (
                            <RowActionButton
                                className="min-h-8 min-w-8"
                                icon="archive"
                                label={`Arsipkan ${user.name}`}
                                tone="danger"
                                onClick={() => setDialog({ action: 'archive', user })}
                            />
                        )}
                    </span>
                )}
            </>
        );
    }

    return (
        <ErpLayout title={title}>
            <AccountCustomerTabs active="users" />
            <PageHeader eyebrow="Akun & Rumah Sakit" title={title} subtitle="Kelola akun dan peran pengguna sistem."
                actions={auth.permissions['admin.users.manage'] && (
                    <Button href={route('admin.users.create')} routeName="admin.users.create">
                        <Icon name="plus" className="h-4 w-4" /> Tambah Pengguna Baru
                    </Button>
                )} />
            <div className="space-y-6">
                <FlashAlert />
                <GeneratedPassword {...props} />
                <ErrorSummary errors={errors} />
                <Card>
                    <Form method="get" action={indexUrl} key={JSON.stringify(filters)}
                        className="grid grid-cols-1 items-end gap-4 md:grid-cols-2 xl:grid-cols-[1fr_14rem_auto]">
                        <input type="hidden" name="status" value={activeTab} />
                        {isCustomSort && (
                            <>
                                <input type="hidden" name="sort" value={sort} />
                                <input type="hidden" name="dir" value={dir} />
                            </>
                        )}
                        <FormField htmlFor="search" label="Cari Nama / Email">
                            <TextInput id="search" name="search" defaultValue={filters.search} placeholder="Ketik nama atau email..." />
                        </FormField>
                        <FormField htmlFor="role" label="Peran">
                            <Combobox
                                id="role"
                                name="role"
                                value={filters.role ?? ''}
                                clearable
                                options={Object.entries(roles).map(([value, label]) => ({
                                    value,
                                    label,
                                    keywords: `${value} ${label}`,
                                }))}
                                onValueChange={(nextRole) => {
                                    router.get(
                                        indexUrl,
                                        {
                                            search: filters.search || undefined,
                                            role: nextRole || undefined,
                                            status: activeTab,
                                            sort: isCustomSort ? sort : undefined,
                                            dir: isCustomSort ? dir : undefined,
                                        },
                                        { preserveState: true, preserveScroll: true, replace: true },
                                    );
                                }}
                                placeholder="Cari peran..."
                                emptyText="Peran tidak ditemukan."
                                className="py-2 text-sm"
                            />
                        </FormField>
                        <div className="min-w-0">
                            <span className="mb-1.5 block text-label uppercase text-muted">Status</span>
                            <nav className="flex items-center gap-1 overflow-x-auto rounded-full bg-primary/5 p-1" aria-label="Filter status akun">
                                {tabs.map(([value, label]) => (
                                    <AppLink key={value} routeName="admin.users.index"
                                        href={route('admin.users.index', {
                                            search: filters.search || undefined,
                                            role: filters.role || undefined,
                                            status: value,
                                            sort: isCustomSort ? sort : undefined,
                                            dir: isCustomSort ? dir : undefined,
                                        })}
                                        aria-current={activeTab === value ? 'page' : undefined}
                                        className={`whitespace-nowrap rounded-full px-4 py-1.5 text-center text-small font-semibold transition ${activeTab === value
                                            ? 'bg-primary text-white shadow-sm' : 'text-ink hover:text-primary'}`}>
                                        {`${label} (${tabCounts[value]})`}
                                    </AppLink>
                                ))}
                            </nav>
                        </div>
                        {resetFilter && <div className="xl:col-span-3">{resetFilter}</div>}
                        <button type="submit" className="sr-only">Cari</button>
                    </Form>
                </Card>
                <Card padding={false} className="overflow-hidden">
                    <div tabIndex={0} role="region" aria-label="Daftar data pengguna dan hak akses" className="table-region">
                        <table className="min-w-full text-body">
                            <thead className="bg-primary/5">
                                <tr>
                                    <SortableHeader
                                        label="Pengguna"
                                        column="name"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-4 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Peran"
                                        column="role"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-4 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Status"
                                        column="status"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-4 py-3.5"
                                    />
                                    <SortableHeader
                                        label="Ditambahkan"
                                        column="created_at"
                                        currentSort={sort}
                                        currentDir={dir}
                                        onSort={handleSort}
                                        className="px-4 py-3.5"
                                    />
                                    <th scope="col" className="px-4 py-3.5 text-right text-label uppercase text-muted">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line bg-white">
                                {users.data.map((user) => (
                                    <tr key={user.id} className={`transition ${user.is_archived ? 'bg-slate-50/70 hover:bg-slate-100/70' : 'hover:bg-primary/5'}`}>
                                        <td className="px-4 py-3.5">
                                            <div className="max-w-[14rem] truncate font-medium text-ink" title={user.name}>{user.name}</div>
                                            <div className="max-w-[14rem] truncate text-small text-muted" title={user.email}>{user.email}</div>
                                            <div className="mt-1 flex flex-wrap items-center gap-1.5">
                                                <GoogleBadge status={user.google_sso} compact />
                                                {user.has_invalid_email && (
                                                    <span className="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800">Email arsip (.invalid)</span>
                                                )}
                                            </div>
                                        </td>
                                        <td className="whitespace-nowrap px-4 py-3.5 text-ink">
                                            <div>{roleLabel(user)}</div>
                                            {user.is_archived && <div className="text-[11px] text-muted">Peran tidak aktif selama terarsip</div>}
                                        </td>
                                        <td className="whitespace-nowrap px-4 py-3.5"><UserStatus user={user} /></td>
                                        <td className="whitespace-nowrap px-4 py-3.5 text-small tabular-nums text-muted" title={user.created_at_formatted ?? undefined}>{formatCompactDate(user.created_at_formatted)}</td>
                                        <td className="whitespace-nowrap px-4 py-3.5 text-right text-small font-medium">
                                            <div className="flex items-center justify-end gap-1.5">{auth.permissions['admin.users.manage'] && actions(user)}</div>
                                        </td>
                                    </tr>
                                ))}
                                {!users.data.length && (
                                    <tr>
                                        <td colSpan={5} className="px-6 py-12 text-center text-muted">
                                            <p className="font-medium text-ink">Tidak ada data pengguna yang sesuai dengan kriteria pencarian.</p>
                                            {resetFilter}
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                    <Pagination paginated={users} />
                </Card>
            </div>
            {dialog?.action === 'toggle' && (
                <ConfirmDialog open loading={toggle.processing} tone={dialog.user.status === 'aktif' ? 'danger' : 'primary'}
                    eyebrow="Ubah status akun" title={dialog.user.status === 'aktif' ? 'Nonaktifkan akun ini?' : 'Aktifkan akun ini?'}
                    subjectLabel="Pengguna" subject={dialog.user.name} message="Apakah Anda yakin ingin mengubah status akun ini?"
                    confirmLabel={dialog.user.status === 'aktif' ? 'Ya, Nonaktifkan Akun' : 'Ya, Aktifkan Akun'}
                    onCancel={close} onConfirm={() => toggle.patch(route('admin.users.toggle-status', dialog.user.id), { onFinish: close })} />
            )}
            {dialog?.action === 'archive' && <ArchiveDialog user={dialog.user} role={roleLabel(dialog.user)} onClose={close} />}
            {dialog?.action === 'restore' && <RestoreDialog user={dialog.user} role={roleLabel(dialog.user)} onClose={close} />}
            {dialog?.action === 'reset' && <ResetDialog name={dialog.user.name} action={route('admin.users.reset-password', dialog.user.id)} onClose={close} />}
        </ErpLayout>
    );
}
