import { router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import Combobox from '@/Components/Ui/Combobox';
import { getCsrfToken } from '@/lib/navigation';
import { useFormDraft, useUnsavedChanges } from '@/lib/useFormDraft';
import { formatCompactDateTime } from '@/lib/units';

const actions = { add: 'Tambah', subtract: 'Kurangi', set: 'Ubah jadi', cancel: 'Batalkan barang' };
const statuses = { pending: 'Menunggu persetujuan', approved: 'Disetujui', rejected: 'Ditolak' };
type Item = { id: number; name: string; unit: string; price: number; quantity: number };
type Change = { line: number; action: keyof typeof actions; quantity: string };
type Preview = Pick<Item, 'name' | 'unit' | 'price'> & {
    old: number; delta: number; after: number; difference: number;
};
interface Revision {
    admin: boolean;
    editable: boolean;
    po: string;
    version: number;
    lines: Item[];
    catalog: Omit<Item, 'quantity'>[];
    history: {
        evidence_id?: number; id: number; status: keyof typeof statuses; version: number; message: string;
        created_at: string; source: string; reason: string | null; changes: Preview[];
    }[];
}
const blank: Change = { line: 0, action: 'add', quantity: '' };
const field = 'rounded-lg border border-line px-3 py-2 text-sm';
const primary = 'rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50';
const number = (n: number) => n.toLocaleString('id-ID');
const signed = (n: number) => (n > 0 ? '+' : '') + number(n);
const formatItemLabel = (name: string, unit: string) =>
    unit.trim() && name.trim().toLowerCase().endsWith(unit.trim().toLowerCase()) ? name : `${name} (${unit})`;

function Comparison({ rows }: { rows: Preview[] }) {
    return <div className="overflow-x-auto rounded-lg border border-line">
        <table className="w-full whitespace-nowrap text-right text-sm">
            <thead className="bg-slate-50 text-xs text-slate-600">
                <tr>{['Barang', 'Awal', 'Perubahan', 'Akhir', 'Harga PO', 'Selisih'].map(label =>
                    <th key={label} className="p-3 first:text-left">{label}</th>)}</tr>
            </thead>
            <tbody>{rows.map((row, i) => <tr key={i} className="border-t border-line">
                <td className="p-3 text-left">{formatItemLabel(row.name, row.unit)}</td>
                <td className="p-3">{number(row.old)}</td>
                <td className="p-3">{signed(row.delta)}</td>
                <td className="p-3 font-semibold">{row.after === 0 ? 'Dibatalkan' : number(row.after)}</td>
                <td className="p-3">Rp {number(row.price)}</td>
                <td className="p-3">Rp {signed(row.difference)}</td>
            </tr>)}</tbody>
        </table>
        <p className="border-t border-line p-3 text-right font-semibold">Selisih total Rp {signed(rows.reduce((sum, r) => sum + r.difference, 0))}</p>
    </div>;
}

export default function OrderRevision({ orderId }: { orderId: number }) {
    const { revision: data } = usePage<{ revision: Revision | null }>().props;
    const [evidence,setEvidence]=useState<File|null>(null);
    const [message, setMessage] = useState('');
    const [reason, setReason] = useState('');
    const [changes, setChanges] = useState<Change[]>([blank]);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [formOpen, setFormOpen] = useState(false);

    const pending = Boolean(data?.history.some(row => row.status === 'pending'));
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
    const items = [...data.lines, ...data.catalog.map(item => ({ ...item, id: -item.id, quantity: 0 }))];
    const options = items.map(item => ({
        value: String(item.id), keywords: item.name,
        label: formatItemLabel(item.name, item.unit) + (item.id < 0 ? ' · Baru di PO' : ''),
    }));
    const preview = changes.flatMap(row => {
        const item = items.find(item => item.id === row.line);
        if (!item || (row.action !== 'cancel' && !(Number(row.quantity) > 0))) return [];
        const old = item.quantity;
        const qty = Number(row.quantity);
        const after = Number(({ add: old + qty, subtract: old - qty, set: qty, cancel: 0 }[row.action]).toFixed(3));
        if (after === old || (row.action !== 'cancel' && after <= 0)) return [];
        const cents = (value: number) => Math.round(value * item.price * 100);
        return [{ ...item, old, after, delta: after - old, difference: (cents(after) - cents(old)) / 100 }];
    });
    function post(
        path: string,
        payload: { reason: string } | { version: number; changes: Change[]; message: string; evidence: File|null },
        onSuccess?: () => void,
    ) {
        setBusy(true);
        setError('');
        router.post(url + path, payload, {
            preserveScroll: true, preserveState: 'errors',
            onSuccess: () => onSuccess?.(),
            onError: errors => setError(String(Object.values(errors)[0])),
            onFinish: () => setBusy(false),
        });
    }
    async function interpret() {
        setBusy(true);
        setError('');
        try {
            const response = await fetch(url + '/interpret', {
                method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': getCsrfToken() },
                body: JSON.stringify({ message }),
            });
            const result = await response.json();
            if (!response.ok) return setError(result.message || 'Periksa pesan dan isi manual.');
            setChanges(result.changes.map((r: Change) => ({ line: r.line, action: r.action, quantity: String(r.quantity) })));
        } catch {
            setError('Gemini tidak tersedia. Isi perubahan secara manual.');
        } finally {
            setBusy(false);
        }
    }
    return <section className="space-y-3 rounded-xl border border-line bg-white p-5 text-sm text-ink">
        <h2 className="font-semibold">Revisi pesanan · {data.po} · Versi {data.version}</h2>
        {!data.editable && <p>Pesanan terkunci. Hubungi admin untuk koreksi.</p>}
        {data.editable && !pending && (
            <>
            {draftNotice}
            <details open={formOpen} onToggle={e => setFormOpen(e.currentTarget.open)}>
                <summary className="cursor-pointer font-semibold text-blue-700">{data.admin ? 'Catat revisi dari WhatsApp' : 'Ajukan revisi'}</summary>
                <form className="mt-4 space-y-3" onSubmit={e => {
                    e.preventDefault();
                    post('', { message, evidence, changes, version: data.version }, clearDraft);
                }}>
                <label className="block">{data.admin ? 'Pesan asli dari RS' : 'Pesan permintaan perubahan'}
                    <textarea className={field + ' mt-1 block w-full'} required disabled={busy} maxLength={5000}
                        value={message} onChange={e => setMessage(e.target.value)} placeholder="Contoh: tambah beras 5 kg" />
                </label>
                <label className="block">Bukti revisi tambahan (foto atau PDF, maksimal 8 MB) <input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" onChange={e=>setEvidence(e.target.files?.[0]??null)}/></label>
                {data.admin && <button type="button" className={field} disabled={busy || !message.trim()} onClick={interpret}>Baca dengan Gemini dan isi ulang baris</button>}
                <p className="text-xs text-slate-600">Periksa barang dan satuan sesuai pesan. Barang baru hanya tersedia jika memiliki harga pada periode PO.</p>
                {changes.map((row, i) => {
                    const update = (patch: Partial<Change>) => setChanges(changes.map((r, j) => i === j ? { ...r, ...patch } : r));
                    return <div key={i} className="grid gap-2 md:grid-cols-[minmax(0,1fr)_auto_8rem_auto]">
                        <Combobox options={options} matchKeywordsOnly placeholder="Pilih barang" value={row.line ? String(row.line) : ''}
                            onValueChange={id => update({ ...blank, line: Number(id) })} disabled={busy} />
                        <select aria-label="Jenis perubahan" className={field} disabled={busy || row.line < 0} value={row.action}
                            onChange={e => update({ action: e.target.value as Change['action'], quantity: '' })}>
                            {Object.entries(actions).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                        </select>
                        <input aria-label="Jumlah" className={field} type="number" min="0.001" step="0.001" required placeholder="Jumlah"
                            disabled={busy || row.action === 'cancel'} value={row.quantity} onChange={e => update({ quantity: e.target.value })} />
                        <button type="button" disabled={busy || changes.length === 1} className="text-red-700 disabled:opacity-40"
                            onClick={() => setChanges(changes.filter((_, j) => i !== j))}>Hapus baris</button>
                    </div>;
                })}
                <button type="button" className="text-blue-700" disabled={busy} onClick={() => setChanges([...changes, blank])}>+ Tambah baris</button>
                {preview.length > 0 && <Comparison rows={preview} />}
                {preview.length !== changes.length && <p>Pilih barang dan isi perubahan yang menghasilkan jumlah positif. Gunakan Batalkan barang untuk menghapusnya dari PO.</p>}
                <button className={primary} disabled={busy || preview.length !== changes.length}>Ajukan untuk persetujuan admin</button>
            </form>
        </details>
            </>
        )}
        {data.history.map(entry => <details key={entry.id} open={entry.status === 'pending'} className="border-t border-line pt-3">
            <summary className="cursor-pointer font-medium">{statuses[entry.status]} · Versi asal {entry.version} · {entry.source === 'wa' ? 'WhatsApp' : 'Portal'} · {formatCompactDateTime(entry.created_at)}</summary>
            <p className="my-3 whitespace-pre-wrap break-words">{entry.message}</p>
            {entry.evidence_id && <a className="text-blue-700 underline" href={'/operational-evidence/'+entry.evidence_id}>Unduh bukti revisi</a>}
            <Comparison rows={entry.changes} />
            {entry.reason && <p className="mt-2">Alasan penolakan: {entry.reason}</p>}
            {data.admin && entry.status === 'pending' && <div className="mt-3 flex flex-wrap gap-2">
                <button className={primary} disabled={busy || !data.editable} onClick={() => post('/' + entry.id + '/approve', { reason: '' })}>Setujui revisi</button>
                <input className={field} maxLength={500} aria-label="Alasan penolakan" placeholder="Alasan jika ditolak" value={reason} onChange={e => setReason(e.target.value)} />
                <button className={field} disabled={busy || !reason.trim()} onClick={() => post('/' + entry.id + '/reject', { reason })}>Tolak</button>
            </div>}
        </details>)}
        {error && <p role="alert" className="text-red-700">{error}</p>}
    </section>;
}
