import { router } from '@inertiajs/react';
import { useState } from 'react';
import ErpLayout from '@/Layouts/ErpLayout';
import { DateInput } from '@/Components/Forms/FormInputs';
import PageHeader from '@/Components/Ui/PageHeader';

type Line = { id: number; sku: number | null; name: string; unit: string; quantity: number; reserved: number; free: number; incoming: string | null };
type Order = { selected: boolean; id: number; po: string; number: string; rs: string; date: string; lines: Line[]; changes: {name: string; delta: number; unit: string}[] };
type Source = { id: number; sku: number; name: string; receipt: string; date: string; unit: string; remaining: number; earlier: boolean; destinations: {id: number; order_number: string; quantity: number}[] };
type Props = { rows: Order[]; today: string; tomorrow: string; from: string; to: string; all: boolean; sources: Source[]; admin: boolean };
const button = 'inline-flex h-8 items-center justify-center rounded-full border border-line bg-white px-3 text-xs font-medium text-ink transition-colors duration-150 hover:bg-[#F5F7FA] disabled:cursor-not-allowed disabled:opacity-50';
const active = 'inline-flex h-8 items-center justify-center rounded-full bg-[#E4EDF9] px-3 text-xs font-semibold text-[#24457A] transition-colors duration-150 disabled:cursor-not-allowed disabled:bg-slate-200 disabled:text-slate-500';
const fmt = (n: number) => n.toLocaleString('id-ID', { maximumFractionDigits: 3 });
const date = (s: string) => s.slice(0,10).split('-').reverse().join('/');
const label = (o: Order) => o.rs + ' · ' + o.po + (o.number === o.po ? '' : ' · ' + o.number);
const left = (line: Line) => Math.round((line.quantity-line.reserved)*1000)/1000;
const formatItemUnit = (name: string, unit: string) => {
    const cleanName = name.trim();
    const cleanUnit = unit.trim();
    return cleanUnit && cleanName.toLowerCase().endsWith(cleanUnit.toLowerCase()) ? cleanName : `${cleanName} · ${cleanUnit}`;
};
const remainingText = (value: number, unit: string, prefix = 'Sisa') =>
    value < 0 ? `Alokasi berlebih ${fmt(Math.abs(value))} ${unit}` : `${prefix} ${fmt(value)} ${unit}`;

function Stock({ line, order }: { line: Line; order: Order }) {
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const max = Math.min(line.quantity, Number((line.free + line.reserved).toFixed(3)));
    if (!max) return null;
    return <div className="mt-2 print:hidden">
        <button className="font-semibold text-blue-700" aria-expanded={open} onClick={() => setOpen(!open)}>
            {line.reserved ? 'Ubah cadangan' : 'Gunakan stok'} · {fmt(line.free)} {line.unit} bebas
        </button>
        {open && <form className="mt-2 space-y-2 rounded-[20px] border border-line bg-white p-4" onSubmit={e => {
            e.preventDefault();
            setBusy(true);
            setError('');
            router.post('/shopping-list/' + order.id + '/reserve', {
                line: line.id, quantity: String(new FormData(e.currentTarget).get('quantity')),
                needed: line.quantity, reserved: line.reserved, free: line.free, checked: true,
            }, { preserveScroll: true, onSuccess: () => setOpen(false),
                onError: errors => setError(String(Object.values(errors)[0])), onFinish: () => setBusy(false) });
        }}>
            <p>Saldo gudang · {line.incoming ? 'Terakhir masuk ' + date(line.incoming) : 'Tanggal masuk belum tercatat'}</p>
            <label className="block">Total cadangan untuk PO ini ({line.unit}) <input key={max + ':' + line.reserved} name="quantity" type="number" required min="0" max={max} step="0.001" defaultValue={max} className="ml-2 w-28 rounded-[20px] border border-line bg-white px-3 py-1.5 text-sm text-ink" /></label>
            <p className="text-xs">Kurangi angka untuk memakai sebagian. Isi 0 untuk melepas cadangan.</p>
            <label className="flex items-center gap-2"><input required type="checkbox" /> Saya sudah memeriksa jumlah dan memastikan stok yang dipakai layak serta belum kedaluwarsa.</label>
            <button className={active} disabled={busy}>Konfirmasi</button>{' '}
            <button className={button} type="button" onClick={() => setOpen(false)}>Abaikan</button>
        </form>}
        {error && <p role="alert" className="text-red-700">{error}</p>}
    </div>;
}

