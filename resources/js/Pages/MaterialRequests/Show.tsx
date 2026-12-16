import AppLink from '@/Components/Navigation/AppLink';
import Badge from '@/Components/Ui/Badge';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import ErpLayout from '@/Layouts/ErpLayout';
import {useForm, usePage} from '@inertiajs/react';
import {useEffect, useState} from 'react';
import {FormField,TextInput,TextareaInput} from '@/Components/Forms/FormInputs';
import {Dialog,DialogContent,DialogTitle,DialogDescription} from '@/Components/Ui/Dialog';
import {formatCompactDate} from '@/lib/units';
import type {MaterialRequest, RequestDetail} from '@/types/kitchen';

const reasons = [
    'Stok gudang tidak mencukupi untuk memenuhi permintaan ini.',
    'Bahan baku yang diminta sedang tidak tersedia di gudang.',
    'Jumlah bahan yang diminta tidak sesuai dengan kebutuhan produksi.',
    'Perlu revisi jenis atau satuan bahan sebelum dikeluarkan.',
];

const quantity = new Intl.NumberFormat('id-ID',{minimumFractionDigits:2,maximumFractionDigits:3});

function StockStatus({item, request}: {item:RequestDetail; request:MaterialRequest}) {
    const {current_stock:stock,remaining_quantity:remaining,issued_quantity:issued}=item;
    if(request.status==='rejected')return <Badge variant="danger">Ditolak (Tidak Dikeluarkan)</Badge>;
    if(remaining<=0.0001)return <Badge variant="success">{request.can_issue?'Terpenuhi':'Terpenuhi Penuh (100%)'}</Badge>;
    if(stock===null) return issued>0?<Badge variant="warning">Sebagian ({Math.round(issued / Math.max(0.001,item.requested_quantity)*100)}%)</Badge>:<Badge variant="neutral">{request.status_label}</Badge>;
    if(stock<=0)return <Badge variant="danger">Stok Kosong</Badge>;
    if(stock<remaining)return <Badge variant="warning">Stok Kurang</Badge>;
    return <Badge variant="success">Stok Cukup</Badge>;
}

