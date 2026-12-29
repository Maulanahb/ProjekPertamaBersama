import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import DeleteUserForm from '@/Pages/Profile/Partials/DeleteUserForm';
import TwoFactorForm from '@/Pages/Profile/Partials/TwoFactorForm';
import UpdatePasswordForm from '@/Pages/Profile/Partials/UpdatePasswordForm';
import UpdateProfileForm from '@/Pages/Profile/Partials/UpdateProfileForm';
import type { ProfileEditPageProps } from '@/types/auth';

export default function Edit({
    profileUser,
    status,
    twoFactor,
}: ProfileEditPageProps) {
    return (
        <ErpLayout title="Pengaturan Akun & Profil">
            <div className="mx-auto max-w-4xl space-y-6">
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight text-ink">
                            Pengaturan Akun &amp; Profil
                        </h1>
                        <p className="text-sm text-muted">
                            Perbarui data profil dan amankan kata sandi akses
                            sistem PT MAS Supply.
                        </p>
                    </div>
                    <div className="inline-flex items-center gap-2 self-start rounded-lg border border-border-subtle/70 bg-mas-green-soft/60 px-3 py-1.5 text-xs font-semibold text-mas-green sm:self-auto">
                        <span className="h-2 w-2 rounded-full bg-mas-red" />
                        <span>Peran: {profileUser.roleLabel}</span>
                    </div>
                </div>

                {/* Kartu Info Profil */}
                <div className="rounded-xl border border-line bg-white p-6 shadow-card">
                    <div className="max-w-xl">
                        <UpdateProfileForm
                            profileUser={profileUser}
                            status={status}
                        />
                    </div>
                </div>

                {/* Kartu Perbarui Password */}
                <div className="rounded-xl border border-line bg-white p-6 shadow-card">
                    <div className="max-w-xl">
                        <UpdatePasswordForm status={status} />
                    </div>
                </div>

                {/* Kartu Autentikasi Dua Faktor (Khusus Admin & Owner) */}
                {twoFactor.canUse && (
                    <div className="rounded-xl border border-line bg-white p-6 shadow-card">
                        <div className="max-w-2xl">
                            <TwoFactorForm twoFactor={twoFactor} />
                        </div>
                    </div>
                )}

                {/* Proteksi Database: Hanya Admin yang dapat menghapus akun */}
                {profileUser.canDeleteAccount ? (
                    <div className="rounded-xl border border-line bg-white p-6 shadow-card">
                        <div className="max-w-xl">
                            <DeleteUserForm />
                        </div>
                    </div>
                ) : (
                    <div className="flex items-start gap-3 rounded-xl border border-line/80 bg-slate-50 p-4 text-xs text-muted">
                        <Icon
                            name="info"
                            className="mt-0.5 h-5 w-5 shrink-0 text-slate-400"
                        />
                        <div>
                            <span className="font-bold text-slate-700">
                                Keamanan Integritas Database:
                            </span>{' '}
                            Penonaktifan atau penghapusan akun staf operasional
                            hanya dapat dilakukan oleh Administrator melalui
                            menu{' '}
                            {profileUser.canViewUsers ? (
                                <AppLink
                                    href={route('admin.users.index')}
                                    routeName="admin.users.index"
                                    className="font-semibold text-primary hover:underline"
                                >
                                    Kelola Staf
                                </AppLink>
                            ) : (
                                <span className="font-semibold text-slate-700">
                                    Kelola Staf
                                </span>
                            )}{' '}
                            guna menjaga keutuhan riwayat transaksi pesanan RS,
                            nota pengiriman, invoice, dan mutasi kartu stok.
                        </div>
                    </div>
                )}
            </div>
        </ErpLayout>
    );
}