function Allocation({ sources, chosen, rows }: Pick<Props,'sources'|'rows'> & {chosen: Order[]}) {
    const [id,setId]=useState('');
    const [manual,setManual]=useState<Record<number,string>>({});
    const [busy,setBusy]=useState(false);
    const [error,setError]=useState('');
    const source=sources.find(s=>String(s.id)===id);
    const eligible=(l: Line)=>l.sku===source?.sku && l.unit===source?.unit && left(l)>0;
    const parts=chosen.flatMap(order=>order.lines.filter(eligible).map(line=>({order,line})));
    const limit=Math.min(source?.remaining??0,parts[0]?.line.free??0);
    const days=new Map<string,number>();
    for(const p of parts) days.set(p.order.date,(days.get(p.order.date)??0)+left(p.line));
    let balance=limit;
    const preview=parts.map(({order,line})=>{
        const need=left(line);
        return {order,line,need};
    });
    const proposals=new Map<string,boolean>();
    for(const [day,total] of days){
        proposals.set(day,Number(total.toFixed(3))<=balance);
        balance=Math.max(0,Number((balance-total).toFixed(3)));
    }
    const entries=preview.map(({order,line,need})=>({order:order.id,id:line.id,open:need,qty:Number(manual[line.id]??(proposals.get(order.date)?need:0))}));
    const total=Number(entries.reduce((n,r)=>n+r.qty,0).toFixed(3));
    const earlier=source?.earlier || rows.some(o=>o.date<parts[0]?.order.date && !chosen.includes(o) && o.lines.some(eligible));
    return <details className="mb-4 rounded-[20px] border border-line bg-white p-5 text-sm print:hidden">
        <summary className="cursor-pointer font-semibold text-blue-700">Alokasi pembelian · {sources.filter(s=>s.remaining>0).length} baris nota bersisa</summary>
        <p className="my-2">Hanya penerimaan layak yang dikonfirmasi gudang. Jumlah dibatasi saldo bebas bersama.</p>
        <a href="/material-receipts/create" className="font-semibold text-blue-700">Catat pembelian</a>
        <select className={button+' my-2 block w-full'} aria-label="Nota pembelian" value={id} onChange={e=>{setId(e.target.value);setManual({});setError('');}}>
            <option value="">Pilih nota dan barang</option>
            {sources.map(s=><option key={s.id} value={s.id}>{date(s.date)} · {s.receipt} · {s.name} · {remainingText(s.remaining, s.unit)}</option>)}
        </select>
        {source && <form className="space-y-3" onSubmit={e=>{
            e.preventDefault();setBusy(true);
            router.post('/shopping-list/allocate',{detail:source.id,remaining:source.remaining,rows:entries},{
                preserveScroll:true,onError:errors=>setError(String(Object.values(errors)[0])),
                onSuccess:()=>{setManual({});setError('');setId('');},onFinish:()=>setBusy(false),
            });
        }}>
            {source.destinations.map((d,i)=><p key={i}>Sudah dialokasikan ke {d.order_number} · {fmt(Number(d.quantity))} {source.unit}</p>)}
            {earlier && <p role="alert" className="text-amber-800">Ada PO lebih awal di luar pilihan. Pilihan Anda tetap dipertahankan.</p>}
            {!parts.length ? <p>Tidak ada kebutuhan yang cocok pada PO terpilih.</p> : <>
                <p>Prioritas tanggal kirim terdekat. Jika stok kurang untuk satu tanggal, bagi manual pada tanggal tersebut.</p>
                {preview.map(({order,line,need},i)=><label key={line.id} className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-2">
                    <span>{date(order.date)} · {label(order)} · Kurang {fmt(need)} {line.unit}</span>
                    <input type="number" className={button+' w-28'} required min="0" max={need} step="0.001" value={manual[line.id]??entries[i].qty}
                        onChange={e=>setManual({...manual,[line.id]:e.target.value})}/>
                    <span className={need - entries[i].qty < 0 ? 'font-semibold text-red-700' : undefined}>{remainingText(need - entries[i].qty, line.unit)}</span>
                </label>)}
                <p>Alokasi {fmt(total)} dari {fmt(limit)} {source.unit} tersedia · <span className={source.remaining - total < 0 ? 'font-semibold text-red-700' : undefined}>{remainingText(source.remaining - total, source.unit, 'Sisa nota')}</span></p>
                <button className={active} disabled={busy || total<=0 || total>limit}>Simpan pembagian</button>
            </>}
            {error && <p role="alert" className="text-red-700">{error}</p>}
        </form>}
    </details>;
}

