import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ErpLayout from '@/Layouts/ErpLayout';

type Item = {id:number; name:string; unit:string; selling_price:string|null};
type Period = {id:number; starts_on:string; ends_on:string; published_at:string|null; prices:Record<number,{name:string;unit:string;price:number}>};
type Draft = {id:number|null; starts_on:string; ends_on:string; prices:Record<number,string>};

export default function Index({catalog, periods}:{catalog:Item[]; periods:Period[]}) {
    const [search,setSearch] = useState('');
    const [base,setBase] = useState<Record<number,string>>({});
    const form = useForm<Draft>({id:null, starts_on:'', ends_on:'', prices:{}});
    const errors = usePage().props.errors;
    const input = 'rounded-lg border-line text-sm w-full';
    const button = 'rounded-lg border border-line px-3 py-2 text-sm font-semibold hover:bg-slate-100';
    function open(period?:Period, edit=false) {
        const prices:Record<number,string> = {};
        for(const item of catalog) {
            const old = period?.prices[item.id];
            prices[item.id] = period ? (old?.unit===item.unit ? String(old.price) : '') : (Number(item.selling_price) > 0 ? String(item.selling_price) : '');
        }
        setBase(prices);
        setSearch('');
        form.setData({id:edit && period ? period.id:null,starts_on:edit && period ? period.starts_on:'',ends_on:edit && period ? period.ends_on:'',prices});
    }
    return <ErpLayout title="Periode harga jual">
        <section className="space-y-4 text-ink">
            <h1 className="text-xl font-bold">Harga jual seluruh rumah sakit</h1>
            <p className="text-sm">Harga mengikuti tanggal PO asli. Jika ada jeda, harga periode terakhir tetap digunakan. Terbitkan periode pertama sebelum menyetujui pesanan.</p>
            {Object.values(errors).map((error,i)=><p role="alert" key={i} className="text-red-700">{String(error)}</p>)}
            <button className={button} onClick={()=>open(periods.filter(p => p.published_at).sort((a,b) => b.starts_on.localeCompare(a.starts_on))[0])}>Buat periode baru</button>
            {periods.map(p=><article key={p.id} className="flex flex-wrap items-center gap-3 rounded-xl border border-line bg-white p-4">
                <strong className="mr-auto">{p.starts_on} — {p.ends_on}</strong>
                <span>{p.published_at?'Terbit':'Draf'} · {Object.keys(p.prices).length} barang</span>
                <button className={button} onClick={()=>open(p)}>Salin</button>
                {p.published_at ? <a className={button} href={`/admin/price-periods/${p.id}/pdf`}>PDF penawaran</a> : <>
                    <button className={button} onClick={()=>open(p,true)}>Edit</button>
                    <button className={button} onClick={()=>{if(confirm('Terbitkan draf tersimpan? Harga terbit dikunci.')) router.post(`/admin/price-periods/${p.id}/publish`);}}>Terbitkan</button>
                </>}
            </article>)}
            {Object.keys(base).length>0 && <form className="space-y-4 rounded-xl border border-line bg-white p-5" onSubmit={e=>{
                e.preventDefault();
                form.post('/admin/price-periods',{onSuccess:()=>setBase({})});
            }}>
                <h2 className="font-bold">{form.data.id?'Edit draf':'Draf baru'}</h2>
                <div className="grid gap-3 sm:grid-cols-3">
                    <label>Mulai<input required className={input} type="date" value={form.data.starts_on} onChange={e=>form.setData('starts_on',e.target.value)}/></label>
                    <label>Sampai dengan<input required className={input} min={form.data.starts_on} type="date" value={form.data.ends_on} onChange={e=>form.setData('ends_on',e.target.value)}/></label>
                    <label>Cari nama atau kode<input type="search" className={input} value={search} onChange={e=>setSearch(e.target.value)}/></label>
                </div>
                <p className="text-sm">Kosongkan harga untuk mengecualikan barang. Nilai 0 tetap dicatat. Menyimpan mencakup semua baris, termasuk yang tidak terlihat.</p>
                <div className="max-h-96 overflow-auto"><table className="w-full text-left text-sm">
                    <thead className="sticky top-0 bg-slate-100"><tr><th>Barang</th><th>Awal (Rp)</th><th>Baru (Rp)</th><th>Selisih (Rp)</th></tr></thead>
                    <tbody>{catalog.filter(x=>('#'+x.id+' '+x.name).toLowerCase().includes(search.toLowerCase())).map(x=>{
                        const value=form.data.prices[x.id];
                        return <tr className="border-b border-line" key={x.id}>
                            <td>#{x.id} {x.name} ({x.unit})</td><td>{base[x.id] || '—'}</td>
                            <td className="min-w-32 p-1"><input aria-label={'Harga '+x.name+' '+x.unit} type="number" min="0" step="0.01" className={input} value={value} onChange={e=>form.setData('prices',{...form.data.prices,[x.id]:e.target.value})}/></td>
                            <td>{value && base[x.id] ? (Number(value)-Number(base[x.id])).toLocaleString('id-ID'):'—'}</td>
                        </tr>;
                    })}</tbody>
                </table></div>
                <button disabled={form.processing} className="rounded-lg bg-emerald-800 px-4 py-2 font-semibold text-white">Simpan draf</button>
            </form>}
        </section>
    </ErpLayout>;
}