export default function Show({materialRequest:mr}:{materialRequest:MaterialRequest}) {
    const {auth,errors} = usePage().props;
    const [dialog,setDialog] = useState<'issue'|'reject'|null>(null);
    const issue = useForm({notes:'',items:mr.details.map(item=>({detail_id:item.id,issued_quantity:String(Math.min(item.remaining_quantity,Math.max(0,item.current_stock??0)))}))});
    const rejection = useForm({rejection_reason:''});

    useEffect(() => {
        issue.setData({
            notes: '',
            items: mr.details.map((item) => ({
                detail_id: item.id,
                issued_quantity: String(
                    Math.min(
                        item.remaining_quantity,
                        Math.max(0, item.current_stock ?? 0),
                    ),
                ),
            })),
        });
    }, [mr.id, mr.details]);

    const updateIssuedQuantity = (index: number, value: string) => {
        issue.setData(
            'items',
            issue.data.items.map((row, idx) =>
                idx === index ? { ...row, issued_quantity: value } : row,
            ),
        );
    };
    const partial = mr.status==='partially_fulfilled';
    const rejected = mr.status==='rejected';
    const canIssue = auth.permissions['material-requests.process'] && mr.can_issue;
    const submitLabel = partial?'Kirim Sisa Bahan & Catat Stok OUT':'Kirim Bahan & Catat Stok OUT';
    const busy = issue.processing || rejection.processing;
    const close = ()=>setDialog(null);
    const variant = mr.status==='fulfilled'?'success':rejected?'danger':mr.status==='approved_waiting_delivery'?'info':'warning';

    return <ErpLayout title={`Detail Permintaan Bahan ${mr.code}`}>
        <nav className="mb-3 flex items-center gap-2 text-small text-muted" aria-label="Breadcrumb">
            <AppLink href={route('material-requests.index')} routeName="material-requests.index" className="text-primary">Permintaan Bahan</AppLink>
            <Icon name="chevron-right" className="h-4 w-4"/>Detail Permintaan
        </nav>
        <PageHeader title={`Permintaan Bahan ${mr.code}`} subtitle={mr.subtitle} actions={<Badge variant={variant}>{mr.status_label}</Badge>}/>
        <div className="space-y-5">
            <FlashAlert/><ErrorSummary errors={errors}/>
            <Card className="space-y-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-h2">Informasi Permintaan Bahan</h2>
                    {canIssue && mr.has_shortage && <Button href={route('purchase-orders.create',{material_request_id:mr.id})} routeName="purchase-orders.create"><Icon name="plus"/>Buat PO dari Sisa Kekurangan</Button>}
                </div>
                <dl className="grid gap-5 text-body sm:grid-cols-2 lg:grid-cols-4 [&_dt]:mb-1 [&_dt]:text-label [&_dt]:uppercase [&_dt]:text-muted [&_dd]:font-semibold [&_p]:text-small [&_p]:text-muted">
                    <div><dt>Nomor Permintaan</dt><dd>{mr.code}</dd></div>
                    <div><dt>Tanggal Permintaan</dt><dd>{formatCompactDate(mr.request_date)}</dd></div>
                    <div><dt>Rencana Produksi</dt><dd>{mr.plan_id?<AppLink className="text-primary" routeName="production-plans.show" href={route('production-plans.show',mr.plan_id)}>{mr.plan_number}</AppLink>:'Permintaan Mandiri (Tanpa Rencana)'}</dd>{mr.plan_id && <p>Status Rencana: {mr.plan_status_label}</p>}</div>
                    <div><dt>Diajukan Oleh</dt><dd>{mr.requested_by??'Staff Dapur'}</dd><p>{mr.requested_role??'Produksi'}</p></div>
                    {mr.approved_by && <div><dt>Disetujui Oleh</dt><dd>{mr.approved_by}</dd><p>{mr.approved_at}</p></div>}
                    {mr.verified_by && (partial || mr.status==='fulfilled') && <div><dt>Petugas Pengiriman Terakhir</dt><dd>{mr.verified_by}</dd><p>{mr.verified_role??'Gudang'}</p></div>}
                    {rejected && <div><dt>Ditolak Oleh</dt><dd>{mr.rejected_by??'Staff Gudang'}</dd><p>{mr.rejected_role??'Gudang'} {mr.rejected_at}</p></div>}
                </dl>
                {mr.purchase_orders.length>0 && <div className="flex flex-wrap gap-3 text-small"><strong>Purchase Order Pengadaan Terkait</strong>
                    {mr.purchase_orders.map(order=> <AppLink key={order.id} className="text-primary" href={route('purchase-orders.show',order.id)} routeName="purchase-orders.show">{order.order_number} ({order.status_label})</AppLink>)}
                </div>}
                {rejected && <div role="alert" className="space-y-2 rounded-lg bg-danger-bg p-4 text-body text-danger-text"><strong>Alasan Penolakan Gudang</strong><p className="whitespace-pre-wrap break-words">{mr.rejection_reason??'-'}</p><p>Permintaan ini ditolak sehingga stok gudang tidak berkurang. Bagian dapur dapat mengajukan permintaan baru bila diperlukan.</p></div>}
                {mr.notes && <div className="rounded-lg bg-slate-50 p-4 text-body"><strong>Catatan Permintaan & Riwayat Pengiriman</strong><p className="mt-1 whitespace-pre-wrap break-words">{mr.notes}</p></div>}
            </Card>
            <Card padding={false} className="overflow-hidden">
                <div className="space-y-2 p-5">
                    <h2 className="text-h2">Rincian Pemenuhan Bahan Baku</h2>
                    {canIssue && <><Badge variant="warning">{partial?'Mode: Kirim Sisa Bahan (Susulan)':'Mode: Pengeluaran Gudang'}</Badge>
                    <p className="text-body text-muted">{partial?'Sebagian bahan telah dikirim. Kirim sisa bahan pada permintaan yang sama setelah stok tersedia.':'Periksa stok fisik gudang sebelum menyerahkan bahan. Anda dapat mengirim seluruh bahan sekaligus atau sebagian.'}</p></>}
                    {rejected && <p className="text-body text-muted">Tidak ada stok keluar yang dicatat.</p>}
                </div>
                <form onSubmit={event=>{event.preventDefault();if(canIssue && !busy)setDialog('issue')}}>
                    <div tabIndex={0} role="region" aria-label="Rincian pemenuhan bahan baku" className="table-region">
                        <table className="min-w-full text-left text-body tabular-nums [&_td]:p-4 [&_th]:p-4">
                            <thead className="bg-primary/5 text-label uppercase text-muted"><tr>
                                <th scope="col">Bahan Baku</th>
                                {canIssue && <th scope="col">Stok Gudang</th>}
                                <th scope="col">Diminta</th><th scope="col">Sudah Dikirim</th><th scope="col">Sisa Belum Dikirim</th>
                                {canIssue && <th scope="col">Kirim Sekarang</th>}
                                <th scope="col">{canIssue?'Status Stok':'Status Pemenuhan'}</th>
                            </tr></thead>
                            <tbody className="divide-y divide-line">
                            {mr.details.map((item,i)=><tr key={item.id}>
                                <td className="font-medium">{item.ingredient_name}<div className="text-xs text-muted">Satuan: {item.unit}</div></td>
                                {canIssue && <td>{quantity.format(item.current_stock??0)} {item.unit}</td>}
                                <td>{quantity.format(item.requested_quantity)} {item.unit}</td>
                                <td>{quantity.format(item.issued_quantity)} {item.unit}</td>
                                <td>{quantity.format(item.remaining_quantity)} {item.unit}</td>
                                {canIssue && <td>{item.remaining_quantity>0.0001 ? <TextInput aria-label={`Kirim sekarang ${item.ingredient_name} (${item.unit})`} type="number" className="min-w-28" min="0" step="0.001" max={item.remaining_quantity} required value={issue.data.items[i]?.issued_quantity ?? '0'} onChange={e=>updateIssuedQuantity(i,e.target.value)}/> : 'Sudah Penuh'}
                                {errors[`items.${i}.issued_quantity`] && <p className="text-xs text-danger-text">{errors[`items.${i}.issued_quantity`]}</p>}</td>}
                                <td><StockStatus item={item} request={mr}/></td>
                            </tr>)}
                            </tbody>
                        </table>
                    </div>
                    {canIssue && <div className="space-y-4 border-t border-line p-5">
                        <FormField label="Catatan Pengiriman Gudang (Opsional)" htmlFor="notes" error={errors.notes}><TextareaInput id="notes" rows={2} maxLength={1000} value={issue.data.notes} onChange={e=>issue.setData('notes',e.target.value)} placeholder="Tambahkan catatan pengiriman awal/susulan, kondisi fisik, atau info pengadaan..."/></FormField>
                        <div className="flex flex-wrap justify-end gap-3">
                            {mr.can_reject && <Button variant="danger" disabled={busy} onClick={()=>setDialog('reject')}>Tolak Permintaan</Button>}
                            {mr.can_approve && <Button variant="outline" disabled={busy} onClick={()=>issue.post(route('material-requests.approve',mr.id),{preserveState:'errors'})}>Setujui (Menunggu Diterima Produksi)</Button>}
                            <Button type="submit" disabled={busy}><Icon name="check"/>{submitLabel}</Button>
                        </div>
                    </div>}
                </form>
            </Card>
            {mr.stock_transactions.length>0 && <Card padding={false} className="overflow-hidden">
                <div className="flex flex-wrap items-center justify-between gap-3 p-5">
                    <h2 className="text-h2">Riwayat Pengiriman / Stock-Out (Awal & Susulan)</h2>
                    {auth.permissions['stock-cards.view'] && <AppLink href={route('stock-cards.index')} routeName="stock-cards.index" className="text-small font-semibold text-primary">Buka Buku Kartu Stok</AppLink>}
                </div>
                <div tabIndex={0} role="region" aria-label="Riwayat pengiriman bahan" className="table-region">
                    <table className="min-w-full text-left text-body [&_td]:p-4 [&_th]:p-4">
                        <thead className="bg-primary/5 text-label uppercase text-muted"><tr>{['Ref Kartu Stok','Bahan Baku','Jumlah Keluar','Petugas & Waktu','Keterangan Batch'].map(label=><th scope="col" key={label}>{label}</th>)}</tr></thead>
                        <tbody className="divide-y divide-line">{mr.stock_transactions.map(tx=><tr key={tx.id}>
                            <td className="whitespace-nowrap">#TX-{String(tx.id).padStart(5,'0')}</td>
                            <td>{tx.ingredient_name}</td><td className="whitespace-nowrap text-danger-text">-{quantity.format(tx.quantity)} {tx.unit}</td>
                            <td>{tx.creator??'Gudang'}<p className="text-xs text-muted">{tx.created_at}</p></td><td>{tx.notes??'-'}</td>
                        </tr>)}</tbody>
                    </table>
                </div>
            </Card>}
        </div>
        <ConfirmDialog open={canIssue && dialog==='issue'} loading={issue.processing} eyebrow={partial?'Pengiriman susulan gudang':'Pengeluaran bahan gudang'} title={partial?'Konfirmasi pengiriman sisa bahan?':'Konfirmasi penyerahan bahan ke dapur?'} subjectLabel="Permintaan" subject={mr.code} message="Pastikan jumlah bahan yang akan diserahkan sudah sesuai dengan fisik barang." detail="Stok gudang akan dikurangi tepat satu kali dan dicatat sebagai transaksi stok keluar (Stok OUT). Jika masih ada sisa belum dikirim, status menjadi Terpenuhi Sebagian." confirmLabel={`Ya, ${submitLabel}`} onCancel={close} onConfirm={()=>issue.post(route('material-requests.verify',mr.id),{preserveState:'errors',onFinish:close})}/>
        {mr.can_reject && <Dialog open={dialog==='reject'} onOpenChange={open=>{if(!open&&!busy)close()}}>
            <DialogContent>
                <DialogTitle>Tolak Permintaan {mr.code}?</DialogTitle>
                <DialogDescription className="mt-2">Stok gudang tidak akan berkurang dan permintaan ini tidak dapat dikonfirmasi lagi setelah ditolak. Tuliskan alasan yang jelas untuk bagian dapur.</DialogDescription>
                <form className="mt-5 space-y-4" onSubmit={e=>{e.preventDefault();rejection.post(route('material-requests.reject',mr.id),{preserveState:'errors',onError:errors=>{if(!errors.rejection_reason)close()}})}}>
                    <div className="grid gap-2 text-small"><strong>Pilih alasan cepat (opsional)</strong>
                        {reasons.map(reason=><button type="button" className="rounded-lg border border-line p-2 text-left text-muted hover:bg-primary/5 hover:text-primary" key={reason} onClick={()=>rejection.setData('rejection_reason',reason)}>{reason}</button>)}
                    </div>
                    <FormField required htmlFor="rejection_reason" label="Alasan Penolakan" error={rejection.errors.rejection_reason}>
                        <TextareaInput required id="rejection_reason" rows={3} minLength={5} maxLength={1000} value={rejection.data.rejection_reason} onChange={e=>rejection.setData('rejection_reason',e.target.value)}/>
                    </FormField>
                    <div className="flex justify-end gap-3"><Button variant="outline" disabled={busy} onClick={close}>Batal</Button><Button type="submit" variant="danger" loading={rejection.processing}>Ya, Tolak Permintaan</Button></div>
                </form>
            </DialogContent>
        </Dialog>}
    </ErpLayout>
}