export default function ShoppingList({ rows, today, tomorrow, from, to, all, sources, admin }: Props) {
    const [single, setSingle] = useState(false);
    const [query, setQuery] = useState('');
    const [selected, setSelected] = useState(rows.filter(o=>o.selected).map(o => o.id));
    const [one, setOne] = useState<number | undefined>(rows[0]?.id);
    const matches = rows.filter(o => label(o).toLowerCase().includes(query.trim().toLowerCase()));
    const chosen = matches.filter(o => single ? o.id === one : selected.includes(o.id));
    const groups = new Map<string, {order: Order; line: Line}[]>();
    for (const order of chosen) for (const line of order.lines) {
        const key = [order.date, line.sku ?? 'line-' + line.id, line.unit].join(':');
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key)!.push({order, line});
    }
    const items = Array.from(groups.values()).map(parts => {
        const { order, line } = parts[0];
        const need = parts.reduce((v,p) => v+p.line.quantity,0);
        const reserved = parts.reduce((v,p) => v+p.line.reserved,0);
        return { parts, line, day: order.date, need, reserved, remaining: Number((need-reserved).toFixed(3)) };
    });
    const mode = single ? 'Per PO' : 'Gabungan';
    const period = all ? 'Semua tanggal' : date(from) + (from === to ? '' : ' – ' + date(to));
    const summary = mode + ' · ' + period + ' · ' + chosen.length + ' PO terpilih';
    function download() {
        const lines = [summary, ...items.flatMap(item => [
            [date(item.day), item.line.name, item.line.unit, 'Kebutuhan ' + fmt(item.need), 'Cadangan ' + fmt(item.reserved), 'Beli ' + fmt(item.remaining)].join(' | '),
            ...item.parts.map(p => '  ' + label(p.order) + ' · Sisa ' + fmt(left(p.line)) + ' ' + p.line.unit),
        ])];
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([lines.join('\r\n')], {type:'text/plain;charset=utf-8'}));
        link.download = 'daftar-belanja.txt';
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    }
    return <ErpLayout title="Daftar Belanja">
        <PageHeader eyebrow="Operasional" title="Daftar Belanja" subtitle={summary} actions={<div className="flex gap-2 print:hidden">
            <button className={button} disabled={!items.length} onClick={download}>Unduh TXT</button>
            <button className={active} disabled={!items.length} onClick={() => window.print()}>Cetak</button>
        </div>} />
        <section className="mb-4 space-y-3 rounded-xl border border-line bg-white p-4 text-sm print:hidden">
            <div className="flex flex-wrap gap-2">
                {['Hari ini','Besok','Semua'].map((text,i) => {
                    const day = [today,tomorrow,''][i];
                    return <button key={text} className={(day ? !all && from===day && to===day : all) ? active : button}
                        onClick={() => router.get('/shopping-list',day ? {from:day,to:day} : {all:1})}>{text}</button>;
                })}
                <form className="flex flex-wrap items-center gap-2" onSubmit={e=>{
                    e.preventDefault();
                    const data = new FormData(e.currentTarget);
                    router.get('/shopping-list',{from:String(data.get('from')),to:String(data.get('to'))});
                }}>
                    <DateInput key={`from-${from}`} aria-label="Mulai kirim" name="from" required defaultValue={from} className="w-40" />
                    sampai <DateInput key={`to-${to}`} aria-label="Akhir kirim" name="to" required defaultValue={to} className="w-40" />
                    <button className={button}>Terapkan</button>
                </form>
            </div>
            <div className="flex flex-wrap gap-2">
                <button className={single ? button : active} onClick={()=>setSingle(false)}>Gabungan</button>
                <button className={single ? active : button} onClick={()=>{setSingle(true);setOne(chosen[0]?.id ?? matches[0]?.id);}}>Per PO</button>
                <input className={button + ' min-w-0 flex-1'} aria-label="Cari PO atau RS" placeholder="Cari nomor PO atau nama RS" value={query}
                    onChange={e=>{const q=e.target.value;setQuery(q);setOne(rows.find(o=>label(o).toLowerCase().includes(q.trim().toLowerCase()))?.id);}} />
            </div>
            {!single && matches.length>0 && <label className="flex items-center gap-2 font-semibold"><input type="checkbox" checked={chosen.length===matches.length}
                onChange={e=>setSelected(e.target.checked ? [...new Set([...selected,...matches.map(o=>o.id)])] : selected.filter(id=>!matches.some(o=>o.id===id)))} />Pilih semua hasil ({matches.length})</label>}
            <div className="grid max-h-44 gap-2 overflow-auto">
                {matches.map(o=><label key={o.id} className="flex items-center justify-between gap-3">
                    <span className="flex min-w-0 items-center gap-2">
                        <input type={single?'radio':'checkbox'} name="orders" checked={single ? o.id===one : selected.includes(o.id)}
                            onChange={e=>single ? setOne(o.id) : setSelected(e.target.checked ? [...selected,o.id] : selected.filter(id=>id!==o.id))} />
                        <span className="truncate">{date(o.date)} · {label(o)}</span>
                    </span>
                    {o.date<today && <strong className="shrink-0 rounded-full bg-danger-bg px-2.5 py-0.5 text-xs font-semibold text-danger-text">Terlambat</strong>}
                </label>)}
            </div>
        </section>
        {!single && matches.length>0 && <div className="mb-3 text-sm print:hidden">
            {admin ? <button className={button} onClick={()=>router.post('/shopping-list/selection',{scope:matches.map(o=>o.id),selected:chosen.map(o=>o.id)},{preserveScroll:true,preserveState:false})}>Simpan pilihan untuk Gudang ({chosen.length} PO)</button> : <span>Pilihan awal mengikuti Admin. Perubahan filter hanya berlaku di halaman ini.</span>}
        </div>}
        {admin && <Allocation key={chosen.map(o=>o.id).join(',')} sources={sources} chosen={chosen} rows={rows}/>}
        {chosen.filter(o=>o.changes.length).map(o=><p key={o.id} className="mb-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
            Revisi terakhir · {label(o)} · {o.changes.map(c=>c.name+' '+(c.delta>0?'+':'')+fmt(c.delta)+' '+c.unit).join(', ')}
        </p>)}
        {!items.length ? <p className="rounded-xl bg-white p-6">{!matches.length?'Tidak ada PO Confirmed atau Preparing yang sesuai.':!chosen.length?'Pilih PO untuk melihat kebutuhan.':'PO belum memiliki barang.'}</p> : <>
            {!items.some(i=>i.remaining>0) && <p className="mb-3 text-green-800">Semua kebutuhan sudah tercakup cadangan.</p>}
            <div className="mb-3 text-sm text-slate-600">{items.filter(i=>i.remaining>0).length} baris perlu dibeli · Sisa = kebutuhan − cadangan. Stok bebas belum mengurangi daftar.</div>
            <div className="divide-y divide-line rounded-xl border border-line bg-white">
                {items.map(({parts,line,day,need,reserved,remaining})=><article key={line.id} className="break-inside-avoid p-4 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div><h2 className="font-semibold text-ink">{formatItemUnit(line.name, line.unit)}</h2>
                            <p className="text-xs text-slate-600">{date(day)} {day<today?'· Terlambat':''} · {line.sku ? '#'+line.sku : 'Belum terpetakan'}</p></div>
                        <div className="flex flex-wrap gap-4 tabular-nums"><span>Butuh {fmt(need)}</span><span>Cadangan {fmt(reserved)}</span>
                            <strong className={remaining?'text-blue-700':'text-green-700'}>Beli {fmt(remaining)} {line.unit}</strong></div>
                    </div>
                    {line.free>0 && <p className="mt-2 text-green-800 print:hidden">Stok bebas bersama {fmt(line.free)} {line.unit}. Periksa kelayakan sebelum dipakai.</p>}
                    <details open={single} className="mt-2 print:hidden">
                        <summary className="cursor-pointer font-medium text-blue-700">Rincian PO dan stok ({parts.length})</summary>
                        {parts.map(p=><div className="mt-2 border-t border-line py-2" key={p.line.id}>
                            <p className="font-medium">{label(p.order)}</p>
                            {sources.flatMap(s=>s.destinations.filter(d=>d.id===p.line.id).map((d,i)=><p key={s.id+'-'+i}>{s.receipt} · {fmt(Number(d.quantity))} {s.unit}</p>))}
                            <p>Pesan {fmt(p.line.quantity)} · Cadangan {fmt(p.line.reserved)} · <span className={left(p.line) < 0 ? 'font-semibold text-red-700' : undefined}>{remainingText(left(p.line), line.unit)}</span></p>
                            <Stock order={p.order} line={p.line} />
                        </div>)}
                    </details>
                    <div className="hidden print:block">{parts.map(p=><p key={p.line.id}>{label(p.order)} · {remainingText(left(p.line), line.unit)}</p>)}</div>
                </article>)}
            </div>
        </>}
    </ErpLayout>;
}
