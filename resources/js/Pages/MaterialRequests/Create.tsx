import AppLink from '@/Components/Navigation/AppLink';
import Button from '@/Components/Ui/Button';
import Card from '@/Components/Ui/Card';
import Combobox from '@/Components/Ui/Combobox';
import ConfirmDialog from '@/Components/Feedback/ConfirmDialog';
import ErrorSummary from '@/Components/Feedback/ErrorSummary';
import FlashAlert from '@/Components/Feedback/FlashAlert';
import Icon from '@/Components/Ui/Icon';
import PageHeader from '@/Components/Ui/PageHeader';
import RowActionButton from '@/Components/Tables/RowActionButton';
import ErpLayout from '@/Layouts/ErpLayout';
import {useForm} from '@inertiajs/react';
import {useState} from 'react';
import {FormField,TextInput,TextareaInput} from '@/Components/Forms/FormInputs';
import {formatCompactDate} from '@/lib/units';
import type {MaterialRequestCreateProps, RequestPlan} from '@/types/kitchen';

const emptyItem = () => ({ingredient_id:'',requested_quantity:'',unit:''});

export default function Create({today,productionPlans,ingredients}:MaterialRequestCreateProps) {
    const [selectedPlan,setSelectedPlan] = useState<RequestPlan|null>(null);
    const planForm = useForm({});
    const {data,setData,errors,post,processing} = useForm({production_plan_id:'',request_date:today,notes:'',items:[emptyItem()]});
    const options = ingredients.map(item=>({value:String(item.id),label:`${item.name} (${item.unit})`}));
    const updateItem = (index:number, patch:Partial<ReturnType<typeof emptyItem>>) => {
        setData('items',data.items.map((item,i)=>i===index?{...item,...patch}:item));
    };
    const title = 'Pengajuan Permintaan Bahan Baku ke Gudang';

    return <ErpLayout title={title}>
        <PageHeader eyebrow="Persediaan & Bahan" title={title} subtitle="Kirim daftar kebutuhan bahan dapur dari rencana produksi ke bagian gudang untuk diverifikasi & dikeluarkan (Stok OUT)." actions={<Button variant="outline" href={route('material-requests.index')} routeName="material-requests.index"><Icon name="arrow-left"/>Kembali</Button>}/>
        <div className="space-y-5">
            <FlashAlert/><ErrorSummary errors={planForm.errors}/>
            <Card>
                <h2 className="text-h2 text-ink">Ajukan Berdasarkan Rencana Produksi</h2>
                <p className="mt-1 text-body text-muted">Pilih rencana produksi. Sistem menghitung kebutuhan bahan dari resep setiap menu dan mengirim daftar bahan ke gudang.</p>
                <div className="mt-4 divide-y divide-line">
                {productionPlans.map(plan=>{
                    const existingId = plan.pending_id ?? plan.approved_id;
                    return <div key={plan.id} className="flex flex-wrap items-center justify-between gap-4 py-4">
                        <div>
                            <h3 className="font-semibold text-ink">{plan.plan_number} <span className="text-small font-normal text-muted"> · Masak {formatCompactDate(plan.production_date)}</span></h3>
                            <p className="mt-1 text-small text-muted">{plan.details.map(d=>`${d.product_name} (${d.planned_quantity} porsi)`).join(' · ')}</p>
                        </div>
                        {existingId ? <Button variant="secondary" size="sm" href={route('material-requests.show',existingId)} routeName="material-requests.show">{plan.pending_id?'Sedang Menunggu Gudang':'Sudah Diserahkan Gudang'} (#MR-{existingId})</Button>:
                        <Button size="sm" onClick={()=>setSelectedPlan(plan)} disabled={processing || planForm.processing}><Icon name="send" className="h-4 w-4"/>Ajukan Bahan ke Gudang</Button>}
                    </div>
                })}
                {!productionPlans.length && <p className="text-body">Belum ada jadwal rencana produksi yang aktif. <AppLink href={route('production-plans.create')} routeName="production-plans.create" className="font-semibold text-primary">Buat Rencana Produksi Baru Terlebih Dahulu</AppLink></p>}
                </div>
            </Card>
            <Card>
                <h2 className="text-h2 text-ink">Formulir Permintaan Bahan Tambahan</h2>
                <p className="mb-5 mt-1 text-body text-muted">Gunakan jika ada kebutuhan bahan mentah tambahan di luar racikan resep standar.</p>
                <form className="space-y-5" onSubmit={event=>{event.preventDefault();post(route('material-requests.store'))}}>
                    <ErrorSummary errors={errors}/>
                    <div className="grid gap-4 md:grid-cols-2">
                        <FormField htmlFor="production_plan_id" label="Rencana Produksi Terkait (Opsional)" error={errors.production_plan_id}>
                            <Combobox id="production_plan_id" value={data.production_plan_id} onValueChange={id=>setData('production_plan_id',id)} options={[{value:'',label:'Tanpa Rencana Produksi (Permintaan Mandiri)'},...productionPlans.map(plan=>({value:String(plan.id),label:`${plan.plan_number} (${formatCompactDate(plan.production_date)})`}))]}/>
                        </FormField>
                        <FormField htmlFor="request_date" label="Tanggal Permintaan" required error={errors.request_date}>
                            <TextInput type="date" id="request_date" required value={data.request_date} onChange={event=>setData('request_date',event.target.value)}/>
                        </FormField>
                    </div>
                    <FormField htmlFor="notes" label="Catatan Tambahan untuk Petugas Gudang" error={errors.notes}>
                        <TextareaInput id="notes" rows={2} maxLength={1000} value={data.notes} onChange={event=>setData('notes',event.target.value)} placeholder="Tuliskan catatan khusus atau alasan permintaan..."/>
                    </FormField>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h3 className="font-semibold">Daftar Bahan yang Diminta</h3>
                        <Button variant="secondary" size="sm" onClick={()=>setData('items',[...data.items,emptyItem()])}><Icon name="plus" className="h-4 w-4"/>Tambah Bahan Lain</Button>
                    </div>
                    {data.items.map((item,i)=><div key={i} className="grid grid-cols-[1fr_1fr_auto] items-end gap-3 md:grid-cols-[2fr_1fr_1fr_auto]">
                        <div className="col-span-full min-w-0 md:col-span-1">
                            <FormField htmlFor={`ingredient-${i}`} label={`Bahan baku ${i+1}`} required>
                                <Combobox id={`ingredient-${i}`} value={item.ingredient_id} options={options} placeholder="Pilih Bahan Baku" onValueChange={id=>updateItem(i,{ingredient_id:id,unit:ingredients.find(ingredient=>String(ingredient.id)===id)?.unit??''})}/>
                            </FormField>
                        </div>
                        <FormField htmlFor={`quantity-${i}`} label="Jumlah" required>
                            <TextInput id={`quantity-${i}`} type="number" step="0.001" min="0.001" required value={item.requested_quantity} onChange={event=>updateItem(i,{requested_quantity:event.target.value})}/>
                        </FormField>
                        <FormField htmlFor={`unit-${i}`} label="Satuan"><TextInput id={`unit-${i}`} value={item.unit} readOnly className="bg-slate-50"/></FormField>
                        {data.items.length>1 && <RowActionButton label={`Hapus baris ${i+1}`} icon="trash" tone="danger" onClick={()=>setData('items',data.items.filter((_,index)=>index!==i))}/>}
                    </div>)}
                    <div className="flex justify-end"><Button type="submit" loading={processing} disabled={planForm.processing || data.items.some(item=>!item.ingredient_id)}><Icon name="send"/>Kirim Permintaan ke Gudang</Button></div>
                </form>
            </Card>
        </div>
        <ConfirmDialog open={!!selectedPlan} loading={planForm.processing} eyebrow="Ajukan bahan ke gudang" title="Kirim daftar bahan ke gudang?" subjectLabel="Rencana Produksi" subject={selectedPlan?.plan_number} message="Kirim seluruh daftar bahan rencana produksi ini ke bagian gudang?" confirmLabel="Ya, Ajukan Bahan" onCancel={()=>setSelectedPlan(null)} onConfirm={()=>{if(selectedPlan){planForm.post(route('production-plans.material-requests.store',selectedPlan.id),{onFinish:()=>setSelectedPlan(null)})}}}/>
    </ErpLayout>
}
