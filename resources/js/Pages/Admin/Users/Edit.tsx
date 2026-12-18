import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import type { ManagedUser, UserFormProps } from '@/types/admin';
import UserForm, { ArchiveDialog, GoogleBadge } from './UserForm';

export default function Edit({ user, roles, statuses, customers }: UserFormProps & { user: ManagedUser }) {
    const { auth } = usePage().props;
    const [archiveOpen, setArchiveOpen] = useState(false);
    const unlink = useForm({});
    const active = user.status === 'aktif';

    function unlinkGoogle() {
        if (window.confirm(`Putuskan tautan Google SSO untuk ${user.name}? Staf dapat menautkan ulang saat login berikutnya.`)) {
            unlink.patch(route('admin.users.unlink-google', user.id));
        }
    }

    return (
        <UserForm roles={roles} statuses={statuses} customers={customers} user={user}>
            <Card>
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h2 className="text-base font-semibold text-ink">Integrasi Google SSO</h2>
                            <GoogleBadge status={user.google_sso} />
                        </div>
                        <p className="mt-1 text-small text-muted">{user.google_sso.description}</p>
                    </div>
                    {user.google_sso.code === 'connected' && (
                        <Button variant="danger" loading={unlink.processing} onClick={unlinkGoogle}>
                            Putuskan Tautan Google
                        </Button>
                    )}
                </div>
            </Card>
            {user.id !== auth.user?.id && (
                <Card>
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="text-base font-semibold text-ink">Arsipkan Akun Staf</h2>
                            <p className="mt-1 text-small text-muted">
                                {active ? (
                                    <>Akun berstatus <strong>Aktif</strong> tidak dapat langsung diarsipkan. Ubah status akun menjadi <strong>Nonaktif</strong> terlebih dahulu agar dapat diarsipkan.</>
                                ) : (
                                    <>Mengarsipkan akun (soft delete) akan memblokir login, mencabut sesi &amp; token aktif, tetap menjaga riwayat operasional, dan akun hanya dapat dipulihkan dari tab <strong>Terarsip</strong>.</>
                                )}
                            </p>
                        </div>
                        {active ? (
                            <button type="button" disabled className="inline-flex cursor-not-allowed items-center justify-center rounded-full border border-line bg-slate-100 px-4 py-2 text-small font-medium text-muted">
                                Arsipkan (Nonaktifkan Dulu)
                            </button>
                        ) : (
                            <Button variant="danger" onClick={() => setArchiveOpen(true)}>Arsipkan Akun</Button>
                        )}
                    </div>
                    {archiveOpen && (
                        <ArchiveDialog user={user} role={user.role ? roles[user.role] : 'Tanpa Role'} editing onClose={() => setArchiveOpen(false)} />
                    )}
                </Card>
            )}
        </UserForm>
    );
}
