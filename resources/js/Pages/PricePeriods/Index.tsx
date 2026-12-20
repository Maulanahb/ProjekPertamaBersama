import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DateInput, FORM_INPUT_CLASS } from '@/Components/Forms/FormInputs';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import { formatCompactDate, formatRupiah } from '@/lib/units';

type Item = {id:number; name:string; unit:string; selling_price:string|null};
type Period = {id:number; starts_on:string; ends_on:string; published_at:string|null; prices:Record<number,{name:string;unit:string;price:number}>};
type Draft = {id:number|null; starts_on:string; ends_on:string; prices:Record<number,string>};

export default function Index({catalog, periods}:{catalog:Item[]; periods:Period[]}) {
    const [search,setSearch] = useState('');
    const [base,setBase] = useState<Record<number,string>>({});
    const form = useForm<Draft>({id:null, starts_on:'', ends_on:'', prices:{}});
    const errors = usePage().props.errors;
    const [viewing, setViewing] = useState<number | null>(null);
    const input = FORM_INPUT_CLASS;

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
            <PageHeader
                title="Harga Jual Seluruh Rumah Sakit"
                subtitle="Harga mengikuti tanggal Pesanan Pembelian (PO) asli. Jika ada jeda, harga periode terakhir tetap dipakai."
                actions={
                    <Button variant="primary" onClick={() => open(periods.filter(p => p.published_at).sort((a, b) => b.starts_on.localeCompare(a.starts_on))[0])}>
                        Buat Periode Harga
                    </Button>
                }
            />
            {Object.values(errors).map((error, i) => <p role="alert" key={i} className="text-danger-text">{String(error)}</p>)}
            {periods.map(period => (
                <article key={period.id} className="rounded-xl border border-line bg-white p-4">
                    <div className="flex flex-wrap items-center gap-3">
                        <strong className="mr-auto">{formatCompactDate(period.starts_on)} — {formatCompactDate(period.ends_on)}</strong>
                        <Badge variant={period.published_at ? 'success' : 'neutral'}>{period.published_at ? 'Terbit' : 'Draf'}</Badge>
                        <span className="text-sm text-muted">{Object.keys(period.prices).length} barang</span>
                        {period.published_at ? (
                            <>
                                <Button variant="outline" size="sm" aria-expanded={viewing === period.id}
                                    aria-controls={`prices-${period.id}`} onClick={() => setViewing(viewing === period.id ? null : period.id)}>
                                    {viewing === period.id ? 'Tutup Daftar Harga' : 'Lihat Harga'}
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    title="Membuat draf periode baru dari daftar harga ini tanpa mengubah periode terbit"
                                    onClick={() => open(period)}
                                >
                                    Salin ke Periode Baru
                                </Button>
                                <a className="inline-flex min-h-8 items-center rounded-lg border border-line bg-white px-3.5 py-1.5 text-xs font-medium text-ink hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-primary"
                                    href={`/admin/price-periods/${period.id}/pdf`}>Unduh PDF Penawaran</a>
                            </>
                        ) : (
                            <>
                                <Button variant="outline" size="sm" onClick={() => open(period, true)}>Edit Draf</Button>
                                <Button variant="secondary" size="sm" onClick={() => {
                                    if (confirm('Terbitkan draf tersimpan? Harga terbit dikunci.')) {
                                        router.post(`/admin/price-periods/${period.id}/publish`);
                                    }
                                }}>Terbitkan Periode</Button>
                                <Button variant="outline" size="sm" onClick={() => open(period)}>Salin Draf</Button>
                            </>
                        )}
                    </div>
                    {period.published_at && (
                        <div id={`prices-${period.id}`} hidden={viewing !== period.id} tabIndex={0} role="region" aria-label="Daftar harga terbit"
                            className="mt-4 max-h-96 overflow-auto focus-visible:ring-2 focus-visible:ring-primary">
                            {viewing === period.id && (
                                <table className="w-full text-left text-sm tabular-nums">
                                    <thead className="sticky top-0 bg-canvas"><tr>
                                        <th className="p-2">Barang</th><th className="p-2">Satuan</th><th className="p-2 text-right">Harga Jual</th>
                                    </tr></thead>
                                    <tbody className="divide-y divide-line">
                                        {Object.entries(period.prices).map(([id, item]) => (
                                            <tr key={id}>
                                                <td className="p-2">#{id} {item.name}</td>
                                                <td className="p-2">{item.unit}</td>
                                                <td className="p-2 text-right">{formatRupiah(item.price)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </div>
                    )}
                </article>
            ))}
            {Object.keys(base).length>0 && <form className="space-y-4 rounded-xl border border-line bg-white p-5" onSubmit={e=>{
                e.preventDefault();
                form.post('/admin/price-periods',{onSuccess:()=>setBase({})});
            }}>
                <h2 className="font-bold">{form.data.id?'Edit draf':'Draf baru'}</h2>
                <div className="grid gap-3 sm:grid-cols-3">
                    <div><label htmlFor="starts_on">Mulai</label><DateInput id="starts_on" autoFocus required value={form.data.starts_on} onChange={(iso) => form.setData('starts_on',iso)}/></div>
                    <div><label htmlFor="ends_on">Sampai dengan</label><DateInput id="ends_on" required min={form.data.starts_on} value={form.data.ends_on} onChange={(iso) => form.setData('ends_on',iso)}/></div>
                    <label>Cari nama atau kode<input type="search" className={input} value={search} onChange={e=>setSearch(e.target.value)}/></label>
                </div>
                <p className="text-sm text-muted">Menyalin periode membuat draf baru tanpa mengubah periode terbit yang terkunci. Kosongkan harga untuk mengecualikan barang; nilai 0 tetap dicatat.</p>
                <div className="max-h-96 overflow-auto"><table className="w-full text-left text-sm">
                    <thead className="sticky top-0 bg-slate-100"><tr><th>Barang</th><th>Awal (Rp)</th><th>Baru (Rp)</th><th>Selisih (Rp)</th></tr></thead>
                    <tbody>{catalog.filter(x=>('#'+x.id+' '+x.name).toLowerCase().includes(search.toLowerCase())).map(x=>{
                        const value=form.data.prices[x.id];
                        return <tr className="border-b border-line" key={x.id}>
                            <td>#{x.id} {x.name} ({x.unit})</td><td>{base[x.id] ? formatRupiah(Number(base[x.id])) : '—'}</td>
                            <td className="min-w-32 p-1"><input aria-label={'Harga '+x.name+' '+x.unit} type="number" min="0" step="0.01" className={input} value={value} onChange={e=>form.setData('prices',{...form.data.prices,[x.id]:e.target.value})}/></td>
                            <td>{value && base[x.id] ? formatRupiah(Number(value) - Number(base[x.id]), { signed: true }):'—'}</td>
                        </tr>;
                    })}</tbody>
                </table></div>
                <Button type="submit" loading={form.processing}>Simpan Draf</Button>
            </form>}
        </section>
    </ErpLayout>;
}
