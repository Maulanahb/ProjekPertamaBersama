import { router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { RequiredFieldsLegend } from '@/Components/Forms/FormInputs';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Combobox from '@/Components/Ui/Combobox';
import Icon from '@/Components/Ui/Icon';
import { getCsrfToken } from '@/lib/navigation';
import { useFormDraft, useUnsavedChanges } from '@/lib/useFormDraft';
import { formatCompactDate, formatCompactDateTime, formatRupiah } from '@/lib/units';

const actions = { add: 'Tambah', subtract: 'Kurangi', set: 'Ubah jadi', cancel: 'Batalkan barang' };
const statuses = {
    pending: { label: 'Menunggu persetujuan', variant: 'warning' as const },
    approved: { label: 'Disetujui', variant: 'success' as const },
    rejected: { label: 'Ditolak', variant: 'danger' as const },
};

type Item = { id: number; name: string; unit: string; price: number; quantity: number };
type Change = { line: number; action: keyof typeof actions; quantity: string };
type Preview = Pick<Item, 'name' | 'unit' | 'price'> & {
    action?: keyof typeof actions;
    old: number;
    delta: number;
    after: number;
    difference: number;
};

interface RevisionPricePeriod {
    id: number;
    starts_on: string;
    ends_on: string;
    scope: 'customer' | 'global';
}

interface Revision {
    admin: boolean;
    editable: boolean;
    po: string;
    version: number;
    order_date?: string;
    delivery_date?: string;
    current_total?: number;
    price_period?: RevisionPricePeriod | null;
    lines: Item[];
    catalog: Omit<Item, 'quantity'>[];
    history: {
        evidence_id?: number;
        id: number;
        status: keyof typeof statuses;
        version: number;
        message: string;
        created_at: string;
        decided_at?: string | null;
        decision_actor?: string | null;
        source: string;
        reason: string | null;
        changes: Preview[];
    }[];
}

const blank: Change = { line: 0, action: 'add', quantity: '' };
const field =
    'rounded-lg border border-outline bg-white px-3 py-2 text-sm text-ink focus:border-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary';
const number = (n: number) => n.toLocaleString('id-ID');
const signed = (n: number) => (n > 0 ? '+' : '') + number(n);
const formatItemLabel = (name: string, unit: string) =>
    unit.trim() && name.trim().toLowerCase().endsWith(unit.trim().toLowerCase()) ? name : `${name} (${unit})`;

function Comparison({ rows, currentTotal }: { rows: Preview[]; currentTotal?: number }) {
    const deltaTotal = rows.reduce((sum, r) => sum + r.difference, 0);
    const nextTotal = currentTotal !== undefined ? Number((currentTotal + deltaTotal).toFixed(2)) : null;

    return (
        <div className="space-y-2">
            <div
                role="region"
                aria-label="Perbandingan dampak revisi"
                tabIndex={0}
                className="overflow-x-auto rounded-lg border border-line bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
            >
                <table className="w-full min-w-[600px] whitespace-nowrap text-right text-sm tabular-nums">
                    <thead className="bg-slate-50 text-xs font-semibold text-slate-600">
                        <tr>
                            {['Barang', 'Awal', 'Perubahan', 'Akhir', 'Harga Periode Asal', 'Selisih'].map((label) => (
                                <th key={label} scope="col" className="p-3 first:text-left">
                                    {label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-line">
                        {rows.map((row, i) => (
                            <tr key={i}>
                                <td className="p-3 text-left font-medium text-ink">
                                    {formatItemLabel(row.name, row.unit)}
                                </td>
                                <td className="p-3 text-muted">{number(row.old)}</td>
                                <td className="p-3">{signed(row.delta)}</td>
                                <td className="p-3 font-semibold text-ink">
                                    {row.after === 0 ? 'Dibatalkan' : number(row.after)}
                                </td>
                                <td className="p-3 text-ink">{formatRupiah(row.price)}</td>
                                <td
                                    className={`p-3 font-semibold ${
                                        row.difference > 0
                                            ? 'text-mas-green'
                                            : row.difference < 0
                                              ? 'text-amber-800'
                                              : 'text-muted'
                                    }`}
                                >
                                    {formatRupiah(row.difference, { signed: true })}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line bg-slate-50 px-3.5 py-2.5 text-xs tabular-nums">
                {currentTotal !== undefined && nextTotal !== null ? (
                    <>
                        <span className="text-muted">
                            {`Total sebelum revisi: `}
                            <strong className="text-ink">{formatRupiah(currentTotal)}</strong>
                        </span>
                        <span className="text-muted">
                            {`Selisih dampak: `}
                            <strong className={deltaTotal >= 0 ? 'text-mas-green' : 'text-amber-800'}>
                                {formatRupiah(deltaTotal, { signed: true })}
                            </strong>
                        </span>
                        <span className="font-semibold text-ink">
                            {`Total sesudah revisi: ${formatRupiah(nextTotal)}`}
                        </span>
                    </>
                ) : (
                    <span className="ml-auto font-semibold text-ink">
                        {`Selisih total revisi: ${formatRupiah(deltaTotal, { signed: true })}`}
                    </span>
                )}
            </div>
        </div>
    );
}

export default function OrderRevision({ orderId }: { orderId: number }) {
    const { revision: data } = usePage<{ revision: Revision | null }>().props;
    const [evidence, setEvidence] = useState<File | null>(null);
    const [message, setMessage] = useState('');
    const [reason, setReason] = useState('');
    const [changes, setChanges] = useState<Change[]>([blank]);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [formOpen, setFormOpen] = useState(false);

    const pending = Boolean(data?.history.some((row) => row.status === 'pending'));
    const draftData = useMemo(() => ({ message, changes }), [message, changes]);
    const hasCreateChanges = Boolean(
        message.trim() ||
            evidence ||
            changes.length !== 1 ||
            changes[0]?.line !== 0 ||
            changes[0]?.action !== 'add' ||
            changes[0]?.quantity !== '',
    );

    const { clearDraft, notice: draftNotice } = useFormDraft({
        key: `order-revision:create:${orderId}`,
        data: draftData,
        dirty: Boolean(data && data.editable && !pending && hasCreateChanges),
        enabled: Boolean(data && data.editable && !pending),
        hasFiles: true,
        version: data?.version,
        restore: (saved) => {
            setMessage(typeof saved.message === 'string' ? saved.message : '');
            if (Array.isArray(saved.changes) && saved.changes.length > 0) {
                const validActions = new Set<string>(Object.keys(actions));
                const restored = saved.changes.filter(
                    (c): c is Change =>
                        Boolean(c) &&
                        typeof c.line === 'number' &&
                        validActions.has(c.action) &&
                        typeof c.quantity === 'string',
                );
                if (restored.length > 0) {
                    setChanges(restored);
                }
            }
            setEvidence(null);
            setFormOpen(true);
        },
    });
    useUnsavedChanges(Boolean(data?.admin && pending && reason.trim()));

    if (!data) return null;

    const url = '/supply-orders/' + orderId + '/revisions';
    const items = [...data.lines, ...data.catalog.map((item) => ({ ...item, id: -item.id, quantity: 0 }))];
    const options = items.map((item) => ({
        value: String(item.id),
        keywords: item.name,
        label: formatItemLabel(item.name, item.unit) + (item.id < 0 ? ' · Baru di PO' : ''),
        description: `${formatRupiah(item.price)}/${item.unit}`,
    }));

    const preview = changes.flatMap((row) => {
        const item = items.find((candidate) => candidate.id === row.line);
        if (!item || (row.action !== 'cancel' && !(Number(row.quantity) > 0))) return [];
        const old = item.quantity;
        const qty = Number(row.quantity);
        const after = Number(
            ({ add: old + qty, subtract: old - qty, set: qty, cancel: 0 }[row.action]).toFixed(3),
        );
        if (after === old || (row.action !== 'cancel' && after <= 0)) return [];
        const cents = (value: number) => Math.round(value * item.price * 100);
        return [
            {
                ...item,
                action: row.action,
                old,
                after,
                delta: Number((after - old).toFixed(3)),
                difference: (cents(after) - cents(old)) / 100,
            },
        ];
    });

    const impactCounts = {
        added: preview.filter((r) => r.old === 0 && r.after > 0).length,
        updated: preview.filter((r) => r.old > 0 && r.after > 0).length,
        cancelled: preview.filter((r) => r.after === 0).length,
    };

    const computedCurrentTotal =
        data.current_total ??
        Number(
            data.lines
                .reduce((sum, item) => sum + Number((item.quantity * item.price).toFixed(2)), 0)
                .toFixed(2),
        );

    function post(
        path: string,
        payload:
            | { reason: string }
            | { version: number; changes: Change[]; message: string; evidence: File | null },
        onSuccess?: () => void,
    ) {
        setBusy(true);
        setError('');
        router.post(url + path, payload, {
            preserveScroll: true,
            preserveState: 'errors',
            onSuccess: () => onSuccess?.(),
            onError: (errors) => setError(String(Object.values(errors)[0])),
            onFinish: () => setBusy(false),
        });
    }

    async function interpret() {
        setBusy(true);
        setError('');
        try {
            const response = await fetch(url + '/interpret', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify({ message }),
            });
            const result = await response.json();
            if (!response.ok) return setError(result.message || 'Periksa pesan dan isi manual.');
            setChanges(
                result.changes.map((r: Change) => ({
                    line: r.line,
                    action: r.action,
                    quantity: String(r.quantity),
                })),
            );
        } catch {
            setError('Pembaca otomatis tidak tersedia. Isi perubahan secara manual di bawah.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <section className="mb-5 space-y-3 rounded-xl border border-line bg-white p-5 text-sm text-ink">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 className="font-bold text-ink">
                        {`Revisi pesanan · ${data.po} · Versi ${data.version}`}
                    </h2>
                    <p className="mt-0.5 text-xs text-muted">
                        Harga transaksi revisi selalu mengunci periode kontrak asal PO ini meski periode harga sudah berganti.
                    </p>
                </div>
                {pending && <Badge variant="warning">Ada revisi menunggu persetujuan</Badge>}
            </div>

            {/* Konteks Tanggal & Periode Harga Asal */}
            <dl className="grid gap-3 rounded-lg border border-line bg-[#F7FAF8] p-3 text-xs sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt className="text-muted">Tanggal Acuan PO Asal</dt>
                    <dd className="mt-0.5 font-semibold text-ink tabular-nums">
                        {data.order_date ? formatCompactDate(data.order_date) : '-'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted">Jadwal Kirim</dt>
                    <dd className="mt-0.5 font-semibold text-ink tabular-nums">
                        {data.delivery_date ? formatCompactDate(data.delivery_date) : '-'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted">Periode Harga Asal</dt>
                    <dd className="mt-0.5 flex flex-wrap items-center gap-1.5 font-semibold text-ink tabular-nums">
                        {data.price_period ? (
                            <>
                                <span>
                                    {`${formatCompactDate(data.price_period.starts_on)} — ${formatCompactDate(data.price_period.ends_on)}`}
                                </span>
                                <Badge variant={data.price_period.scope === 'customer' ? 'info' : 'neutral'}>
                                    {data.price_period.scope === 'customer' ? 'Kontrak Khusus RS' : 'Harga Umum'}
                                </Badge>
                            </>
                        ) : (
                            <span>Mengikuti harga tersimpan per baris</span>
                        )}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted">Total Pesanan Saat Ini</dt>
                    <dd className="mt-0.5 font-semibold text-mas-green tabular-nums">
                        {formatRupiah(computedCurrentTotal)}
                    </dd>
                </div>
            </dl>

            {!data.editable && (
                <p className="text-xs text-muted">
                    Pesanan sudah final atau terkunci. Hubungi Admin bila diperlukan koreksi.
                </p>
            )}

            {data.editable && !pending && (
                <>
                {draftNotice}
                <details
                    open={formOpen}
                    onToggle={(e) => setFormOpen(e.currentTarget.open)}
                    className="rounded-lg border border-line bg-[#F8FAFC]/50 p-3.5"
                >
                    <summary className="cursor-pointer font-semibold text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                        {data.admin ? 'Catat revisi dari WhatsApp' : 'Ajukan revisi pesanan'}
                    </summary>
                    <form
                        className="mt-4 space-y-3"
                        onSubmit={(e) => {
                            e.preventDefault();
                            post('', { message, evidence, changes, version: data.version }, clearDraft);
                        }}
                    >
                        <RequiredFieldsLegend />
                        <label className="block text-xs font-semibold text-ink">
                            {data.admin ? 'Pesan asli dari RS' : 'Pesan permintaan perubahan'}{' '}
                            <span aria-hidden="true" className="text-danger-text">*</span>
                            <span className="sr-only"> (wajib diisi)</span>
                            <textarea
                                className={field + ' mt-1 block w-full font-normal'}
                                required
                                disabled={busy}
                                maxLength={5000}
                                rows={3}
                                value={message}
                                onChange={(e) => setMessage(e.target.value)}
                                placeholder="Contoh: tambah beras 5 kg"
                            />
                        </label>
                        <label className="block text-xs font-semibold text-ink">
                            Bukti revisi tambahan (foto atau PDF, maksimal 8 MB)
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp,application/pdf"
                                className="mt-1 block w-full text-xs font-normal text-muted"
                                onChange={(e) => setEvidence(e.target.files?.[0] ?? null)}
                            />
                        </label>
                        {data.admin && (
                            <div className="flex flex-wrap items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={busy || !message.trim()}
                                    onClick={interpret}
                                >
                                    <Icon name="activity" className="h-3.5 w-3.5" />
                                    <span>{busy ? 'Diproses…' : 'Proses'}</span>
                                </Button>
                                <span className="text-[11px] text-muted">
                                    Hasil AI hanya mengisi pratinjau baris; persetujuan tetap manual.
                                </span>
                            </div>
                        )}
                        <p className="text-xs text-muted">
                            Periksa barang dan satuan sesuai pesan. Barang baru hanya tersedia jika memiliki harga pada periode kontrak asal PO ini.
                        </p>

                        <div className="space-y-2">
                            {changes.map((row, i) => {
                                const update = (patch: Partial<Change>) =>
                                    setChanges(changes.map((r, j) => (i === j ? { ...r, ...patch } : r)));
                                return (
                                    <div
                                        key={i}
                                        className="grid gap-2 md:grid-cols-[minmax(0,1fr)_auto_8rem_auto]"
                                    >
                                        <Combobox
                                            aria-required
                                            options={options}
                                            matchKeywordsOnly
                                            placeholder="Pilih barang"
                                            value={row.line ? String(row.line) : ''}
                                            onValueChange={(id) => update({ ...blank, line: Number(id) })}
                                            disabled={busy}
                                        />
                                        <select
                                            aria-label="Jenis perubahan"
                                            className={field}
                                            disabled={busy || row.line < 0}
                                            value={row.action}
                                            onChange={(e) =>
                                                update({
                                                    action: e.target.value as Change['action'],
                                                    quantity: '',
                                                })
                                            }
                                        >
                                            {Object.entries(actions).map(([key, label]) => (
                                                <option key={key} value={key}>
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                        <input
                                            aria-label="Jumlah"
                                            className={field + ' text-right tabular-nums'}
                                            type="number"
                                            min="0.001"
                                            step="0.001"
                                            required
                                            placeholder="Jumlah"
                                            disabled={busy || row.action === 'cancel'}
                                            value={row.quantity}
                                            onChange={(e) => update({ quantity: e.target.value })}
                                        />
                                        <button
                                            type="button"
                                            disabled={busy || changes.length === 1}
                                            className="min-h-9 rounded-lg px-2.5 text-xs font-semibold text-red-700 hover:bg-red-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:opacity-40"
                                            onClick={() => setChanges(changes.filter((_, j) => j !== i))}
                                        >
                                            Hapus baris
                                        </button>
                                    </div>
                                );
                            })}
                        </div>

                        <button
                            type="button"
                            className="inline-flex min-h-8 items-center gap-1 text-xs font-semibold text-primary hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                            disabled={busy}
                            onClick={() => setChanges([...changes, blank])}
                        >
                            <Icon name="plus" className="h-3.5 w-3.5" />
                            <span>Tambah baris perubahan</span>
                        </button>

                        {preview.length > 0 && (
                            <div className="space-y-2 pt-1">
                                <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                    <span className="font-semibold text-ink">Pratinjau dampak perubahan:</span>
                                    {impactCounts.updated > 0 && (
                                        <Badge variant="info">{`${impactCounts.updated} ubah qty`}</Badge>
                                    )}
                                    {impactCounts.added > 0 && (
                                        <Badge variant="success">{`${impactCounts.added} tambah barang`}</Badge>
                                    )}
                                    {impactCounts.cancelled > 0 && (
                                        <Badge variant="danger">{`${impactCounts.cancelled} batal`}</Badge>
                                    )}
                                </div>
                                <Comparison rows={preview} currentTotal={computedCurrentTotal} />
                            </div>
                        )}

                        {preview.length !== changes.length && (
                            <p className="text-xs text-muted">
                                Pilih barang dan isi perubahan yang menghasilkan jumlah positif. Gunakan Batalkan barang untuk menghapusnya dari PO.
                            </p>
                        )}

                        <Button
                            type="submit"
                            variant="primary"
                            size="sm"
                            loading={busy}
                            loadingText="Mengajukan..."
                            disabled={busy || preview.length !== changes.length}
                        >
                            Ajukan untuk persetujuan admin
                        </Button>
                    </form>
                </details>
                </>
            )}

            {data.history.map((entry) => {
                const statusMeta = statuses[entry.status];
                return (
                    <details key={entry.id} open={entry.status === 'pending'} className="border-t border-line pt-3">
                        <summary className="flex cursor-pointer flex-wrap items-center gap-2 font-medium text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                            <Badge variant={statusMeta.variant}>{statusMeta.label}</Badge>
                            <span className="text-xs text-muted">
                                {`Versi asal ${entry.version} · ${entry.source === 'wa' ? 'WhatsApp' : 'Portal'} · Diajukan ${formatCompactDateTime(entry.created_at)}`}
                            </span>
                        </summary>
                        {entry.decided_at && (
                            <p className="mt-2 text-xs text-muted">
                                {statuses[entry.status].label} {entry.decision_actor && `oleh ${entry.decision_actor} `}
                                pada {formatCompactDateTime(entry.decided_at)}
                            </p>
                        )}
                        <p className="my-3 whitespace-pre-wrap break-words rounded-lg bg-slate-50 p-3 text-xs text-ink">
                            {entry.message}
                        </p>
                        {entry.evidence_id && (
                            <a
                                className="mb-3 inline-flex min-h-8 items-center gap-1 text-xs font-semibold text-primary underline"
                                href={'/operational-evidence/' + entry.evidence_id}
                            >
                                <Icon name="file" className="h-3.5 w-3.5" />
                                <span>Unduh bukti revisi</span>
                            </a>
                        )}
                        <Comparison
                            rows={entry.changes}
                            currentTotal={entry.status === 'pending' ? computedCurrentTotal : undefined}
                        />
                        {entry.reason && (
                            <p className="mt-2 rounded-lg border border-danger-border bg-danger-bg px-3 py-2 text-xs text-danger-text">
                                {`Alasan penolakan: ${entry.reason}`}
                            </p>
                        )}
                        {data.admin && entry.status === 'pending' && (
                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                <Button
                                    type="button"
                                    variant="primary"
                                    size="sm"
                                    disabled={busy || !data.editable}
                                    onClick={() => post('/' + entry.id + '/approve', { reason: '' })}
                                >
                                    Setujui revisi
                                </Button>
                                <input
                                    className={field + ' min-w-[200px] flex-1'}
                                    maxLength={500}
                                    aria-label="Alasan penolakan"
                                    placeholder="Alasan jika ditolak"
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={busy || !reason.trim()}
                                    onClick={() => post('/' + entry.id + '/reject', { reason }, () => setReason(''))}
                                >
                                    Tolak
                                </Button>
                            </div>
                        )}
                    </details>
                );
            })}

            {error && (
                <p role="alert" className="rounded-lg border border-danger-border bg-danger-bg px-3 py-2 text-xs text-danger-text">
                    {error}
                </p>
            )}
        </section>
    );
}
